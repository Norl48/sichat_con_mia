<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\AiGenerationLog;
use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Ai\DeepSeekClient;
use App\Services\Ai\Exceptions\DeepSeekInvalidResponseException;
use App\Services\Ai\Exceptions\DeepSeekUnavailableException;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use Illuminate\Support\Facades\Log;

/**
 * Base de los nodos de IA (DeepSeek).
 *
 * El cliente DeepSeek se resuelve perezosamente: si no hay clave o el servicio
 * cae, el flujo NO se rompe; se manda un texto fallback y se avanza por la
 * salida 'ai_error' (mismo patron que los nodos Microsip).
 */
abstract class AbstractAiNodeHandler extends BaseNodeHandler
{
    final public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($execution->is_simulation) {
            return $this->handleSimulation($execution, $node, $input);
        }

        try {
            $client = app(DeepSeekClient::class);
        } catch (DeepSeekUnavailableException $e) {
            return $this->degrade($execution, $node, $e->getMessage());
        }

        try {
            return $this->handleAi($execution, $node, $input, $client);
        } catch (DeepSeekUnavailableException | DeepSeekInvalidResponseException $e) {
            $this->logUsage($execution, $node, AiGenerationLog::STATUS_FAILED, error: $e->getMessage());

            return $this->degrade($execution, $node, $e->getMessage());
        }
    }

    abstract protected function handleAi(
        FlowExecution $execution,
        FlowNode $node,
        ?UserInput $input,
        DeepSeekClient $client,
    ): HandlerResult;

    /**
     * Respuesta en simulacion: no se llama a DeepSeek (costo, requiere clave y
     * no es determinista). Cada nodo IA puede afinar su mock; el default solo
     * manda un texto marcado y avanza.
     */
    protected function handleSimulation(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $hint = trim((string) ($node->payload['prompt'] ?? ''));
        $text = '[MOCK IA] Respuesta simulada'
            . ($hint !== '' ? ' para: ' . mb_substr($hint, 0, 80) : '.');

        $this->sendText($execution, $node, $text);

        return HandlerResult::advance();
    }

    protected function degrade(FlowExecution $execution, FlowNode $node, string $reason): HandlerResult
    {
        Log::warning('Nodo IA degradado', [
            'node_type' => $this->type(),
            'node_id' => $node->id,
            'reason' => $reason,
        ]);

        $fallback = trim((string) ($node->payload['fallback_text'] ?? ''));
        if ($fallback === '') {
            $fallback = 'Disculpa, no puedo procesar tu solicitud en este momento. Intenta de nuevo en unos minutos.';
        }

        $this->sendText($execution, $node, $fallback);

        return HandlerResult::advance(sourceHandle: 'ai_error');
    }

    protected function sendText(FlowExecution $execution, FlowNode $node, string $text): void
    {
        $envelope = MessageEnvelope::text($text);
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
    }

    /**
     * Temperatura: override en el nodo (payload.temperature) o preset por tipo
     * en config/deepseek.php; si nada, 0.5.
     */
    protected function temperature(FlowNode $node, string $presetKey): float
    {
        $nodeValue = $node->payload['temperature'] ?? null;
        if (is_numeric($nodeValue)) {
            return (float) $nodeValue;
        }

        $preset = config("deepseek.temperature.{$presetKey}");

        return is_numeric($preset) ? (float) $preset : 0.5;
    }

    /**
     * Registra el consumo de tokens para el contador de costo (Configuracion > IA).
     * Nunca rompe el flujo si el log falla.
     */
    protected function logUsage(
        FlowExecution $execution,
        FlowNode $node,
        string $status,
        array $usage = [],
        int $latencyMs = 0,
        ?string $error = null,
        ?string $userPrompt = null,
        ?string $response = null,
    ): void {
        try {
            AiGenerationLog::create([
                'operation' => $this->type(),
                'flow_id' => $execution->flow_id,
                'flow_execution_id' => $execution->id,
                'model' => (string) config('deepseek.default_model'),
                // user_prompt/response son NOT NULL en la tabla legacy:
                // coerce a '' cuando no hay valor para que el log no falle
                // silenciosamente (caso comun del agente que no pasa prompt).
                'user_prompt' => $userPrompt !== null ? mb_substr($userPrompt, 0, 2000) : '',
                'response' => $response !== null ? mb_substr($response, 0, 2000) : '',
                'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
                'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
                'total_tokens' => (int) ($usage['total_tokens'] ?? 0),
                'latency_ms' => $latencyMs,
                'status' => $status,
                'error_message' => $error !== null ? mb_substr($error, 0, 500) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('AiGenerationLog no se pudo guardar: ' . $e->getMessage());
        }
    }
}

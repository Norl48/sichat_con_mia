<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\AiGenerationLog;
use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Ai\DeepSeekClient;
use App\Services\Ai\Exceptions\DeepSeekInvalidResponseException;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;

/**
 * Pregunta algo al cliente y extrae datos estructurados de su respuesta con IA.
 *
 * Entrada sin input: envia el prompt (la pregunta) y espera.
 * Con la respuesta: extrae los campos a JSON y los guarda en contexto.
 *
 * Guarda el objeto en context[variable_name] y ademas aplana cada campo a
 * context.<campo> para que otros nodos (ej. Buscar articulo) lo usen directo.
 *
 * Salidas: avanza; ai_error si DeepSeek falla.
 */
class AiCollectNodeHandler extends AbstractAiNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_AI_COLLECT;
    }

    protected function handleAi(
        FlowExecution $execution,
        FlowNode $node,
        ?UserInput $input,
        DeepSeekClient $client,
    ): HandlerResult {
        $prompt = trim($this->interpolate((string) ($node->payload['prompt'] ?? ''), $execution));

        if ($input === null) {
            if ($prompt === '') {
                throw new FlowHandlerException('AiCollectNodeHandler: payload.prompt vacio', $node->id);
            }
            $this->sendText($execution, $node, $prompt);

            return HandlerResult::waitInput();
        }

        $userText = trim((string) $input->text);
        if ($userText === '') {
            $this->sendText($execution, $node, 'No entendi, puedes repetirlo?');

            return HandlerResult::waitInput();
        }

        $fields = $this->normalizeFields($node->payload['extract_fields'] ?? []);
        $variable = trim((string) ($node->payload['variable_name'] ?? ''));

        if ($fields === []) {
            $patch = $variable !== '' ? [$variable => $userText] : ['last_collected' => $userText];

            return HandlerResult::advance(contextPatch: $patch);
        }

        $data = $this->extract($client, $node, $prompt, $userText, $fields);

        $patch = [];
        if ($variable !== '') {
            $patch[$variable] = $data;
        }
        foreach ($fields as $field) {
            $patch[$field] = $data[$field] ?? null;
        }

        $this->logUsage(
            $execution,
            $node,
            AiGenerationLog::STATUS_SUCCESS,
            $this->lastUsage,
            $this->lastLatency,
            userPrompt: $userText,
            response: json_encode($data, JSON_UNESCAPED_UNICODE),
        );

        return HandlerResult::advance(contextPatch: $patch);
    }

    /**
     * En simulacion respeta el ciclo pregunta/respuesta del nodo pero sin IA:
     * primero envia el prompt y espera; con la respuesta guarda el texto crudo
     * en las variables configuradas para que el resto del flujo siga probandose.
     */
    protected function handleSimulation(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $prompt = trim($this->interpolate((string) ($node->payload['prompt'] ?? ''), $execution));

        if ($input === null) {
            $this->sendText($execution, $node, $prompt !== '' ? $prompt : '[MOCK IA] Pregunta simulada');

            return HandlerResult::waitInput();
        }

        $userText = trim((string) $input->text);
        $variable = trim((string) ($node->payload['variable_name'] ?? ''));
        $fields = $this->normalizeFields($node->payload['extract_fields'] ?? []);

        $patch = [];
        if ($variable !== '') {
            $patch[$variable] = $userText;
        }
        foreach ($fields as $field) {
            $patch[$field] = $userText;
        }
        if ($patch === []) {
            $patch['last_collected'] = $userText;
        }

        return HandlerResult::advance(contextPatch: $patch);
    }

    /** @var array<string, mixed> */
    private array $lastUsage = [];
    private int $lastLatency = 0;

    /**
     * @param array<int, string> $fields
     * @return array<string, mixed>
     */
    private function extract(DeepSeekClient $client, FlowNode $node, string $prompt, string $userText, array $fields): array
    {
        $claves = implode(', ', $fields);
        $system = 'Extrae informacion del mensaje del usuario. '
            . ($prompt !== '' ? "Contexto: {$prompt} " : '')
            . "Responde SOLO un objeto JSON con exactamente estas claves: {$claves}. "
            . 'Si un dato no aparece, usa null. No agregues texto fuera del JSON.';

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $userText],
        ];
        $options = ['temperature' => $this->temperature($node, 'ai_classify')];

        try {
            $result = $client->chatJson($messages, $options);
        } catch (DeepSeekInvalidResponseException) {
            $result = $client->chatJson($messages, $options);
        }

        $this->lastUsage = $result['usage'] ?? [];
        $this->lastLatency = $result['latency_ms'] ?? 0;

        return is_array($result['data']) ? $result['data'] : [];
    }

    /**
     * @param mixed $raw
     * @return array<int, string>
     */
    private function normalizeFields($raw): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($f) => trim((string) $f),
            $raw,
        ), static fn ($f) => $f !== ''));
    }
}

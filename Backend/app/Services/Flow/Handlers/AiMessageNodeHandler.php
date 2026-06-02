<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\AiGenerationLog;
use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Ai\DeepSeekClient;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;

/**
 * Genera un mensaje con IA a partir del prompt del nodo y lo envia al cliente.
 *
 * Salidas: por defecto avanza; ai_error si DeepSeek falla.
 */
class AiMessageNodeHandler extends AbstractAiNodeHandler
{
    private const TONOS = [
        'neutral' => 'Tono neutral y claro.',
        'formal' => 'Tono formal y profesional.',
        'friendly' => 'Tono amigable y cercano.',
        'sales' => 'Tono de ventas: entusiasta y persuasivo, sin exagerar.',
    ];

    public function type(): string
    {
        return FlowNode::TYPE_AI_MESSAGE;
    }

    protected function handleAi(
        FlowExecution $execution,
        FlowNode $node,
        ?UserInput $input,
        DeepSeekClient $client,
    ): HandlerResult {
        $prompt = trim($this->interpolate((string) ($node->payload['prompt'] ?? ''), $execution));
        if ($prompt === '') {
            throw new FlowHandlerException('AiMessageNodeHandler: payload.prompt vacio', $node->id);
        }

        $tono = self::TONOS[$node->payload['tone'] ?? 'neutral'] ?? self::TONOS['neutral'];
        $system = 'Eres un asistente de atencion al cliente por WhatsApp. '
            . 'Responde en espanol, breve y directo (maximo 2 parrafos cortos). ' . $tono;

        $result = $client->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $prompt],
        ], ['temperature' => $this->temperature($node, 'ai_message')]);

        $this->sendText($execution, $node, trim($result['content']));
        $this->logUsage(
            $execution,
            $node,
            AiGenerationLog::STATUS_SUCCESS,
            $result['usage'] ?? [],
            $result['latency_ms'] ?? 0,
            userPrompt: $prompt,
            response: $result['content'],
        );

        return HandlerResult::advance();
    }
}

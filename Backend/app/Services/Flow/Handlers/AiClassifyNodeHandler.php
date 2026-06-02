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
 * Clasifica el mensaje del cliente en una de las categorias configuradas y
 * ramifica por esa categoria (source_handle = categoria).
 *
 * Texto a clasificar: el input directo o context.last_input.
 * Salidas: una por cada categoria; 'otro' si no aplica ninguna; ai_error si falla.
 */
class AiClassifyNodeHandler extends AbstractAiNodeHandler
{
    private const CAT_OTRO = 'otro';

    public function type(): string
    {
        return FlowNode::TYPE_AI_CLASSIFY;
    }

    protected function handleAi(
        FlowExecution $execution,
        FlowNode $node,
        ?UserInput $input,
        DeepSeekClient $client,
    ): HandlerResult {
        $categories = $this->normalizeList($node->payload['categories'] ?? []);
        if ($categories === []) {
            throw new FlowHandlerException('AiClassifyNodeHandler: payload.categories vacio', $node->id);
        }

        $text = trim((string) ($input?->text ?? $execution->context['last_input'] ?? ''));
        if ($text === '') {
            return HandlerResult::advance(self::CAT_OTRO);
        }

        $guia = trim((string) ($node->payload['prompt'] ?? ''));
        $lista = implode(', ', $categories);
        $system = 'Clasifica el mensaje del usuario en EXACTAMENTE una de estas categorias: '
            . "{$lista}. " . ($guia !== '' ? "{$guia} " : '')
            . 'Si ninguna aplica, usa "' . self::CAT_OTRO . '". '
            . 'Responde SOLO un objeto JSON: {"categoria": "<una de la lista>"}.';

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $text],
        ];
        $options = ['temperature' => $this->temperature($node, 'ai_classify')];

        try {
            $result = $client->chatJson($messages, $options);
        } catch (DeepSeekInvalidResponseException) {
            $result = $client->chatJson($messages, $options);
        }

        $elegida = $this->matchCategory($result['data']['categoria'] ?? null, $categories);

        $patch = ['last_classification' => $elegida];
        $variable = trim((string) ($node->payload['variable_name'] ?? ''));
        if ($variable !== '') {
            $patch[$variable] = $elegida;
        }

        $this->logUsage(
            $execution,
            $node,
            AiGenerationLog::STATUS_SUCCESS,
            $result['usage'] ?? [],
            $result['latency_ms'] ?? 0,
            userPrompt: $text,
            response: $elegida,
        );

        return HandlerResult::advance($elegida, $patch);
    }

    /**
     * En simulacion no se clasifica con IA: se toma la primera categoria
     * configurada de forma determinista para poder recorrer esa rama.
     */
    protected function handleSimulation(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $categories = $this->normalizeList($node->payload['categories'] ?? []);
        $chosen = $categories[0] ?? self::CAT_OTRO;

        $patch = ['last_classification' => $chosen];
        $variable = trim((string) ($node->payload['variable_name'] ?? ''));
        if ($variable !== '') {
            $patch[$variable] = $chosen;
        }

        $this->sendText($execution, $node, "[MOCK IA] Clasificado como: {$chosen}");

        return HandlerResult::advance($chosen, $patch);
    }

    /**
     * @param array<int, string> $categories
     */
    private function matchCategory(mixed $raw, array $categories): string
    {
        $value = mb_strtolower(trim((string) $raw));
        foreach ($categories as $cat) {
            if (mb_strtolower($cat) === $value) {
                return $cat;
            }
        }

        return self::CAT_OTRO;
    }

    /**
     * @param mixed $raw
     * @return array<int, string>
     */
    private function normalizeList($raw): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($v) => trim((string) $v),
            $raw,
        ), static fn ($v) => $v !== ''));
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Flow\FlowEdge;
use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;

class FlowResolver
{
    /**
     * Calcula el siguiente nodo a ejecutar dado el estado actual y el resultado del handler.
     */
    public function resolveNext(FlowExecution $execution, FlowNode $currentNode, HandlerResult $result): ?FlowNode
    {
        if ($result->nextNodeId !== null) {
            return FlowNode::find($result->nextNodeId);
        }

        $edges = FlowEdge::where('source_node_id', $currentNode->id)
            ->orderBy('order')
            ->get();

        if ($edges->isEmpty()) {
            return null;
        }

        if ($edges->count() === 1 && $edges->first()->source_handle === null) {
            return FlowNode::find($edges->first()->target_node_id);
        }

        if ($result->sourceHandle !== null) {
            $match = $edges->firstWhere('source_handle', $result->sourceHandle);
            if ($match !== null) {
                return FlowNode::find($match->target_node_id);
            }
        }

        $default = $edges->firstWhere('source_handle', 'default');
        if ($default !== null) {
            return FlowNode::find($default->target_node_id);
        }

        return FlowNode::find($edges->first()->target_node_id);
    }

    /**
     * Evalúa un payload de tipo condition contra el contexto de la ejecución.
     *
     * @param array<string, mixed> $payload con keys: operator, left, right
     * @param array<string, mixed> $context ['context' => ..., 'cart' => ...]
     */
    public function evaluateCondition(array $payload, array $context): bool
    {
        $operator = (string) ($payload['operator'] ?? 'equals');
        $left = $this->resolveValue($payload['left'] ?? null, $context);
        $right = $this->resolveValue($payload['right'] ?? null, $context);

        return match ($operator) {
            'equals' => $left == $right,
            'not_equals' => $left != $right,
            'contains' => is_string($left) && is_string($right) && stripos($left, $right) !== false,
            'not_contains' => !(is_string($left) && is_string($right) && stripos($left, $right) !== false),
            'starts_with' => is_string($left) && is_string($right) && str_starts_with(strtolower($left), strtolower($right)),
            'ends_with' => is_string($left) && is_string($right) && str_ends_with(strtolower($left), strtolower($right)),
            'greater_than' => is_numeric($left) && is_numeric($right) && $left > $right,
            'less_than' => is_numeric($left) && is_numeric($right) && $left < $right,
            'greater_or_equal' => is_numeric($left) && is_numeric($right) && $left >= $right,
            'less_or_equal' => is_numeric($left) && is_numeric($right) && $left <= $right,
            'is_empty' => $left === null || $left === '' || (is_array($left) && count($left) === 0),
            'is_not_empty' => !($left === null || $left === '' || (is_array($left) && count($left) === 0)),
            'in_list' => is_array($right) && in_array($left, $right, false),
            'not_in_list' => is_array($right) && !in_array($left, $right, false),
            'regex_match' => is_string($left) && is_string($right) && @preg_match($right, $left) === 1,
            default => false,
        };
    }

    /**
     * Resuelve un valor que puede ser literal o placeholder {{context.x}} / {{cart.y}}.
     */
    private function resolveValue(mixed $value, array $context): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        if (preg_match('/^\{\{\s*(context|cart)\.([\w\.]+)\s*\}\}$/', $value, $matches) === 1) {
            $source = $context[$matches[1]] ?? [];
            return data_get($source, $matches[2]);
        }

        return $value;
    }
}

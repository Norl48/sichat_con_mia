<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;

/**
 * Estado que una herramienta del agente necesita para operar, sin acoplarse
 * al motor de flujos. Envuelve la ejecucion y el nodo; los accesores leen el
 * contexto/carrito tal cual los maneja el resto del sistema.
 */
final class AgentContext
{
    public function __construct(
        public readonly FlowExecution $execution,
        public readonly FlowNode $node,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function nodePayload(): array
    {
        return $this->node->payload ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->execution->context ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function cart(): array
    {
        return $this->execution->cart ?? [];
    }

    public function clienteId(): ?int
    {
        $value = $this->execution->context['cliente_id'] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}

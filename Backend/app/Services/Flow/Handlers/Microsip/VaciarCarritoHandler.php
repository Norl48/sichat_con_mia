<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Handlers\BaseNodeHandler;

/**
 * Vacia por completo el carrito de la ejecucion.
 *
 * Estado local (no toca el connector). Mutacion directa porque cartPatch usa
 * array_replace_recursive y no puede vaciar un array.
 *
 * Salida: vaciado
 */
class VaciarCarritoHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_VACIAR_CARRITO;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $payload = $node->payload ?? [];

        $execution->cart = ['items' => [], 'total' => 0];

        $envelope = MessageEnvelope::text(
            $this->interpolate((string) ($payload['success_text'] ?? 'Listo, vacie tu carrito.'), $execution),
        );
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);

        return HandlerResult::advance('vaciado');
    }
}

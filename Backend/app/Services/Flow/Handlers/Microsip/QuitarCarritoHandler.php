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
 * Lista el carrito y deja que el cliente elija un articulo para quitarlo.
 *
 * Es estado local (no toca el connector) -> funciona igual en simulacion y
 * en WhatsApp, por eso extiende BaseNodeHandler directamente.
 *
 * Salidas: quitado | carrito_vacio
 */
class QuitarCarritoHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_QUITAR_CARRITO;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $payload = $node->payload ?? [];
        $items = $execution->cart['items'] ?? [];

        if ($items === []) {
            $this->send($execution, $node, MessageEnvelope::text(
                $this->interpolate((string) ($payload['empty_text'] ?? 'Tu carrito ya esta vacio.'), $execution),
            ));

            return HandlerResult::advance('carrito_vacio');
        }

        if (
            $input !== null
            && $input->kind === UserInput::KIND_LIST_SELECTION
            && str_starts_with((string) $input->selectionId, 'del:')
        ) {
            $index = (int) substr((string) $input->selectionId, 4);
            if (array_key_exists($index, $items)) {
                $removed = $items[$index];
                unset($items[$index]);
                $items = array_values($items);

                // Mutacion directa: cartPatch usa array_replace_recursive y NO
                // puede encoger arrays (un patch vacio no borra items).
                $cart = $execution->cart ?? [];
                $cart['items'] = $items;
                $cart['total'] = round(array_sum(array_column($items, 'importe')), 2);
                $execution->cart = $cart;

                $nombre = $removed['nombre'] ?? 'el articulo';
                $this->send($execution, $node, MessageEnvelope::text("Quite {$nombre} de tu carrito."));

                return HandlerResult::advance('quitado');
            }
        }

        $rows = [];
        foreach ($items as $i => $item) {
            $cantidad = (int) ($item['cantidad'] ?? 1);
            $nombre = (string) ($item['nombre'] ?? 'Articulo');
            $importe = number_format((float) ($item['importe'] ?? 0), 2);
            $rows[] = [
                'id' => 'del:' . $i,
                'title' => $this->truncate("{$cantidad}x {$nombre}", 24),
                'description' => "\${$importe}",
            ];
        }

        $text = $this->interpolate(
            (string) ($payload['intro_text'] ?? 'Que quieres quitar del carrito?'),
            $execution,
        );
        $this->send($execution, $node, MessageEnvelope::list(
            $text,
            [['title' => 'Tu carrito', 'rows' => array_slice($rows, 0, 10)]],
            'Quitar',
        ));

        return HandlerResult::waitInput();
    }

    private function send(FlowExecution $execution, FlowNode $node, MessageEnvelope $envelope): void
    {
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
    }

    private function truncate(string $value, int $length): string
    {
        return mb_strlen($value) > $length ? mb_substr($value, 0, $length - 1) . '…' : $value;
    }
}

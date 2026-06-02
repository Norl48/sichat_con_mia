<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;

/**
 * Muestra el carrito actual de la ejecucion (estado local, sin connector).
 *
 * Salidas: con_items | vacio
 */
class ShowCartHandler extends AbstractMicrosipHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_SHOW_CART;
    }

    protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $payload = $node->payload ?? [];
        $items = $execution->cart['items'] ?? [];

        if ($items === []) {
            $this->sendText($execution, $node, 'Tu carrito esta vacio.');

            return HandlerResult::advance('vacio');
        }

        if (($payload['agrupar_partidas'] ?? false)) {
            $items = $this->agrupar($items);
        }

        $lineas = [];
        $intro = trim((string) ($payload['intro_text'] ?? ''));
        if ($intro !== '') {
            $lineas[] = $this->interpolate($intro, $execution);
        }

        foreach ($items as $item) {
            $cantidad = (int) ($item['cantidad'] ?? 1);
            $nombre = $item['nombre'] ?? 'Articulo';
            $importe = number_format((float) ($item['importe'] ?? 0), 2);
            $lineas[] = "{$cantidad} x {$nombre} - \${$importe}";
        }

        if (($payload['mostrar_totales'] ?? true)) {
            $total = number_format((float) ($execution->cart['total'] ?? 0), 2);
            $lineas[] = "Total: \${$total}";
        }

        $this->sendText($execution, $node, implode("\n", $lineas));

        return HandlerResult::advance('con_items');
    }

    /**
     * Junta partidas del mismo articulo sumando cantidad e importe.
     */
    private function agrupar(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $key = $item['articulo_id'] ?? $item['nombre'] ?? uniqid('', true);
            if (!isset($grouped[$key])) {
                $grouped[$key] = $item;
                continue;
            }
            $grouped[$key]['cantidad'] = (int) $grouped[$key]['cantidad'] + (int) ($item['cantidad'] ?? 0);
            $grouped[$key]['importe'] = round(
                (float) $grouped[$key]['importe'] + (float) ($item['importe'] ?? 0),
                2,
            );
        }

        return array_values($grouped);
    }
}

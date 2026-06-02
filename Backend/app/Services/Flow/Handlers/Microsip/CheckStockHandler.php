<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;

/**
 * Verifica existencia del articulo elegido en el almacen configurado.
 *
 * payload.accion_sin_stock: avisar | alternativas | continuar
 *  - avisar/alternativas: manda mensaje cuando no hay stock
 *  - continuar: no manda mensaje
 *
 * Salidas: con_stock | sin_stock | no_encontrado | microsip_error
 */
class CheckStockHandler extends AbstractMicrosipHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_CHECK_STOCK;
    }

    protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $payload = $node->payload ?? [];
        $articuloId = $this->resolveArticuloId($node, $execution);

        if ($articuloId === null) {
            $this->sendText($execution, $node, 'No tengo un articulo para verificar stock.');

            return HandlerResult::advance('no_encontrado');
        }

        $almacenId = $this->almacenId($node);
        $items = $this->connector->existencias(array_filter([
            'articuloId' => $articuloId,
            'almacenId' => $almacenId,
        ], static fn ($v) => $v !== null))['items'] ?? [];

        $existencia = array_sum(array_map(
            static fn ($i) => (float) ($i['existencia'] ?? 0),
            $items,
        ));

        $accion = (string) ($payload['accion_sin_stock'] ?? 'avisar');

        if ($existencia > 0) {
            return HandlerResult::advance('con_stock', [
                'stock_disponible' => $existencia,
            ]);
        }

        if ($accion !== 'continuar') {
            $this->sendText($execution, $node, 'Por el momento no tenemos existencia de ese articulo.');
        }

        return HandlerResult::advance('sin_stock', [
            'stock_disponible' => 0,
        ]);
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Microsip\ArticuloImagen;

/**
 * Muestra el detalle del articulo previamente elegido (cacheado en contexto
 * por el selector o la busqueda). El connector no expone "articulo por id",
 * por eso se usa el cache.
 *
 * Salidas: mostrado | no_encontrado
 */
class MostrarArticuloHandler extends AbstractMicrosipHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_MOSTRAR_ARTICULO;
    }

    protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $payload = $node->payload ?? [];
        $articuloId = $this->resolveArticuloId($node, $execution);

        $articulo = $articuloId !== null
            ? ($this->cachedArticulo($execution, $articuloId) ?? ($execution->context['articulo'] ?? null))
            : ($execution->context['articulo'] ?? null);

        if (!is_array($articulo)) {
            $this->sendText($execution, $node, 'No tengo la informacion de ese articulo. Vuelve a buscarlo.');

            return HandlerResult::advance('no_encontrado');
        }

        $lineas = [(string) ($articulo['nombre'] ?? 'Articulo')];
        if (!empty($articulo['clave'])) {
            $lineas[] = 'Clave: ' . $articulo['clave'];
        }
        if (($payload['mostrar_precio'] ?? true)) {
            $precio = $articulo['precioConImpuestos'] ?? $articulo['precio'] ?? 0;
            $unidad = $articulo['unidad'] ?? '';
            $lineas[] = 'Precio: $' . number_format((float) $precio, 2) . ($unidad !== '' ? " / {$unidad}" : '');
        }
        if (($payload['mostrar_stock'] ?? true) && array_key_exists('existencia', $articulo)) {
            $lineas[] = 'Disponibles: ' . (int) $articulo['existencia'];
        }

        $texto = implode("\n", $lineas);
        $imagenUrl = ($payload['mostrar_imagen'] ?? true)
            ? ArticuloImagen::urlFor((string) ($articulo['clave'] ?? ''))
            : null;

        if ($imagenUrl !== null) {
            $this->sendEnvelope($execution, $node, MessageEnvelope::image($imagenUrl, $texto));
        } else {
            $this->sendText($execution, $node, $texto);
        }

        return HandlerResult::advance('mostrado');
    }
}

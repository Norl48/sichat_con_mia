<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;

/**
 * Selector de articulo por drill-down: grupo de lineas -> linea -> articulo.
 *
 * El paso se infiere del prefijo de la seleccion (grupo: / linea: / art:),
 * por lo que no necesita guardar estado adicional en contexto.
 *
 * Nota Fase 1: drill_down_mode no se diferencia todavia; siempre hace el
 * recorrido grupo -> linea -> articulo.
 *
 * Salidas: seleccionado | microsip_error
 */
class ArticuloPickerHandler extends AbstractMicrosipHandler
{
    private const MAX_ROWS = 10;

    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_ARTICULO_PICKER;
    }

    protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $payload = $node->payload ?? [];

        if ($input === null) {
            $intro = trim((string) ($payload['intro_text'] ?? ''));
            if ($intro !== '') {
                $this->sendText($execution, $node, $this->interpolate($intro, $execution));
            }

            return $this->showGrupos($execution, $node);
        }

        $selection = (string) ($input->selectionId ?? '');

        if (str_starts_with($selection, 'grupo:')) {
            return $this->showLineas($execution, $node, (int) substr($selection, 6));
        }

        if (str_starts_with($selection, 'linea:')) {
            return $this->showArticulos($execution, $node, (int) substr($selection, 6));
        }

        if (str_starts_with($selection, 'art:')) {
            $articuloId = (int) substr($selection, 4);
            $contextPatch = ['articulo_id' => $articuloId];
            $cached = $this->cachedArticulo($execution, $articuloId);
            if ($cached !== null) {
                $contextPatch['articulo'] = $cached;
            }

            return HandlerResult::advance('seleccionado', $contextPatch);
        }

        $this->sendText($execution, $node, 'Elige una opcion de la lista para continuar.');

        return HandlerResult::waitInput();
    }

    private function showGrupos(FlowExecution $execution, FlowNode $node): HandlerResult
    {
        $items = $this->connector->gruposLineas(pageSize: 100)['items'] ?? [];
        if ($items === []) {
            $this->sendText($execution, $node, 'No hay grupos de articulos disponibles.');

            return HandlerResult::advance('microsip_error');
        }

        $rows = [];
        foreach (array_slice($items, 0, self::MAX_ROWS) as $g) {
            $rows[] = [
                'id' => 'grupo:' . ($g['grupoLineaId'] ?? ''),
                'title' => $this->truncate((string) ($g['nombre'] ?? 'Grupo'), 24),
                'description' => '',
            ];
        }
        $this->sendEnvelope($execution, $node, MessageEnvelope::list(
            'Selecciona una categoria:',
            [['title' => 'Categorias', 'rows' => $rows]],
            'Ver categorias',
        ));

        return HandlerResult::waitInput();
    }

    private function showLineas(FlowExecution $execution, FlowNode $node, int $grupoLineaId): HandlerResult
    {
        $items = $this->connector->lineasArticulos($grupoLineaId, pageSize: 100)['items'] ?? [];
        if ($items === []) {
            $this->sendText($execution, $node, 'No hay lineas en esa categoria. Elige otra.');

            return $this->showGrupos($execution, $node);
        }

        $rows = [];
        foreach (array_slice($items, 0, self::MAX_ROWS) as $l) {
            $rows[] = [
                'id' => 'linea:' . ($l['lineaArticuloId'] ?? ''),
                'title' => $this->truncate((string) ($l['nombre'] ?? 'Linea'), 24),
                'description' => '',
            ];
        }
        $this->sendEnvelope($execution, $node, MessageEnvelope::list(
            'Selecciona una linea:',
            [['title' => 'Lineas', 'rows' => $rows]],
            'Ver lineas',
        ));

        return HandlerResult::waitInput();
    }

    private function showArticulos(FlowExecution $execution, FlowNode $node, int $lineaArticuloId): HandlerResult
    {
        $payload = $node->payload ?? [];
        $pageSize = max(3, min((int) ($payload['page_size'] ?? self::MAX_ROWS), self::MAX_ROWS));

        // soloConPrecio=true exige clienteId (si no, el connector da 400).
        $clienteId = $this->clienteId($execution);

        $data = $this->connector->articulosPorLinea(array_filter(array_merge([
            'search' => '',
            'campoBusqueda' => 'NOMBRE',
            'page' => 1,
            'pageSize' => $pageSize,
            'clienteId' => $clienteId,
            'almacenId' => $this->almacenId($node),
            'sucursalId' => $this->sucursalId($node),
            'precioEmpresaId' => $this->precioEmpresaId($node),
            'fecha' => now()->toDateString(),
            'lineaArticuloId' => $lineaArticuloId,
            'grupoLineaId' => 0,
        ], $this->filtrosPrecioExistencia($payload, $clienteId)), static fn ($v) => $v !== null && $v !== ''));

        $items = $data['items'] ?? [];
        if ($items === []) {
            $this->sendText($execution, $node, 'No hay articulos en esa linea. Elige otra categoria.');

            return $this->showGrupos($execution, $node);
        }

        $rows = $this->articuloRows($items, (bool) ($payload['mostrar_impuestos'] ?? true), $pageSize);
        $this->sendEnvelope($execution, $node, MessageEnvelope::list(
            'Selecciona un articulo:',
            [['title' => 'Articulos', 'rows' => $rows]],
            'Ver articulos',
        ));

        return HandlerResult::waitInput($this->cacheArticulosPatch($items));
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;

/**
 * Pide un termino, busca articulos en el connector y lista resultados.
 *
 * Entrada sin input: envia el prompt y espera.
 * Input de texto: busca y muestra la lista de resultados.
 * Input de seleccion (art:<id>): fija el articulo en contexto y avanza.
 *
 * Salidas: seleccionado | microsip_error
 */
class BuscarArticuloHandler extends AbstractMicrosipHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_BUSCAR_ARTICULO;
    }

    protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $payload = $node->payload ?? [];

        if ($input === null) {
            // Si otro nodo (ej. Recolectar con IA) ya dejo el termino en
            // contexto, se busca directo sin volver a preguntar.
            $term = $this->termFromContext($node, $execution);
            if ($term !== '') {
                $this->sendWaitMessage($execution, $node);
                return $this->runSearch($execution, $node, $term);
            }

            $prompt = $this->interpolate(
                (string) ($payload['placeholder'] ?? 'Escribe el nombre o codigo del articulo'),
                $execution,
            );
            $this->sendText($execution, $node, $prompt);

            return HandlerResult::waitInput();
        }

        if ($input->kind === UserInput::KIND_LIST_SELECTION && str_starts_with((string) $input->selectionId, 'art:')) {
            $articuloId = (int) substr((string) $input->selectionId, 4);
            $contextPatch = ['articulo_id' => $articuloId];
            $cached = $this->cachedArticulo($execution, $articuloId);
            if ($cached !== null) {
                $contextPatch['articulo'] = $cached;
            }

            return HandlerResult::advance('seleccionado', $contextPatch);
        }

        $term = trim((string) $input->text);
        if ($term === '') {
            $this->sendText($execution, $node, 'Escribe un nombre o codigo para buscar.');

            return HandlerResult::waitInput();
        }

        $this->sendWaitMessage($execution, $node);
        return $this->runSearch($execution, $node, $term);
    }

    private function termFromContext(FlowNode $node, FlowExecution $execution): string
    {
        $path = trim((string) ($node->payload['term_from'] ?? ''));
        if ($path === '') {
            return '';
        }

        $value = $this->resolvePath($execution, $path);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function runSearch(FlowExecution $execution, FlowNode $node, string $term): HandlerResult
    {
        $payload = $node->payload ?? [];
        $maxResults = max(1, min((int) ($payload['max_results'] ?? 10), 10));

        // 1er intento: termino normalizado (sin muletillas, singularizado).
        // Microsip busca por subcadena, asi que el stem singular matchea
        // singular y plural ("guant" -> "GUANTE...").
        $tokens = $this->normalizeTokens($term);
        $items = $tokens === []
            ? []
            : $this->fetchItems($execution, $node, $tokens, $maxResults);

        // Red de seguridad: si no hubo resultados y normalizar cambio el
        // termino, reintenta con el texto original tal cual.
        if ($items === [] && ($tokens === [] || implode(' ', $tokens) !== mb_strtolower(trim($term)))) {
            $items = $this->fetchItems($execution, $node, [trim($term)], $maxResults);
        }

        if (($payload['scope'] ?? 'all') === 'stock') {
            $items = array_values(array_filter(
                $items,
                static fn ($a) => (float) ($a['existencia'] ?? 0) > 0,
            ));
        }

        if ($items === []) {
            $this->sendText($execution, $node, "No encontre articulos para \"{$term}\". Intenta con otra palabra.");

            return HandlerResult::waitInput();
        }

        $rows = $this->articuloRows($items, (bool) ($payload['mostrar_impuestos'] ?? true), $maxResults);
        $envelope = MessageEnvelope::list(
            'Estos son los articulos que encontre:',
            [['title' => 'Resultados', 'rows' => $rows]],
            'Ver articulos',
        );
        $this->sendEnvelope($execution, $node, $envelope);

        return HandlerResult::waitInput($this->cacheArticulosPatch($items));
    }

    /**
     * @param array<int, string> $tokens
     * @return array<int, mixed>
     */
    private function fetchItems(FlowExecution $execution, FlowNode $node, array $tokens, int $maxResults): array
    {
        // Una palabra -> search; varias -> searchTerms (compuesta, AND).
        $body = count($tokens) === 1
            ? ['search' => $tokens[0]]
            : ['searchTerms' => array_values($tokens)];

        // soloConPrecio=true exige clienteId (si no, el connector da 400).
        $clienteId = $this->clienteId($execution);
        $payload = $node->payload ?? [];

        $body = array_merge($body, [
            'campoBusqueda' => 'NOMBRE',
            'page' => 1,
            'pageSize' => $maxResults,
            'clienteId' => $clienteId,
            'almacenId' => $this->almacenId($node),
            'sucursalId' => $this->sucursalId($node),
            'precioEmpresaId' => $this->precioEmpresaId($node),
            'fecha' => now()->toDateString(),
        ], $this->filtrosPrecioExistencia($payload, $clienteId));

        $data = $this->connector->buscarArticulos(
            array_filter($body, static fn ($v) => $v !== null),
        );

        return $data['items'] ?? [];
    }

    private const FILLERS = [
        'busco', 'buscar', 'tienes', 'tiene', 'quiero', 'necesito', 'ocupo',
        'hay', 'dame', 'algun', 'alguna', 'el', 'la', 'los', 'las', 'un',
        'una', 'unos', 'unas', 'de', 'del', 'con', 'para', 'me', 'que',
    ];

    /**
     * @return array<int, string>
     */
    private function normalizeTokens(string $term): array
    {
        $clean = $this->stripAccents(mb_strtolower(trim($term)));
        $clean = (string) preg_replace('/[^a-z0-9 ]+/', ' ', $clean);

        $tokens = [];
        foreach (preg_split('/\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (mb_strlen($word) < 2 || in_array($word, self::FILLERS, true)) {
                continue;
            }
            $tokens[] = $this->singularize($word);
        }

        return array_values(array_unique($tokens));
    }

    private function singularize(string $word): string
    {
        if (mb_strlen($word) >= 5 && str_ends_with($word, 'es')) {
            return mb_substr($word, 0, -2);
        }
        if (mb_strlen($word) >= 4 && str_ends_with($word, 's')) {
            return mb_substr($word, 0, -1);
        }

        return $word;
    }

    private function stripAccents(string $value): string
    {
        return strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n',
        ]);
    }

    private function sendWaitMessage(FlowExecution $execution, FlowNode $node): void
    {
        $msg = trim((string) ($node->payload['wait_message'] ?? ''));
        if ($msg === '') {
            return;
        }
        $envelope = \App\Services\Flow\DTOs\MessageEnvelope::text($this->interpolate($msg, $execution));
        $msgId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $msgId);
    }
}

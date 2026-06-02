<?php

declare(strict_types=1);

namespace App\Services\Microsip\Live;

use App\Models\Microsip\MicrosipArticulo;
use App\Models\Microsip\MicrosipClaveArticulo;
use App\Models\Microsip\MicrosipGrupoLinea;
use App\Models\Microsip\MicrosipLineaArticulo;
use App\Models\Microsip\MicrosipPrecioLista;
use Illuminate\Support\Collection;

/**
 * Lectura del catalogo cacheado. NO va al puente: lee de las tablas microsip_*.
 *
 * Se llama "Live" porque sirve consultas en vivo del bot durante una
 * conversacion, pero los datos vienen del cache local, no de Firebird.
 */
class MicrosipCatalogService
{
    /**
     * Grupos de lineas visibles (no ocultos), ordenados por nombre.
     */
    public function gruposVisibles(): Collection
    {
        return MicrosipGrupoLinea::query()
            ->where('oculto', false)
            ->orderBy('nombre')
            ->get();
    }

    public function lineasEnGrupo(int $grupoId): Collection
    {
        return MicrosipLineaArticulo::query()
            ->where('grupo_linea_id', $grupoId)
            ->where('oculto', false)
            ->orderBy('nombre')
            ->get();
    }

    public function articulosEnLinea(int $lineaId, int $limit = 25): Collection
    {
        return MicrosipArticulo::activos()
            ->where('linea_articulo_id', $lineaId)
            ->orderBy('nombre')
            ->limit($limit)
            ->get();
    }

    /**
     * Busqueda por texto. Usa FULLTEXT en MySQL, fallback a LIKE en otros
     * drivers (resuelto por el scope buscarFulltext del modelo).
     */
    public function buscar(string $termino, int $limit = 10): Collection
    {
        if (mb_strlen($termino) < 2) {
            return collect();
        }

        return MicrosipArticulo::activos()
            ->buscarFulltext($termino)
            ->limit($limit)
            ->get();
    }

    /**
     * Busca un articulo por clave/SKU/codigo de barras.
     */
    public function buscarPorClave(string $clave): ?MicrosipArticulo
    {
        $claveModel = MicrosipClaveArticulo::where('clave_articulo', $clave)
            ->orderByDesc('synced_at')
            ->first();

        return $claveModel
            ? MicrosipArticulo::where('articulo_id', $claveModel->articulo_id)->first()
            : null;
    }

    /**
     * Precio de lista (indicativo) de un articulo cacheado.
     * Para el precio real por cliente: usar MicrosipPriceService.
     */
    public function precioListaIndicativo(int $articuloId): ?float
    {
        $p = MicrosipPrecioLista::where('articulo_id', $articuloId)->first();
        return $p ? (float) $p->precio : null;
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Knowledge\Contracts;

/**
 * Contrato de busqueda en la base de conocimiento.
 *
 * ESTE ES EL PUNTO CLAVE DEL DISENO. La tool del agente y el flujo dependen
 * SOLO de esta interfaz, nunca de una tabla o un servicio concreto.
 *
 *   Fase 1: implementacion local (MySQL + coseno en PHP).
 *   Fase 2: implementacion que pega al servicio central (Postgres+pgvector).
 *
 * Cambiar de fase = cambiar el binding en un Service Provider. La tool
 * 'buscar_en_ayuda' NO se entera.
 */
interface KnowledgeSearch
{
    /**
     * Busca los fragmentos mas relevantes para una consulta.
     *
     * @param string $query   Texto de la consulta del cliente.
     * @param string $tenant  Franquicia que pregunta. La implementacion debe
     *                        devolver chunks 'global' + los de este tenant,
     *                        nunca los de otros tenants.
     * @param int    $limit   Cuantos fragmentos devolver (top-k).
     * @param string|null $module  Filtro opcional por modulo del ERP.
     *
     * @return array<int, KnowledgeHit>
     */
    public function search(
        string $query,
        string $tenant = 'global',
        int $limit = 4,
        ?string $module = null,
    ): array;
}

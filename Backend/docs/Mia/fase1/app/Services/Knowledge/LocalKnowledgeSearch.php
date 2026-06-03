<?php
declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Models\Knowledge\KnowledgeChunk;
use App\Services\Knowledge\Contracts\KnowledgeHit;
use App\Services\Knowledge\Contracts\KnowledgeSearch;
use App\Services\Knowledge\Embeddings\EmbeddingClient;
use Illuminate\Support\Collection;

/**
 * Implementacion de Fase 1: busqueda local en MySQL con similitud coseno
 * calculada en PHP.
 *
 * Funciona perfecto para validar y para volumenes chicos-medianos. Con TODO
 * el ERP (decenas de miles de chunks) cada busqueda recorre todos los vectores
 * candidatos en memoria: sigue funcionando, pero mas lento. Cuando eso pese,
 * se reemplaza esta clase por una que pegue al servicio central
 * (Postgres+pgvector) SIN tocar la tool ni el flujo: ambas implementan
 * KnowledgeSearch.
 *
 * Optimizacion incluida: antes del coseno, se reduce el universo con un
 * prefiltro FULLTEXT (lexico) por tenant/status/module. Asi el coseno solo
 * corre sobre los candidatos textualmente plausibles, no sobre toda la tabla.
 */
final class LocalKnowledgeSearch implements KnowledgeSearch
{
    /** Cuantos candidatos trae el prefiltro lexico antes de re-rankear por coseno. */
    private const PREFILTER_CANDIDATES = 80;

    public function __construct(private readonly EmbeddingClient $embeddings)
    {
    }

    /**
     * @return array<int, KnowledgeHit>
     */
    public function search(
        string $query,
        string $tenant = KnowledgeChunk::TENANT_GLOBAL,
        int $limit = 4,
        ?string $module = null,
    ): array {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $candidates = $this->prefilter($query, $tenant, $module);
        if ($candidates->isEmpty()) {
            return [];
        }

        // Vector de la consulta (1 sola llamada de embedding por busqueda).
        $queryVec = $this->embeddings->embed([$query])[0] ?? [];
        if ($queryVec === []) {
            // Sin embedding usable, degradamos al orden lexico que ya trajo MySQL.
            return $candidates->take($limit)->map(
                fn (KnowledgeChunk $c) => $this->toHit($c, 0.0),
            )->all();
        }

        $qNorm = $this->norm($queryVec);

        return $candidates
            ->map(function (KnowledgeChunk $c) use ($queryVec, $qNorm) {
                $vec = $c->embedding ?? [];
                $score = ($vec === [] || $qNorm === 0.0)
                    ? 0.0
                    : $this->cosine($queryVec, $vec, $qNorm);

                return $this->toHit($c, $score);
            })
            ->sortByDesc(fn (KnowledgeHit $h) => $h->score)
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Prefiltro: solo chunks aprobados, del tenant pedido o globales, del
     * modulo si se especifica, y textualmente cercanos (FULLTEXT). Reduce el
     * universo antes del coseno.
     *
     * @return Collection<int, KnowledgeChunk>
     */
    private function prefilter(string $query, string $tenant, ?string $module): Collection
    {
        $q = KnowledgeChunk::query()
            ->where('status', KnowledgeChunk::STATUS_APROBADO)
            ->where(function ($w) use ($tenant) {
                $w->where('tenant_id', KnowledgeChunk::TENANT_GLOBAL);
                if ($tenant !== KnowledgeChunk::TENANT_GLOBAL) {
                    $w->orWhere('tenant_id', $tenant);
                }
            });

        if ($module !== null && $module !== '') {
            $q->where('module', $module);
        }

        // MATCH ... AGAINST en modo natural. Si no hay coincidencias lexicas,
        // caemos a un universo razonable (los mas recientes) para no quedarnos
        // sin candidatos por una consulta con sinonimos.
        $matched = (clone $q)
            ->whereRaw('MATCH(title, content) AGAINST (? IN NATURAL LANGUAGE MODE)', [$query])
            ->limit(self::PREFILTER_CANDIDATES)
            ->get();

        if ($matched->isNotEmpty()) {
            return $matched;
        }

        return $q->latest('id')->limit(self::PREFILTER_CANDIDATES)->get();
    }

    private function toHit(KnowledgeChunk $c, float $score): KnowledgeHit
    {
        return new KnowledgeHit(
            id: $c->id,
            title: (string) ($c->title ?? ''),
            content: $c->content,
            module: $c->module,
            sourceFile: $c->source_file,
            score: $score,
        );
    }

    /**
     * Coseno aprovechando la norma de la consulta ya calculada.
     *
     * @param array<int, float> $a vector consulta
     * @param array<int, float> $b vector chunk
     */
    private function cosine(array $a, array $b, float $aNorm): float
    {
        $dot = 0.0;
        $bSum = 0.0;
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $bSum += $b[$i] * $b[$i];
        }
        $bNorm = sqrt($bSum);
        if ($bNorm === 0.0) {
            return 0.0;
        }

        return $dot / ($aNorm * $bNorm);
    }

    /** @param array<int, float> $v */
    private function norm(array $v): float
    {
        $s = 0.0;
        foreach ($v as $x) {
            $s += $x * $x;
        }

        return sqrt($s);
    }
}

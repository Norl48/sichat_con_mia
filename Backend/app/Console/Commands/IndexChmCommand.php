<?php
declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Knowledge\KnowledgeChunk;
use App\Services\Knowledge\ChmExtractor;
use App\Services\Knowledge\Embeddings\EmbeddingClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Indexa uno o varios .chm en la base de conocimiento.
 *
 *   php artisan knowledge:index-chm /ruta/Contab.chm --module=Contabilidad
 *   php artisan knowledge:index-chm /ruta/ayuda/ --tenant=global   (carpeta = todos los .chm)
 *
 * Idempotente: usa content_hash para no reinsertar chunks identicos, asi que
 * re-correrlo tras actualizar un manual solo agrega/cambia lo nuevo. Embeddings
 * por lotes con la API. Pensado para correr offline (no en cada chat).
 */
class IndexChmCommand extends Command
{
    protected $signature = 'knowledge:index-chm
        {path : Ruta a un .chm o a una carpeta con varios .chm}
        {--tenant=global : Alcance de los chunks (global o id de franquicia)}
        {--module= : Modulo del ERP; si se omite, se infiere del nombre de archivo}
        {--fresh : Borra los chunks de este tenant+source=manual antes de indexar}';

    protected $description = 'Extrae .chm del ERP y los indexa con embeddings para el agente IA.';

    public function handle(ChmExtractor $extractor, EmbeddingClient $embeddings): int
    {
        $path = (string) $this->argument('path');
        $tenant = (string) $this->option('tenant');

        $files = $this->resolveFiles($path);
        if ($files === []) {
            $this->error("No se encontraron .chm en: {$path}");
            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            $n = KnowledgeChunk::where('tenant_id', $tenant)
                ->where('source', KnowledgeChunk::SOURCE_MANUAL)
                ->delete();
            $this->warn("Borrados {$n} chunks previos (tenant={$tenant}, source=manual).");
        }

        $totalInserted = 0;

        foreach ($files as $file) {
            $module = (string) ($this->option('module') ?: $this->inferModule($file));
            $sourceFile = basename($file);
            $this->info("Procesando {$sourceFile} (modulo: {$module})...");

            $chunks = $extractor->extract($file);
            $this->line('  ' . count($chunks) . ' fragmentos extraidos.');

            $bar = $this->output->createProgressBar(count($chunks));
            $bar->start();

            foreach (array_chunk($chunks, 96) as $batch) {
                // Saltar los que ya existen identicos (idempotencia).
                $pending = [];
                foreach ($batch as $c) {
                    $hash = sha1($tenant . '|' . $c['content']);
                    $exists = KnowledgeChunk::where('content_hash', $hash)
                        ->where('tenant_id', $tenant)->exists();
                    if (!$exists) {
                        $c['_hash'] = $hash;
                        $pending[] = $c;
                    }
                    $bar->advance();
                }
                if ($pending === []) {
                    continue;
                }

                $vectors = $embeddings->embed(array_map(fn ($c) => $c['content'], $pending));

                $rows = [];
                foreach ($pending as $i => $c) {
                    $rows[] = [
                        'tenant_id' => $tenant,
                        'source' => KnowledgeChunk::SOURCE_MANUAL,
                        'status' => KnowledgeChunk::STATUS_APROBADO,
                        'module' => $module ?: null,
                        'source_file' => $sourceFile,
                        'title' => mb_substr($c['title'], 0, 255),
                        'source_path' => mb_substr($c['path'], 0, 512),
                        'content' => $c['content'],
                        'tokens' => (int) ceil(mb_strlen($c['content']) / 4),
                        'embedding' => json_encode($vectors[$i] ?? [], JSON_THROW_ON_ERROR),
                        'embedding_model' => $embeddings->model(),
                        'content_hash' => $c['_hash'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                DB::table('knowledge_chunks')->insert($rows);
                $totalInserted += count($rows);
            }

            $bar->finish();
            $this->newLine(2);
        }

        $this->info("Listo. {$totalInserted} chunks nuevos indexados.");
        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function resolveFiles(string $path): array
    {
        if (is_file($path)) {
            return str_ends_with(strtolower($path), '.chm') ? [$path] : [];
        }
        if (is_dir($path)) {
            $found = glob(rtrim($path, '/') . '/*.chm') ?: [];
            sort($found);
            return $found;
        }
        return [];
    }

    /** Infiere el modulo del nombre de archivo (Contab.chm -> Contabilidad). */
    private function inferModule(string $file): string
    {
        $base = strtolower(pathinfo($file, PATHINFO_FILENAME));
        $map = [
            'contab' => 'Contabilidad',
            'invent' => 'Inventarios',
            'ventas' => 'Ventas',
            'compras' => 'Compras',
            'nomina' => 'Nomina',
            'bancos' => 'Bancos',
            'cxc' => 'Cuentas por Cobrar',
            'cxp' => 'Cuentas por Pagar',
            'puntoventa' => 'Punto de Venta',
        ];
        foreach ($map as $key => $name) {
            if (str_contains($base, $key)) {
                return $name;
            }
        }
        return ucfirst($base);
    }
}

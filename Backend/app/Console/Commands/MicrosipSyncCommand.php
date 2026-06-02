<?php

namespace App\Console\Commands;

use App\Services\Microsip\Sync\ArticulosSync;
use App\Services\Microsip\Sync\ClavesArticulosSync;
use App\Services\Microsip\Sync\GruposLineasSync;
use App\Services\Microsip\Sync\LineasArticulosSync;
use App\Services\Microsip\Sync\PrecioListaSync;
use App\Services\Microsip\Sync\PreciosEmpresaSync;
use Illuminate\Console\Command;

class MicrosipSyncCommand extends Command
{
    protected $signature = 'microsip:sync
                            {--full : Truncate y sync completo (lento)}
                            {--entity= : Solo una entidad: grupos_lineas, lineas_articulos, articulos, claves, precios_empresa, precio_lista}';

    protected $description = 'Sincroniza el cache local de Microsip desde el puente Backend_microsip';

    public function handle(): int
    {
        $entity = $this->option('entity');
        $full = (bool) $this->option('full');

        $this->info($full ? 'Sync COMPLETO en marcha...' : 'Sync INCREMENTAL en marcha...');

        try {
            $syncs = $this->buildSyncList($entity);
        } catch (\InvalidArgumentException) {
            return self::FAILURE;
        }

        foreach ($syncs as $name => $sync) {
            $this->info("-> {$name}");
            try {
                $log = $full ? $sync->runFull() : $sync->runIncremental();
                $this->line(sprintf(
                    '  %d procesados (%d nuevos, %d actualizados) en %.2fs',
                    $log->records_processed,
                    $log->records_created,
                    $log->records_updated,
                    $log->finished_at->diffInMilliseconds($log->started_at) / 1000,
                ));
            } catch (\Throwable $e) {
                $this->error('  Fallo: ' . $e->getMessage());
                return self::FAILURE;
            }
        }

        $this->info('Sync terminado');
        return self::SUCCESS;
    }

    private function buildSyncList(?string $entity): array
    {
        // Orden importa: grupos antes que lineas, lineas antes que articulos,
        // articulos antes que claves/precio_lista (que dependen de IDs de articulo).
        $all = [
            'grupos_lineas' => app(GruposLineasSync::class),
            'lineas_articulos' => app(LineasArticulosSync::class),
            'precios_empresa' => app(PreciosEmpresaSync::class),
            'articulos' => app(ArticulosSync::class),
            'claves' => app(ClavesArticulosSync::class),
            'precio_lista' => app(PrecioListaSync::class),
        ];

        if ($entity) {
            if (!isset($all[$entity])) {
                $this->error("Entidad desconocida: {$entity}");
                $this->line('Disponibles: ' . implode(', ', array_keys($all)));
                throw new \InvalidArgumentException("Entidad desconocida: {$entity}");
            }
            return [$entity => $all[$entity]];
        }

        return $all;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Microsip\Sync;

use App\Models\Microsip\MicrosipArticulo;
use App\Models\Microsip\MicrosipSyncLog;
use Illuminate\Support\Facades\DB;

class ArticulosSync extends BaseEntitySync
{
    public function entityName(): string
    {
        return 'articulos';
    }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function () {
            DB::table('microsip_articulos')->truncate();
            return $this->syncPaginated(null);
        });
    }

    public function runIncremental(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_INCREMENTAL, function () {
            return $this->syncPaginated($this->getLastCursor());
        });
    }

    private function syncPaginated(?string $modifiedSince): array
    {
        $pageSize = (int) config('microsip.sync.articulos_page_size');
        $sleepMs = (int) config('microsip.sync.articulos_page_sleep_ms');
        $offset = 0;
        $totalProcessed = 0;
        $totalCreated = 0;
        $totalUpdated = 0;
        $maxModif = $modifiedSince;

        while (true) {
            $dataset = $this->client->articulosSync(null, $modifiedSince, $pageSize, $offset);
            $rows = $dataset['data'] ?? [];

            if (empty($rows)) {
                break;
            }

            foreach ($rows as $row) {
                $existing = MicrosipArticulo::where('articulo_id', $row['articulo_id'])->first();
                $payload = [
                    'articulo_id' => $row['articulo_id'],
                    'linea_articulo_id' => $row['linea_articulo_id'] ?? null,
                    'nombre' => $row['nombre'],
                    'unidad_venta' => $row['unidad_venta'] ?? null,
                    'estatus' => $row['estatus'] ?? 'A',
                    'notas_ventas' => $row['notas_ventas'] ?? null,
                    'imprimir_notas_ventas' => ($row['imprimir_notas_ventas'] ?? 'N') === 'S',
                    'es_precio_variable' => ($row['es_precio_variable'] ?? 'N') === 'S',
                    'es_almacenable' => ($row['es_almacenable'] ?? 'S') === 'S',
                    'es_juego' => ($row['es_juego'] ?? 'N') === 'S',
                    'seguimiento' => $row['seguimiento'] ?? 'N',
                    'fecha_hora_ult_modif' => $row['fecha_hora_ult_modif'] ?? null,
                    'synced_at' => now(),
                ];

                if ($existing) {
                    $existing->update($payload);
                    $totalUpdated++;
                } else {
                    MicrosipArticulo::create($payload);
                    $totalCreated++;
                }

                if (!empty($row['fecha_hora_ult_modif'])
                    && (!$maxModif || $row['fecha_hora_ult_modif'] > $maxModif)) {
                    $maxModif = $row['fecha_hora_ult_modif'];
                }
            }

            $totalProcessed += count($rows);

            if (count($rows) < $pageSize) {
                break; // ultima pagina
            }

            $offset += $pageSize;
            usleep($sleepMs * 1000); // pausa entre paginas para no saturar el puente
        }

        return [
            'processed' => $totalProcessed,
            'created' => $totalCreated,
            'updated' => $totalUpdated,
            'cursor' => ['last_fecha_hora_ult_modif' => $maxModif],
        ];
    }
}

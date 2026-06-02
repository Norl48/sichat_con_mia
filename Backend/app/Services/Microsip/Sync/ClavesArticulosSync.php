<?php

declare(strict_types=1);

namespace App\Services\Microsip\Sync;

use App\Models\Microsip\MicrosipArticulo;
use App\Models\Microsip\MicrosipClaveArticulo;
use App\Models\Microsip\MicrosipSyncLog;
use Illuminate\Support\Facades\DB;

/**
 * CLAVES_ARTICULOS no tiene FECHA_HORA_ULT_MODIF, asi que el sync incremental
 * va de la mano del de articulos: tras sincronizar articulos modificados,
 * rescatamos las claves de los que se tocaron recientemente.
 */
class ClavesArticulosSync extends BaseEntitySync
{
    public function entityName(): string
    {
        return 'claves_articulos';
    }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function () {
            DB::table('microsip_claves_articulos')->truncate();
            return $this->syncByArticleChunks(
                MicrosipArticulo::query()->pluck('articulo_id')->toArray()
            );
        });
    }

    public function runIncremental(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_INCREMENTAL, function () {
            $sinceMinutes = (int) config('microsip.sync.claves_sync_window_minutes', 30);
            $articuloIds = MicrosipArticulo::query()
                ->where('synced_at', '>=', now()->subMinutes($sinceMinutes))
                ->pluck('articulo_id')
                ->toArray();

            if (empty($articuloIds)) {
                return ['processed' => 0, 'created' => 0, 'updated' => 0, 'cursor' => null];
            }

            return $this->syncByArticleChunks($articuloIds);
        });
    }

    private function syncByArticleChunks(array $articuloIds): array
    {
        $chunks = array_chunk($articuloIds, 100); // 100 IDs por llamada
        $totalProcessed = 0;
        $totalCreated = 0;
        $totalUpdated = 0;

        foreach ($chunks as $chunk) {
            $dataset = $this->client->clavesArticulos(null, null, $chunk);
            $rows = $dataset['data'] ?? [];

            foreach ($rows as $row) {
                $existing = MicrosipClaveArticulo::where('clave_articulo_id', $row['clave_articulo_id'])->first();
                $payload = [
                    'clave_articulo_id' => $row['clave_articulo_id'],
                    'clave_articulo' => $row['clave_articulo'],
                    'articulo_id' => $row['articulo_id'],
                    'rol_clave_art_id' => $row['rol_clave_art_id'] ?? null,
                    'contenido_empaque' => $row['contenido_empaque'] ?? null,
                    'synced_at' => now(),
                ];

                if ($existing) {
                    $existing->update($payload);
                    $totalUpdated++;
                } else {
                    MicrosipClaveArticulo::create($payload);
                    $totalCreated++;
                }
            }
            $totalProcessed += count($rows);
        }

        return [
            'processed' => $totalProcessed,
            'created' => $totalCreated,
            'updated' => $totalUpdated,
            'cursor' => null, // las claves no tienen cursor propio
        ];
    }
}

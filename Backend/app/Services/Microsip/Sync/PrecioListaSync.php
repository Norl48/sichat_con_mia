<?php

declare(strict_types=1);

namespace App\Services\Microsip\Sync;

use App\Models\Microsip\MicrosipArticulo;
use App\Models\Microsip\MicrosipPrecioLista;
use App\Models\Microsip\MicrosipSyncLog;
use Illuminate\Support\Facades\DB;

/**
 * Precio "Precio de Lista" (PRECIOS_EMPRESA.ID_INTERNO='L') de cada articulo
 * cacheado. Se pide en batch de 100 al puente. Sin FECHA_HORA_ULT_MODIF propio:
 * el incremental solo cubre articulos tocados en la ventana reciente.
 */
class PrecioListaSync extends BaseEntitySync
{
    public function entityName(): string
    {
        return 'precio_lista';
    }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function () {
            DB::table('microsip_precios_lista')->truncate();
            return $this->syncForArticles(
                MicrosipArticulo::activos()->pluck('articulo_id')->toArray()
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

            return $this->syncForArticles($articuloIds);
        });
    }

    private function syncForArticles(array $articuloIds): array
    {
        $chunks = array_chunk($articuloIds, 100);
        $totalProcessed = 0;
        $totalCreated = 0;
        $totalUpdated = 0;

        foreach ($chunks as $chunk) {
            $dataset = $this->client->precioListaBatch($chunk);
            $rows = $dataset['data'] ?? [];

            foreach ($rows as $row) {
                $existing = MicrosipPrecioLista::where('articulo_id', $row['articulo_id'])
                    ->where('precio_empresa_id', $row['precio_empresa_id'])
                    ->first();
                $payload = [
                    'articulo_id' => $row['articulo_id'],
                    'precio_empresa_id' => $row['precio_empresa_id'],
                    'precio' => $row['precio'],
                    'moneda_id' => $row['moneda_id'] ?? null,
                    'fecha_hora_ult_modif' => $row['fecha_hora_ult_modif'] ?? null,
                    'synced_at' => now(),
                ];

                if ($existing) {
                    $existing->update($payload);
                    $totalUpdated++;
                } else {
                    MicrosipPrecioLista::create($payload);
                    $totalCreated++;
                }
            }
            $totalProcessed += count($rows);
        }

        return [
            'processed' => $totalProcessed,
            'created' => $totalCreated,
            'updated' => $totalUpdated,
            'cursor' => null,
        ];
    }
}

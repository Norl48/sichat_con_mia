<?php

declare(strict_types=1);

namespace App\Services\Microsip\Sync;

use App\Models\Microsip\MicrosipLineaArticulo;
use App\Models\Microsip\MicrosipSyncLog;
use Illuminate\Support\Facades\DB;

class LineasArticulosSync extends BaseEntitySync
{
    public function entityName(): string
    {
        return 'lineas_articulos';
    }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function () {
            DB::table('microsip_lineas_articulos')->truncate();
            return $this->sync(null);
        });
    }

    public function runIncremental(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_INCREMENTAL, function () {
            return $this->sync($this->getLastCursor());
        });
    }

    private function sync(?string $modifiedSince): array
    {
        $dataset = $this->client->lineasArticulos(null, $modifiedSince);
        $rows = $dataset['data'] ?? [];
        $created = 0;
        $updated = 0;
        $maxModif = $modifiedSince;

        foreach ($rows as $row) {
            $existing = MicrosipLineaArticulo::where('linea_articulo_id', $row['linea_articulo_id'])->first();
            $payload = [
                'linea_articulo_id' => $row['linea_articulo_id'],
                'grupo_linea_id' => $row['grupo_linea_id'] ?? null,
                'nombre' => $row['nombre'],
                'es_predet' => ($row['es_predet'] ?? 'N') === 'S',
                'oculto' => ($row['oculto'] ?? 'N') === 'S',
                'fecha_hora_ult_modif' => $row['fecha_hora_ult_modif'] ?? null,
                'synced_at' => now(),
            ];

            if ($existing) {
                $existing->update($payload);
                $updated++;
            } else {
                MicrosipLineaArticulo::create($payload);
                $created++;
            }

            if (!empty($row['fecha_hora_ult_modif'])
                && (!$maxModif || $row['fecha_hora_ult_modif'] > $maxModif)) {
                $maxModif = $row['fecha_hora_ult_modif'];
            }
        }

        return [
            'processed' => count($rows),
            'created' => $created,
            'updated' => $updated,
            'cursor' => ['last_fecha_hora_ult_modif' => $maxModif],
        ];
    }
}

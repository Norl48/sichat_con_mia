<?php

declare(strict_types=1);

namespace App\Services\Microsip\Sync;

use App\Models\Microsip\MicrosipGrupoLinea;
use App\Models\Microsip\MicrosipSyncLog;
use Illuminate\Support\Facades\DB;

class GruposLineasSync extends BaseEntitySync
{
    public function entityName(): string
    {
        return 'grupos_lineas';
    }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function () {
            DB::table('microsip_grupos_lineas')->truncate();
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
        $dataset = $this->client->gruposLineas($modifiedSince);
        $rows = $dataset['data'] ?? [];
        $created = 0;
        $updated = 0;
        $maxModif = $modifiedSince;

        foreach ($rows as $row) {
            $existing = MicrosipGrupoLinea::where('grupo_linea_id', $row['grupo_linea_id'])->first();
            $payload = [
                'grupo_linea_id' => $row['grupo_linea_id'],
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
                MicrosipGrupoLinea::create($payload);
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

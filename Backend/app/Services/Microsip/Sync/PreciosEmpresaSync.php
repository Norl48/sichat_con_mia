<?php

declare(strict_types=1);

namespace App\Services\Microsip\Sync;

use App\Models\Microsip\MicrosipPrecioEmpresa;
use App\Models\Microsip\MicrosipSyncLog;
use Illuminate\Support\Facades\DB;

/**
 * Listas de precios de la empresa. Catalogo pequeno y estable: sin paginacion,
 * sin cursor. Cada corrida re-trae todas y hace upsert.
 */
class PreciosEmpresaSync extends BaseEntitySync
{
    public function entityName(): string
    {
        return 'precios_empresa';
    }

    public function runFull(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_FULL, function () {
            DB::table('microsip_precios_empresa')->truncate();
            return $this->sync();
        });
    }

    public function runIncremental(): MicrosipSyncLog
    {
        return $this->execute(MicrosipSyncLog::MODE_INCREMENTAL, function () {
            return $this->sync();
        });
    }

    private function sync(): array
    {
        $dataset = $this->client->preciosEmpresa();
        $rows = $dataset['data'] ?? [];
        $created = 0;
        $updated = 0;

        foreach ($rows as $row) {
            $existing = MicrosipPrecioEmpresa::where('precio_empresa_id', $row['precio_empresa_id'])->first();
            $payload = [
                'precio_empresa_id' => $row['precio_empresa_id'],
                'nombre' => $row['nombre'] ?? null,
                'id_interno' => $row['id_interno'] ?? null,
                'posicion' => $row['posicion'] ?? null,
                'synced_at' => now(),
            ];

            if ($existing) {
                $existing->update($payload);
                $updated++;
            } else {
                MicrosipPrecioEmpresa::create($payload);
                $created++;
            }
        }

        return [
            'processed' => count($rows),
            'created' => $created,
            'updated' => $updated,
            'cursor' => null,
        ];
    }
}

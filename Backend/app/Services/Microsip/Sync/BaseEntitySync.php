<?php

declare(strict_types=1);

namespace App\Services\Microsip\Sync;

use App\Models\Microsip\MicrosipSyncLog;
use App\Services\Microsip\MicrosipBotClient;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

abstract class BaseEntitySync
{
    public function __construct(
        protected MicrosipBotClient $client,
    ) {}

    /**
     * Nombre de la entidad (para el sync log). Ej: 'grupos_lineas', 'articulos'.
     */
    abstract public function entityName(): string;

    /**
     * Ejecuta un sync incremental (desde el ultimo cursor).
     */
    abstract public function runIncremental(): MicrosipSyncLog;

    /**
     * Ejecuta un sync completo (truncate cache + traer todo).
     */
    abstract public function runFull(): MicrosipSyncLog;

    /**
     * Devuelve el ultimo FECHA_HORA_ULT_MODIF procesado con exito,
     * leido del ultimo sync log exitoso. null = primera vez.
     */
    protected function getLastCursor(): ?string
    {
        $lastSuccess = MicrosipSyncLog::query()
            ->where('entity', $this->entityName())
            ->where('status', MicrosipSyncLog::STATUS_SUCCESS)
            ->orderByDesc('finished_at')
            ->first();

        return $lastSuccess?->cursor['last_fecha_hora_ult_modif'] ?? null;
    }

    /**
     * Encapsula la ejecucion: abre log, adquiere lock, corre $work, cierra log.
     *
     * @param Closure(MicrosipSyncLog): array{processed?: int, created?: int, updated?: int, deleted?: int, cursor?: ?array} $work
     */
    protected function execute(string $mode, Closure $work): MicrosipSyncLog
    {
        $log = MicrosipSyncLog::create([
            'entity' => $this->entityName(),
            'mode' => $mode,
            'started_at' => now(),
            'status' => MicrosipSyncLog::STATUS_RUNNING,
        ]);

        $lockKey = "microsip:sync:{$this->entityName()}";
        $lockTtl = (int) config('microsip.sync.lock_ttl_seconds');
        $lock = Cache::lock($lockKey, $lockTtl);
        $acquired = false;

        try {
            if (!$lock->get()) {
                throw new \RuntimeException(
                    "Ya hay un sync corriendo para {$this->entityName()} (lock activo)"
                );
            }
            $acquired = true;

            $stats = $work($log);

            $log->update([
                'finished_at' => now(),
                'status' => MicrosipSyncLog::STATUS_SUCCESS,
                'records_processed' => $stats['processed'] ?? 0,
                'records_created' => $stats['created'] ?? 0,
                'records_updated' => $stats['updated'] ?? 0,
                'records_deleted' => $stats['deleted'] ?? 0,
                'cursor' => $stats['cursor'] ?? null,
            ]);
        } catch (Throwable $e) {
            Log::error("Microsip sync {$this->entityName()} failed", [
                'mode' => $mode,
                'error' => $e->getMessage(),
                'trace' => mb_substr($e->getTraceAsString(), 0, 2000),
            ]);
            $log->update([
                'finished_at' => now(),
                'status' => MicrosipSyncLog::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            // Solo liberar el lock si fuimos nosotros quien lo adquirio; liberar
            // uno ajeno (cuando otro sync ya lo tenia) corromperia su seccion critica.
            if ($acquired) {
                $lock->release();
            }
        }

        return $log->fresh();
    }
}

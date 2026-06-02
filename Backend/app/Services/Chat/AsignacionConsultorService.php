<?php
declare(strict_types=1);

namespace App\Services\Chat;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Selecciona al consultor que recibira un contacto en un handoff a humano.
 *
 * Estrategia:
 *  - SOLO consultores activos: ultima_conexion dentro de los ultimos N
 *    segundos. Default = 60s: con el heartbeat global del panel admin
 *    (DashboardLayoutAdmin envia /actualizar-ultima cada 30s mientras
 *    haya pestania abierta), 60s da margen 2x sobre el ping y solo
 *    excluye a quienes cerraron el panel. Se puede tunear con el arg
 *    o via payload.handoff_online_seconds del nodo.
 *  - "Least busy con tiebreak aleatorio": entre los activos, ordena por
 *    conversaciones abiertas (registro_conversaciones.finish_at IS NULL)
 *    ascendente; empate -> RAND() para distribuir parejo.
 *
 * Admin queda excluido (los admins toman el chat manualmente via
 * is_chat_with_admin al escribir desde el panel).
 *
 * Si NADIE esta activo, devuelve null: el handler deja el contacto sin
 * asignar (mejor a una bandeja general que asignar a un fantasma).
 */
final class AsignacionConsultorService
{
    public const DEFAULT_ONLINE_SECONDS = 60;

    public function pickLeastBusy(int $onlineSeconds = self::DEFAULT_ONLINE_SECONDS): ?User
    {
        $threshold = now()->subSeconds(max(1, $onlineSeconds));

        return User::query()
            ->where('users.rol', 'CONSULTOR')
            ->whereNotNull('users.ultima_conexion')
            ->where('users.ultima_conexion', '>=', $threshold)
            ->leftJoin('registro_conversaciones', function ($join) {
                $join->on('users.id', '=', 'registro_conversaciones.id_user')
                    ->whereNull('registro_conversaciones.finish_at');
            })
            ->select('users.*', DB::raw('COUNT(registro_conversaciones.id) as activas'))
            ->groupBy('users.id')
            ->orderBy('activas')
            ->orderByRaw('RAND()')
            ->first();
    }
}

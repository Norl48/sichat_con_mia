<?php
declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Microsip\MicrosipAuthorizationRequest;
use Illuminate\Console\Command;

/**
 * Marca como EXPIRADO las solicitudes de autorizacion Microsip que llevan
 * mas de N minutos en estado PENDIENTE sin recibir respuesta.
 *
 * N se configura con SICHAT_MICROSIP_EXPIRAN_MINUTOS en .env (default: 5).
 *
 * Uso tipico (programar en Console/Kernel.php cada minuto):
 *   $schedule->command('microsip:expire-authorizations')->everyMinute()->withoutOverlapping();
 */
class ExpireMicrosipAuthorizations extends Command
{
    protected $signature = 'microsip:expire-authorizations
                            {--dry-run : Muestra cuantas expirarian sin cambiar nada}';

    protected $description = 'Marca como EXPIRADO las solicitudes Microsip pendientes sin respuesta';

    public function handle(): int
    {
        $minutos = (int) config('microsip.autorizaciones_expiran_minutos', 5);
        $corte   = now()->subMinutes($minutos);
        $dryRun  = (bool) $this->option('dry-run');

        $query = MicrosipAuthorizationRequest::where('estatus', MicrosipAuthorizationRequest::ESTATUS_PENDIENTE)
            ->where('fecha_solicitud', '<', $corte);

        $total = $query->count();

        if ($total === 0) {
            $this->line("Sin solicitudes pendientes vencidas (corte: {$corte->toDateTimeString()}).");
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn("Dry-run: {$total} solicitud(es) expirarian (corte: {$corte->toDateTimeString()}).");
            $query->take(5)->get(['id', 'equipo', 'usuario_windows', 'fecha_solicitud'])
                ->each(fn ($s) => $this->line("  ID {$s->id} | {$s->equipo} | {$s->usuario_windows} | {$s->fecha_solicitud}"));

            return self::SUCCESS;
        }

        $afectados = $query->update([
            'estatus'           => MicrosipAuthorizationRequest::ESTATUS_EXPIRADO,
            'fecha_respuesta'   => now(),
            'mensaje_respuesta' => "Expirada automáticamente tras {$minutos} minuto(s) sin respuesta.",
        ]);

        $this->info("Expiradas {$afectados} solicitud(es) pendientes (corte: {$corte->toDateTimeString()}).");

        return self::SUCCESS;
    }
}

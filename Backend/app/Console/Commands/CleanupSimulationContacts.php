<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Limpia los contactos virtuales sim_* que crea el simulador del FlowBuilder.
 *
 * Cada corrida del simulador genera un Contact sim_ + su FlowExecution de
 * simulacion. Reset() ya limpia los que el usuario reinicia a mano; este
 * comando barre los huerfanos viejos que quedaron sin reiniciar.
 */
class CleanupSimulationContacts extends Command
{
    protected $signature = 'cleanup:simulation-contacts
                            {--hours=24 : Borrar contactos sim_* mas viejos que N horas}
                            {--dry-run : Solo mostrar lo que borraria sin tocar nada}';

    protected $description = 'Limpia contactos virtuales de simulacion que ya no se usan';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subHours($hours);

        $query = Contact::where('phone', 'like', 'sim_%')
            ->where('created_at', '<', $cutoff);

        $count = $query->count();
        $this->info("Encontrados {$count} contactos sim_* creados antes de {$cutoff->toDateTimeString()}");

        if ($count === 0) {
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->table(
                ['ID', 'Phone', 'Created'],
                $query->take(10)->get(['id', 'phone', 'created_at'])->toArray()
            );
            $this->warn('Dry-run: no se borro nada.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($query) {
            $contactIds = $query->pluck('id')->all();
            $executionIds = FlowExecution::whereIn('contact_id', $contactIds)
                ->where('is_simulation', true)
                ->pluck('id')->all();

            DB::table('flow_execution_steps')->whereIn('flow_execution_id', $executionIds)->delete();
            FlowExecution::whereIn('id', $executionIds)->delete();
            Contact::whereIn('id', $contactIds)->delete();
        });

        $this->info("Borrados {$count} contactos sim_* y sus ejecuciones de simulacion.");

        return self::SUCCESS;
    }
}

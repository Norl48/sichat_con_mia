<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use Illuminate\Console\Command;

class ResetFlowExecution extends Command
{
    protected $signature = 'flow:reset {phone : Telefono (o parte) del contacto} {--delete : Borra las ejecuciones en vez de cancelarlas}';

    protected $description = 'Cancela (o borra) las ejecuciones de flujo activas de un contacto para volver a probar desde cero';

    public function handle(): int
    {
        $phone = trim((string) $this->argument('phone'));
        $contacts = Contact::where('phone', 'like', "%{$phone}%")->get();

        if ($contacts->isEmpty()) {
            $this->error("No hay contacto que coincida con '{$phone}'.");

            return self::FAILURE;
        }

        $delete = (bool) $this->option('delete');
        $total = 0;

        foreach ($contacts as $contact) {
            $executions = FlowExecution::where('contact_id', $contact->id)
                ->whereIn('status', [
                    FlowExecution::STATUS_ACTIVE,
                    FlowExecution::STATUS_AWAITING_INPUT,
                    FlowExecution::STATUS_PAUSED,
                ])
                ->get();

            if ($executions->isEmpty()) {
                continue;
            }

            foreach ($executions as $execution) {
                if ($delete) {
                    $execution->steps()->delete();
                    $execution->delete();
                } else {
                    $execution->status = FlowExecution::STATUS_CANCELLED;
                    $execution->save();
                }
            }

            $total += $executions->count();
            $accion = $delete ? 'borrada(s)' : 'cancelada(s)';
            $this->line("Contacto #{$contact->id} ({$contact->phone}): {$executions->count()} ejecucion(es) {$accion}.");
        }

        if ($total === 0) {
            $this->info('No habia ejecuciones activas. El proximo mensaje ya inicia un flujo nuevo.');
        } else {
            $this->info("Listo: {$total} ejecucion(es) reseteadas. El proximo mensaje arranca de cero.");
        }

        return self::SUCCESS;
    }
}

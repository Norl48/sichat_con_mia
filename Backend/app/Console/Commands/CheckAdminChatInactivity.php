<?php

namespace App\Console\Commands;

use App\Events\Chatlistchange;
use Illuminate\Console\Command;
use App\Models\Contact;
use Carbon\Carbon;

class CheckAdminChatInactivity extends Command
{
    // Nombre y descripción del comando
    protected $signature = 'check:admin_chat_inactivity';
    protected $description = 'Establece is_chat_with_admin en 0 si last_admin_interaction fue hace más de 10 minutos';

    public function handle()
    {
        $inactivityLimit = Carbon::now()->subMinutes(10);

        $contacts = Contact::where('is_chat_with_admin', true)
            ->where('last_admin_interaction', '<=', $inactivityLimit)
            ->get();

        foreach ($contacts as $contact) {

            $contact->is_chat_with_admin = false;

            $contact->save();

            event(new Chatlistchange($contact));
        }
        $this->info('Verificación de inactividad completada. Registros actualizados según el tiempo de inactividad.');
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Contact;
use Cache;
use DateTime;
use Exception;
use Carbon\Carbon;
use App\Models\Group;
use App\Models\Message;
use App\Models\Campaign;
use App\Models\WaTemplate;
use App\Traits\WhatsAppTrait;
use Illuminate\Console\Command;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class SendPendingCampaigns extends Command
{
    use WhatsAppTrait;
    // Nombre del comando
    protected $signature = 'campaigns:send-pending';

    // Descripción del comando
    protected $description = 'Envía las campañas que están programadas para ser enviadas y cuyo tiempo de envío ha pasado';

    public function __construct()
    {
        parent::__construct();
    }

    public function handle()
    {
        try {
            if (Cache::has('campaigns_send_lock')) {
                $this->info('Ya se está ejecutando una instancia del comando.');
                return;
            }

            // Crear un lock por 10 minutos
            Cache::put('campaigns_send_lock', true, now()->addMinutes(10));

            ini_set('max_execution_time', 0);
            ini_set('memory_limit', '1024M');
            // Obtener la hora actual
            $currentTimestamp = Carbon::now()->toDateTimeString();

            $dateTime = new DateTime($currentTimestamp);

            $fechaConvertida = $dateTime->format("Y-m-d\TH:i");

            $pendingCampaigns = Campaign::where('is_active', 1)
                ->where('used', 0)
                ->where('timestamp_for_delivery', '<=', $fechaConvertida)
                ->limit(2)
                ->get();


            if ($pendingCampaigns->isEmpty()) {
                $this->info('No hay campañas pendientes para enviar.');
                return;
            }

            foreach ($pendingCampaigns as $campaign) {
                try {
                    // Enviar la campaña
                    $this->send($campaign);

                    // Marcar la campaña como "usada" o enviada
                    $campaign->update(['used' => 1]);

                    // Informar en el log
                    $this->info("Campaña '{$campaign->name}' enviada correctamente.");
                } catch (Exception $e) {
                    // Manejar errores y loguear el error

                    \Log::error('Error al enviar la campaña' . $campaign->name . 'Error: ' . $e->getMessage());
                    $this->error("Error al enviar la campaña '{$campaign->name}'.");
                }
            }
        } catch (Exception $e) {
            \Log::debug($e->getMessage());
        } finally {
            Cache::forget('campaigns_send_lock');
        }
    }


    public function send($campaign)
    {
        try {

            $campaign = Campaign::where('name', $campaign->name)->first();
            if (!$campaign) {
                return ApiResponse::response('error', 'Campaña no encontrada', null, 404);
            }
            if ($campaign->group_id != 1) {
                $group = Group::find($campaign->group_id);
                if (!$group) {
                    return ApiResponse::response('error', 'Grupo no encontrado', null, 404);
                }
                $contacts = $group->contacts;
            } else {
                $contacts = Contact::whereNull("deleted_at")->get();
            }
            if ($contacts->isEmpty()) {
                return ApiResponse::response('error', 'No se encontraron contactos para este grupo', null, 404);
            }

            $template = WaTemplate::where('template_id', $campaign->template_id)->first();
            if (!$template) {
                return ApiResponse::response('error', 'Plantilla no encontrada', null, 404);
            }

            // Utilizar los componentes de la campaña (ya guardados)
            $components = json_decode($campaign->variables, true) ?: [];
            foreach ($contacts as $contact) {
                $apiError = '';
                try {
                    $response = $this->sendTemplate($contact->phone, $template->name, $components, $template->language, false);


                    $fbMessageId = $response['messages'][0]['id'] ?? null;

                    // Verificar si hay un error en la respuesta
                    $apiError = $response['error']['message'] ?? null;
                    if ($apiError) {
                        $apiError = "Error al enviar la campaña: " . $apiError;
                    }

                    // Crear un nuevo mensaje asociado a la campaña y al contacto
                    Message::create([
                        'fb_message_id' => $fbMessageId ?? 'ERROR',
                        'contact_id' => $contact->id,
                        'campaign_id' => $campaign->id,
                        'value' => 'Campaña enviada: ' . $campaign->name . " " . $apiError,
                        'is_message_by_contact' => 0,
                        'status' => 1,
                        'buttons' => "",
                        'components' => "",
                        'error' => $apiError ?? null
                    ]);

                } catch (Exception $ex) {
                    Log::error('Error en el metodo send clase sendPendingCampaings', [$ex]);
                    Message::create([
                        'fb_message_id' => null,
                        'contact_id' => $contact->id,
                        'campaign_id' => $campaign->id,
                        'value' => 'Error al enviar campaña: ' . $campaign->name . " " . $apiError,
                        'is_message_by_contact' => 0,
                        'status' => 5,
                        'buttons' => "",
                        'components' => "",
                        'error' => $ex->getMessage()
                    ]);
                }
            }

            return ApiResponse::response('success', 'Campaña enviada con éxito', $campaign);

        } catch (Exception $e) {
            \Log::error('Error al enviar la campaña' . $campaign->name . 'Error: ' . $e->getMessage());
            return ApiResponse::response('error', 'Error al enviar la campaña: ' . $e->getMessage(), null, 500);
        }
    }






}

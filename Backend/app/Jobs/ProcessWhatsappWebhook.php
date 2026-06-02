<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Message;
use App\Models\Campaign;
use Illuminate\Bus\Queueable;
use App\Events\Chatlistchange;
use App\Models\RespuestaEncuesta;
use Illuminate\Support\Facades\Log;
use App\Models\RegistroConversacion;
use Illuminate\Support\Facades\Http;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Controllers\HelpersChatController;
use App\Http\Controllers\VerificarHorariosController;

class ProcessWhatsappWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $data;

    /**
     * Create a new job instance.
     */
    public function __construct(array $data)
    {
        $this->data = $data;
        $this->onQueue('webhook_queue');
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        try {
        Log::info('Datos para JSON llego al handle:');
        //Log::info('Datos para JSON:', ['data' => $this->data]);

        //$signature = $this->data['signature'];
        $signature = true;

        if ($signature) {

            // Obtener el objeto de mensaje

                $value =  $this->data['entry'][0]['changes'][0]['value'];

                // Manejar actualizaciones de estado de mensaje (sent, delivered, read, failed)
                if (isset($value['statuses'])) {
                    $newStatus = $value['statuses'][0]['status'];
                    $messageFBID = $value['statuses'][0]['id'];
                    $message = Message::where('fb_message_id', $messageFBID)->first();

                    if ($message) {
                        // Actualizar el estado del mensaje según el valor recibido
                        switch ($newStatus) {
                            case "sent":
                                if ($message->status < 2) {
                                    $message->status = 2; // Sent
                                    $this->updateCampaignMetrics($message->campaign_id, 'sended_to');
                                }
                                break;

                            case "delivered":
                                if ($message->status < 3) {
                                    // Solo actualiza 'sended_to' si aún no ha sido contado como enviado
                                    if ($message->status < 2) {
                                        $this->updateCampaignMetrics($message->campaign_id, 'sended_to');
                                    }
                                    $message->status = 3; // Delivered
                                    $this->updateCampaignMetrics($message->campaign_id, 'delivered_to');
                                }
                                break;

                            case "read":
                                if ($message->status < 4) {
                                    // Actualiza los conteos anteriores si aún no han sido contados
                                    if ($message->status < 2) {
                                        $this->updateCampaignMetrics($message->campaign_id, 'sended_to');
                                    }
                                    if ($message->status < 3) {
                                        $this->updateCampaignMetrics($message->campaign_id, 'delivered_to');
                                    }
                                    $message->status = 4; // Read
                                    $this->updateCampaignMetrics($message->campaign_id, 'read_by');
                                }
                                break;

                            case "failed":
                                if ($message->status < 5) {
                                    $message->status = 5; // Failed
                                    $message->error = $value['statuses'][0]['errors'][0]['message'] ?? 'Error desconocido';
                                }
                                break;
                        }

                        // Guardar los cambios del mensaje en la base de datos
                        $message->update();
                    }

                } else {
                    // Procesamiento de nuevos mensajes recibidos aquí (texto, multimedia, interactivos, etc.)
                    $phone = $value['messages'][0]['from'];
                    $type = $value['messages'][0]['type'];
                    $name = $value['contacts'][0]['profile']['name'];
                    $messageID = $value['messages'][0]['id'];

                    // Buscar contacto
                    $contact = Contact::where('phone', $phone)->orWhere('phone', "+" . $phone)->first();
                    if (!$contact) {
                        // Crear un nuevo contacto
                        $contact = Contact::create([
                            'name' => $name,
                            'phone' => $phone,
                            'has_chat' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                            'last_support_reply_at' => null,
                            'last_reply_at' => now(),
                            "last_message" => "",
                            "is_last_message_by_contact" => true,
                        ]);
                    }



                    // Procesar diferentes tipos de mensajes
                    if ($type == "location") {
                        // Procesar mensaje de ubicación
                        $latitude = $value['messages'][0]['location']['latitude'];
                        $longitude = $value['messages'][0]['location']['longitude'];
                        $locationName = $value['messages'][0]['location']['name'] ?? 'Sin nombre';
                        $address = $value['messages'][0]['location']['address'] ?? 'Sin dirección';

                        $message = $contact->sendMessage("Ubicación recibida", true, false, "LOCATION", $messageID);
                        $message->header_location = json_encode([
                            'latitude' => $latitude,
                            'longitude' => $longitude,
                            'name' => $locationName,
                            'address' => $address,
                        ]);
                        $message->save();

                        Log::info("Ubicación recibida: $locationName, $address (Latitud: $latitude, Longitud: $longitude)");
                    } else if ($type == "image") {
                        // Procesar imagen
                        $urlLink = $this->downloadAndStoreMediaImg($value['messages'][0]['image']['id'], ".jpg");
                        $message = $contact->sendMessage($urlLink, true, false, "IMAGE", $messageID);
                    } else if ($type == "audio") {
                        // Procesar audio
                        $urlLink = $this->downloadAndStoreMedia($value['messages'][0]['audio']['id'], '.ogg');
                        $message = $contact->sendMessage($urlLink, true, false, "AUDIO", $messageID);
                    } else if ($type == "video") {
                        $urlLink = $this->downloadAndStoreMediaVideo($value['messages'][0]['video']['id'], '.mp4');
                        $message = $contact->sendMessage($urlLink, true, false, "VIDEO", $messageID);
                    } else if ($type == "document") {
                        // Procesar documento
                        $mimeType = $value['messages'][0]['document']['mime_type'];
                        $extension = '.doc'; // Valor por defecto para documentos

                        if ($mimeType == 'application/pdf') {
                            $extension = '.pdf';
                        } else if ($mimeType == 'application/vnd.ms-excel') {
                            $extension = '.xls';
                        } else if ($mimeType == 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
                            $extension = '.docx';
                        }

                        $urlLink = $this->downloadAndStoreMediaDocument($value['messages'][0]['document']['id'], $extension);
                        $message = $contact->sendMessage($urlLink, true, false, "DOCUMENT", $messageID);
                    } else if ($type == "text") {


                        $text = $value['messages'][0]['text']['body'];
                        Log::info('text', [$text]);
                        Log::info('-----------------------------------',[$contact->user_id]);
                        Log::info('-----------------------------------',[$contact->is_chat_with_admin]);

                        $saludos = ["HOLA", "DIAS", "BUENAS", "BUENOS", "QUE TAL", "COMO ESTAS", "DIA", "BUEN", "HAY ALGUIEN", "HELLO", "TARDE", "NOCHE","QUE ONDA","QUE ROLLO"];
                        $patronesAgradecimiento = ["GRACIAS", "THANK YOU", "MERCI", "DANK", "ARIGATO", "TAK","GRACIA"];

                        // Evaluar si el mensaje contiene alguna de las palabras clave
                        if ($this->str_contains_any($text, $saludos) && $contact->user_id == null && $contact->is_chat_with_admin == 0) {
                            $HelpersChatController = new HelpersChatController();
                            $id_contact = $contact->id;
                            $HelpersChatController->enviarConsultores($id_contact);
                        } elseif ($this->str_contains_any($text, $patronesAgradecimiento)) {
                            $mensajeDenada = '¡De nada! Si necesitas más ayuda, no dudes en preguntar.';
                            HelpersChatController::enviarMensajeRandom($contact->id, $mensajeDenada);
                        } elseif( $contact->user_id == null && $contact->is_chat_with_admin == 0) {
                            $mensajeExplicacion = 'Recuerda que soy un bot, puedes preguntarme de otra manera';
                            HelpersChatController::enviarMensajeRandom($contact->id, $mensajeExplicacion);
                        }

                        $message = $contact->sendMessage($text, true, false, "TEXT", $messageID);

                        if (!VerificarHorariosController::enviarDisponibilidad($contact->id, $contact->user_id)) {
                            $contact->sendMessage($message, true, false, "TEXT", $messageID);
                        }
                    }



                        else if ($type == "interactive") {
                        // Procesamiento de mensajes interactivos (respuestas a botones, listas, encuestas)
                        if ($value['messages'][0]['interactive']['type'] == "button_reply") {
                            $messageContent = $value['messages'][0]['interactive']['button_reply']['title'];
                            $contacto = $value['messages'][0]['from'];
                            $contact = Contact::where('phone', $contacto)->first();

                            if ($messageContent == "Reasignar") {
                                if (RegistroConversacion::GetConversation($contact->id) !== 0) {
                                    $messageContent = "Tu consultor ya tomo el soporte no puedes reasignarte";
                                    $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id']);
                                    HelpersChatController::enviarMensajeRandom($contact->id, $messageContent);
                                } else {
                                    $message = $contact->sendMessage($messageContent, true, false, "TEXT", $messageID);
                                    HelpersChatController::volverEnviarConsultores($contact->id);
                                }
                                event(new Chatlistchange($contact));
                            }

                            // Almacenar el ID del botón
                            try {
                                $messageButtonID = $value['messages'][0]['interactive']['button_reply']['id'];
                            } catch (\Throwable $th) {
                                // Handle exception
                            }
                        } elseif ($value['messages'][0]['interactive']['type'] == 'list_reply') {
                            // Procesar respuestas de listas
                            $consultor_id = $value['messages'][0]['interactive']['list_reply']['id'];
                            $contacto = $value['messages'][0]['from'];
                            $contact = Contact::where('phone', $contacto)->first();

                            if (RegistroConversacion::GetConversation($contact->id) !== 0) {
                                $messageContent = "Tu consultor ya tomo el soporte no puedes reasignarte";
                                $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id']);
                                HelpersChatController::enviarMensajeRandom($contact->id, $messageContent);
                            } else {
                                $contact->user_id = $consultor_id;
                                $contact->enable_auto_responses = 0;
                                $contact->update();
                                if (true/*!VerificarHorariosController::enviarDisponibilidad($contact->id, true)*/) {
                                    HelpersChatController::enviarGraciasPorSeleccionar($contact->id);
                                    $messageContent = "Selecciono el consultor " . $value['messages'][0]['interactive']['list_reply']['title'];
                                    $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id']);
                                }
                            }
                            event(new Chatlistchange($contact));
                        } elseif ($value['messages'][0]['interactive']['type'] == 'nfm_reply') {
                            // Procesar respuestas a encuestas
                            $contacto = $value['messages'][0]['from'];
                            $contact = Contact::where('phone', $contacto)->first();
                            RespuestaEncuesta::guardarRespuestaEncuesta($contact->id, $value['messages'][0]);
                            $messageContent = "Contesto la encuesta";
                            $contact->enable_auto_responses = 0;
                            $contact->save();
                            $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id']);
                            HelpersChatController::enviarGraciasPorContestarEncuesta($contact->id);
                            $contact->enable_auto_responses = 1;
                            $contact->save();
                            event(new Chatlistchange($contact));
                        }
                    }

                }

                return response('EVENT_RECEIVED', 200);
            }} catch (\Exception $e) {
                Log::error('Error processing webhook: ' . $e->getMessage());
                return response('EVENT_ERROR', 500);
            }
    }
    public function backoff()
    {
        return [1, 3, 6]; // Retrasos entre reintentos
    }

    private function updateCampaignMetrics($campaignId, $field)
    {
        if ($campaignId) {
            $campaign = Campaign::where('id', $campaignId)->first();
            if ($campaign) {
                $campaign->increment($field);
                $campaign->update();
            }
        }
    }
    public function verify(Request $request)
    {
        // Log para depurar los parámetros recibidos
        Log::info('Verification request received:', $request->query());

        // Recupera los parámetros de la consulta GET
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        // Verifica si se han recibido 'hub_mode' y 'hub_verify_token'
        if ($mode && $token) {
            Log::info(env('WHATSAPP_VERIFY_TOKEN'));

            // Verifica si el modo es 'subscribe' y el token es el correcto
            if ($mode === 'subscribe' && $token === env('WHATSAPP_VERIFY_TOKEN')) {
                Log::info('Webhook verified successfully');
                return response($challenge, 200);
            } else {
                Log::warning('Webhook verification failed: invalid token or mode');
                return response('Forbidden', 403);
            }
        }

        // Loguea si faltan parámetros en la solicitud
        Log::warning('Webhook verification failed: missing parameters');
        return response('Bad Request', 400);
    }

    private function downloadAndStoreMedia($mediaId, $extension)
    {
        try {
            Log::info('Iniciando la descarga de media', [$mediaId]);
            $whatsappPhoneId = env('WHATSAPP_PHONE_ID');
            $accessToken = env('WHATSAPP_ACCESS_TOKEN');

            // URL para obtener la URL del archivo multimedia
            $url = "https://graph.facebook.com/v20.0/{$mediaId}?phone_number_id=" . $whatsappPhoneId;

            // Hacer la primera solicitud para obtener la URL del archivo
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
            ])->get($url);

            Log::info('Respuesta del API para obtener URL del archivo', ['status' => $response->status(), 'body' => $response->body()]);

            // Verificar si la respuesta es exitosa y obtener la URL del archivo
            if ($response->status() == 200) {
                $mediaData = json_decode($response->body(), true);
                $mediaUrl = $mediaData['url'];
                Log::info('URL del archivo obtenida', ['url' => $mediaUrl]);

                // Hacer una segunda solicitud para descargar el archivo utilizando la URL obtenida
                $mediaResponse = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $accessToken,
                ])->get($mediaUrl);

                // Verificar si la descarga fue exitosa
                if ($mediaResponse->status() == 200) {
                    // Obtener el contenido binario del archivo
                    $mediaContent = $mediaResponse->body();  // Debe ser contenido binario

                    // Definir la ruta donde se guardará el archivo
                    $fileName = 'audiosWhatsapp/' . uniqid() . $extension;
                    Log::info('Guardando archivo en: ' . $fileName);

                    // Asegurarse de que la carpeta exista
                    if (!is_dir(public_path('audiosWhatsapp'))) {
                        mkdir(public_path('audiosWhatsapp'), 0755, true);
                    }

                    // Guardar el archivo directamente en la carpeta public/audiosWhatsapp
                    file_put_contents(public_path($fileName), $mediaContent);

                    // Retornar la ruta del archivo guardado
                    return $fileName;
                } else {
                    Log::error('Error al descargar el archivo multimedia: Código de estado ' . $mediaResponse->status());
                }
            } else {
                Log::error('Error al obtener la URL del archivo multimedia: Código de estado ' . $response->status());
            }
        } catch (\Exception $e) {
            Log::error('Error al procesar el webhook: ' . $e->getMessage());
            return response('EVENT_ERROR', 500);
        }
    }

    private function downloadAndStoreMediaImg($mediaId, $extension)
    {
        try {
            Log::info('Iniciando la descarga de media', [$mediaId]);
            $whatsappPhoneId = env('WHATSAPP_PHONE_ID');
            $accessToken = env('WHATSAPP_ACCESS_TOKEN');

            // URL para obtener la URL del archivo multimedia
            $url = "https://graph.facebook.com/v20.0/{$mediaId}?phone_number_id=" . $whatsappPhoneId;

            // Hacer la primera solicitud para obtener la URL del archivo
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
            ])->get($url);

            Log::info('Respuesta del API para obtener URL del archivo', ['status' => $response->status(), 'body' => $response->body()]);

            // Verificar si la respuesta es exitosa y obtener la URL del archivo
            if ($response->status() == 200) {
                $mediaData = json_decode($response->body(), true);
                $mediaUrl = $mediaData['url'];
                Log::info('URL del archivo obtenida', ['url' => $mediaUrl]);

                // Hacer una segunda solicitud para descargar el archivo utilizando la URL obtenida
                $mediaResponse = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $accessToken,
                ])->get($mediaUrl);

                // Verificar si la descarga fue exitosa
                if ($mediaResponse->status() == 200) {
                    // Obtener el contenido binario del archivo
                    $mediaContent = $mediaResponse->body();  // Debe ser contenido binario

                    // Definir la ruta donde se guardará el archivo
                    $name = uniqid() . $extension;
                    $fileName = 'imagesWhatsapp/' . $name;
                    Log::info('Guardando archivo en: ' . $fileName);

                    // Asegurarse de que la carpeta exista
                    if (!is_dir(public_path('audiosWhatsapp'))) {
                        mkdir(public_path('audiosWhatsapp'), 0755, true);
                    }

                    // Guardar el archivo directamente en la carpeta public/audiosWhatsapp
                    file_put_contents(public_path($fileName), $mediaContent);

                    // Retornar la ruta del archivo guardado
                    return $name;
                } else {
                    Log::error('Error al descargar el archivo multimedia: Código de estado ' . $mediaResponse->status());
                }
            } else {
                Log::error('Error al obtener la URL del archivo multimedia: Código de estado ' . $response->status());
            }
        } catch (\Exception $e) {
            Log::error('Error al procesar el webhook: ' . $e->getMessage());
            return response('EVENT_ERROR', 500);
        }
    }

    private function downloadAndStoreMediaVideo($mediaId, $extension)
    {
        try {
            Log::info('Iniciando la descarga de video', [$mediaId]);
            $whatsappPhoneId = env('WHATSAPP_PHONE_ID');
            $accessToken = env('WHATSAPP_ACCESS_TOKEN');

            // URL para obtener la URL del archivo multimedia
            $url = "https://graph.facebook.com/v20.0/{$mediaId}?phone_number_id=" . $whatsappPhoneId;

            // Hacer la primera solicitud para obtener la URL del archivo
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
            ])->get($url);

            Log::info('res', [$response]);
            if ($response->status() == 200) {
                $mediaData = json_decode($response->body(), true);
                $mediaUrl = $mediaData['url'];
                Log::info('URL del archivo multimedia: ' . $mediaUrl);

                // Hacer una segunda solicitud para descargar el archivo utilizando la URL obtenida
                $mediaResponse = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $accessToken,
                ])->get($mediaUrl);

                Log::info('mediaRespose', [$mediaResponse]);

                if ($mediaResponse->status() == 200) {
                    $mediaContent = $mediaResponse->body();  // Debe ser contenido binario
                    $fileName = 'videosWhatsapp/' . uniqid() . $extension;
                    Log::info('paso if');
                    if (!is_dir(public_path('videosWhatsapp'))) {
                        mkdir(public_path('videosWhatsapp'), 0755, true);
                    }

                    file_put_contents(public_path($fileName), $mediaContent);
                    Log::info('guardo archivo');
                    Log::info('return file', [$fileName]);
                    return $fileName;
                }
            }
        } catch (\Exception $e) {
            Log::error('Error al procesar el webhook: ' . $e->getMessage());
            return response('EVENT_ERROR', 500);
        }
    }
    private function downloadAndStoreMediaDocument($mediaId, $extension)
    {
        try {
            Log::info('Iniciando la descarga de media', [$mediaId]);
            $whatsappPhoneId = env('WHATSAPP_PHONE_ID');
            $accessToken = env('WHATSAPP_ACCESS_TOKEN');

            // URL para obtener la URL del archivo multimedia
            $url = "https://graph.facebook.com/v20.0/{$mediaId}?phone_number_id=" . $whatsappPhoneId;

            // Hacer la primera solicitud para obtener la URL del archivo
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
            ])->get($url);

            Log::info('Respuesta del API para obtener URL del archivo', ['status' => $response->status(), 'body' => $response->body()]);

            // Verificar si la respuesta es exitosa y obtener la URL del archivo
            if ($response->status() == 200) {
                $mediaData = json_decode($response->body(), true);
                $mediaUrl = $mediaData['url'];
                Log::info('URL del archivo obtenida', ['url' => $mediaUrl]);

                // Hacer una segunda solicitud para descargar el archivo utilizando la URL obtenida
                $mediaResponse = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $accessToken,
                ])->get($mediaUrl);

                // Verificar si la descarga fue exitosa
                if ($mediaResponse->status() == 200) {
                    // Obtener el contenido binario del archivo
                    $mediaContent = $mediaResponse->body();  // Debe ser contenido binario

                    // Definir la ruta donde se guardará el archivo
                    $fileName = 'documentsWhatsapp/' . uniqid() . $extension;
                    Log::info('Guardando archivo en: ' . $fileName);

                    // Asegurarse de que la carpeta exista
                    if (!is_dir(public_path('documentsWhatsapp'))) {
                        mkdir(public_path('documentsWhatsapp'), 0755, true);
                    }

                    // Guardar el archivo directamente en la carpeta public/documentsWhatsapp
                    file_put_contents(public_path($fileName), $mediaContent);

                    // Retornar la ruta del archivo guardado
                    return $fileName;
                } else {
                    Log::error('Error al descargar el archivo multimedia: Código de estado ' . $mediaResponse->status());
                }
            } else {
                Log::error('Error al obtener la URL del archivo multimedia: Código de estado ' . $response->status());
            }
        } catch (\Exception $e) {
            Log::error('Error al procesar el webhook: ' . $e->getMessage());
            return response('EVENT_ERROR', 500);
        }
    }

    private function str_contains_any($text, $patterns) {
        foreach ($patterns as $pattern) {
            if (stripos($text, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

}

<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\BotPhoneNumber;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Http\Request;
use App\Events\Chatlistchange;
use App\Models\RespuestaEncuesta;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Models\RegistroConversacion;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\HelpersChatController;
use App\Http\Controllers\VerificarHorariosController;
use App\Services\Flow\FlowDispatcher;
use App\Services\Flow\FlowInputInterpreter;
use App\Services\Microsip\MicrosipAuthorizationResponderService;
use App\Services\Microsip\MicrosipAuthorizationWhatsAppService;
use App\Services\Whatsapp\WhatsAppCredentials;

/**
 * FlowMaker (Prompt 4.5) - propagacion de input rico al motor.
 *
 * Estrategia B: el dispatch del motor FlowMaker se hace aqui, no en
 * Contact::botReply(). Razon: las ramas interactive (button_reply/list_reply)
 * del webhook nunca pasan por el funnel sendMessage->botReply (se consumen como
 * seleccion de consultor), asi que un parametro enroscado por sendMessage
 * (Estrategia A) jamas veria el button_id/list_id que los flujos necesitan.
 * Este controller es el unico punto donde el payload crudo de todos los tipos
 * esta disponible antes de que la logica legacy lo consuma.
 */
class WhatsappWebhookController extends Controller
{
    // Procesa los mensajes entrantes de WhatsApp
    public function handle(Request $request)
    {
        $signature = $request->header('x-hub-signature-256');


        if ($signature) {

            // Obtener el objeto de mensaje
            try {
                $value = $request->entry[0]['changes'][0]['value'];
                \Log::debug(json_encode($value));

                // Manejar actualizaciones de estado de mensaje (sent, delivered, read, failed)
                if (isset($value['statuses'])) {
                    $newStatus = $value['statuses'][0]['status'];
                    $messageFBID = $value['statuses'][0]['id'];
                    $message = Message::where('fb_message_id', $messageFBID)->first();

                    if ($message) {
                        switch ($newStatus) {
                            case "sent":
                                if ($message->status < 2 || $message->status == 5) {
                                    $message->status = 2; // Sent
                                    $this->updateCampaignMetrics($message->campaign_id, 'sended_to');
                                }
                                break;

                            case "delivered":
                                if ($message->status < 3 || $message->status == 5) {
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
                        event(new MessageSent($message, true));
                    }

                } else if(isset($value['messages'])){
                    // Procesamiento de nuevos mensajes recibidos aquí (texto, multimedia, interactivos, etc.)
                    $phone = $value['messages'][0]['from'];
                    $type = $value['messages'][0]['type'];
                    $name = $value['contacts'][0]['profile']['name'];
                    $messageID = $value['messages'][0]['id'];
                    $context = null;
                    if(isset($value['messages'][0]['context'])){
                        $context = $value['messages'][0]['context']['id'];
                    }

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


                    // Multi-numero (Prompt 10): resolver el BotPhoneNumber por el
                    // phone_number_id que Meta envia en metadata. Si no hay match
                    // se cae al numero principal y, si la tabla esta vacia, a null
                    // (los drivers usan el .env como fallback: cero-downtime).
                    $botPhone = $this->resolveBotPhone($value);

                    // --- Carrito admin: interceptar respuesta a botones de carrito ---
                    if (($value['messages'][0]['type'] ?? null) === 'interactive') {
                        $btnId = $value['messages'][0]['interactive']['button_reply']['id'] ?? null;
                        if ($btnId && $this->handleCartButton($contact, $btnId)) {
                            $this->persistInboundForAgentChat($contact, $value['messages'][0], $type, $messageID, $context, $botPhone);
                            return response('EVENT_RECEIVED', 200);
                        }

                        // Microsip Autorizaciones via mensaje interactivo libre
                        if ($btnId && MicrosipAuthorizationWhatsAppService::isMicrosipAuthButton($btnId)) {
                            $this->handleMicrosipAuthButton($phone, $btnId);
                            $this->persistInboundForAgentChat($contact, $value['messages'][0], $type, $messageID, $context, $botPhone);
                            return response('EVENT_RECEIVED', 200);
                        }
                    }

                    // --- Microsip Autorizaciones via plantilla (type:"button" con payload) ---
                    // Los Quick Reply de plantillas llegan como type:"button" (no "interactive").
                    // El payload contiene el mismo formato msip_auth_{uuid}_{accion}_{id}.
                    if (($value['messages'][0]['type'] ?? null) === 'button') {
                        $btnPayload = $value['messages'][0]['button']['payload'] ?? null;
                        if ($btnPayload && MicrosipAuthorizationWhatsAppService::isMicrosipAuthButton($btnPayload)) {
                            $this->handleMicrosipAuthButton($phone, $btnPayload);
                            $this->persistInboundForAgentChat($contact, $value['messages'][0], $type, $messageID, $context, $botPhone);
                            return response('EVENT_RECEIVED', 200);
                        }
                    }

                    // FlowMaker (Prompt 4.5): gate de input rico. Si un flujo esta
                    // activo o un trigger matchea, el motor toma el mensaje con el
                    // payload crudo completo (button_id / list_id / coordenadas /
                    // media_id). Se persiste para el chat del agente y se corta la
                    // logica legacy. Si no, se cae al codigo legacy intacto.
                    if ($this->dispatchToFlowMaker($contact, $value['messages'][0], $botPhone)) {
                        $this->persistInboundForAgentChat($contact, $value['messages'][0], $type, $messageID, $context, $botPhone);
                        return response('EVENT_RECEIVED', 200);
                    }

                    // Procesar diferentes tipos de mensajes
                    if ($type == "location") {
                        // Procesar mensaje de ubicación
                        $latitude = $value['messages'][0]['location']['latitude'];
                        $longitude = $value['messages'][0]['location']['longitude'];
                        $locationName = $value['messages'][0]['location']['name'] ?? 'Sin nombre';
                        $address = $value['messages'][0]['location']['address'] ?? 'Sin dirección';

                        $message = $contact->sendMessage("Ubicación recibida", true, false, "LOCATION", $messageID, $context);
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
                        $message = $contact->sendMessage($urlLink, true, false, "IMAGE", $messageID, $context);
                    } else if ($type == "audio") {
                        // Procesar audio
                        $urlLink = $this->downloadAndStoreMedia($value['messages'][0]['audio']['id'], '.ogg');
                        $message = $contact->sendMessage($urlLink, true, false, "AUDIO", $messageID, $context);
                    } else if ($type == "video") {
                        $urlLink = $this->downloadAndStoreMediaVideo($value['messages'][0]['video']['id'], '.mp4');
                        $message = $contact->sendMessage($urlLink, true, false, "VIDEO", $messageID, $context);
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
                        $message = $contact->sendMessage($urlLink, true, false, "DOCUMENT", $messageID, $context);
                    } else if ($type == "text") {

                        if (!VerificarHorariosController::enviarDisponibilidad($contact->id, $contact->user_id)) {
                            $text = $value['messages'][0]['text']['body'];
                            $message = $contact->sendMessage($text, true, false, "TEXT", $messageID, $context);

                        } else {
                            $text = $value['messages'][0]['text']['body'];
                            $messageToBeSend = Message::create([
                                "contact_id" => $contact->id,
                                "value" => $text,
                                "header_image" =>"",
                                "header_document" => "",
                                "header_video" => "",
                                "header_audio" => "",
                                "header_location" => "",
                                "is_message_by_contact" => true,
                                "is_campign_messages" => false,
                                "status" => 1,
                                "buttons" => "[]",
                                "components" => "",
                                "fb_message_id" => $messageID,
                                "context_fb_message_id" => $context
                            ]);
                            event(new MessageSent($messageToBeSend, false));
                        }

                    } else if ($type == "interactive") {
                        // Procesamiento de mensajes interactivos (respuestas a botones, listas, encuestas)
                        if ($value['messages'][0]['interactive']['type'] == "button_reply") {
                            $messageContent = $value['messages'][0]['interactive']['button_reply']['title'];
                            $contacto = $value['messages'][0]['from'];
                            $contact = Contact::where('phone', $contacto)->first();

                            if ($messageContent == "Reasignar") {
                                if (RegistroConversacion::GetConversation($contact->id) !== 0) {
                                    $messageContent = "Tu consultor ya tomo el soporte no puedes reasignarte";
                                    $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id'], $context);
                                    HelpersChatController::enviarMensajeRandom($contact->id, $messageContent);
                                } else {
                                    $message = $contact->sendMessage($messageContent, true, false, "TEXT", $messageID, $context);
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
                            // if ($consultor_id == "agendar_cita") {
                            //     HelpersChatController::enviarMensajeRandom($contact->id, "🙇‍♂️ Lo lamentamos, nuestro sitio web encargado de citas no está disponible temporalmente para agendar citas. 📅\n\n📞 Si necesita agendar una, le recomendamos hacerlo vía telefónica.\n\n🙏 Agradecemos su comprensión y ofrecemos disculpas por las molestias ocasionadas. ¡Esperamos restablecer el servicio pronto!");

                            //     // $contact->send_link = 1;
                            //     // $contact->save();
                            //     // HelpersChatController::enviarConsultores($contact->id);

                            // } elseif ($consultor_id == "seleccionar_consultor") {
                                // HelpersChatController::enviarConsultores($contact->id, );

                            // } else {
                                // if ($contact->send_link) {

                                //     $user = User::where('id', $consultor_id)->get()->first();
                                //     if (!$user) {
                                //         HelpersChatController::enviarMensajeRandom($contact->id, 'No se encontro el consultor seleccionado');
                                //     } else if (!$user->link_agenda) {

                                //         HelpersChatController::enviarMensajeRandom($contact->id, 'Este consultor no tiene la opcion de agendar una cita');

                                //     } else {

                                //         // HelpersChatController::enviarMensajeRandom($contact->id, );
                                //         HelpersChatController::enviarMensajeRandom($contact->id, $user->link_agenda);

                                //     }
                                //     $contact->send_link = 0;
                                //     $contact->save();
                                // } else {

                                    if (RegistroConversacion::GetConversation($contact->id) !== 0) {
                                        $messageContent = "Tu consultor ya tomo el soporte no puedes reasignarte";
                                        $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id'], $context);
                                        HelpersChatController::enviarMensajeRandom($contact->id, $messageContent);
                                    } else {
                                        $contact->user_id = $consultor_id;
                                        $contact->enable_auto_responses = 0;
                                        $contact->update();
                                        if (!VerificarHorariosController::enviarDisponibilidad($contact->id, true)) {

                                            HelpersChatController::enviarGraciasPorSeleccionar($contact->id);

                                            $messageContent = "Selecciono el consultor " . $value['messages'][0]['interactive']['list_reply']['title'];

                                            $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id'], $context);

                                        }
                                    }
                                // }

                            // }
                            event(new Chatlistchange($contact));
                        } elseif ($value['messages'][0]['interactive']['type'] == 'nfm_reply') {
                            // Procesar respuestas a encuestas (solo nfm_reply; list_reply ya se
                            // manejo arriba como seleccion de consultor, no como encuesta).
                            $contacto = $value['messages'][0]['from'];
                            $contact = Contact::where('phone', $contacto)->first();
                            RespuestaEncuesta::guardarRespuestaEncuesta($contact->id, $value['messages'][0]);
                            $messageContent = "Contesto la encuesta";
                            $contact->enable_auto_responses = 0;
                            $contact->save();
                            $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id'], $context);
                            HelpersChatController::enviarGraciasPorContestarEncuesta($contact->id);
                            $contact->enable_auto_responses = 1;
                            $contact->save();
                            event(new Chatlistchange($contact));
                        }
                    }

                }

                return response('EVENT_RECEIVED', 200);
            } catch (\Exception $e) {
                Log::error('Error processing webhook: ' . $e->getMessage());
                return response('EVENT_ERROR', 500);
            }
        } else {
            Log::warning('WhatsApp Webhook Verification Failed');
            return response()->json(['status' => 'invalid signature'], 400);
        }
    }

    /**
     * Construye un UserInput rico desde el payload crudo del webhook y lo pasa
     * al motor FlowMaker. Ante cualquier fallo devuelve false para que el caller
     * siga con el flujo legacy intacto (mismo contrato que tenia Contact::botReply()).
     */
    private function dispatchToFlowMaker(Contact $contact, array $rawMessage, ?BotPhoneNumber $botPhone = null): bool
    {
        try {
            // Multi-numero: pasar token/phone_id del numero que recibio para
            // que la resolucion de media (resolveMediaUrl) use sus credenciales.
            $userInput = app(FlowInputInterpreter::class)->fromWhatsapp(
                $rawMessage,
                $botPhone?->getAccessToken(),
                $botPhone?->phone_number_id,
            );
            $dispatch = app(FlowDispatcher::class)->handleIncomingMessage($contact, $userInput, 'whatsapp', $botPhone?->id);

            if ($dispatch->status === \App\Services\Flow\DTOs\DispatchResult::STATUS_FAILED) {
                Log::error('FlowMaker dispatch failed (no se cae a legacy)', [
                    'contact_id' => $contact->id,
                    'error' => $dispatch->errorMessage,
                ]);
            }

            return $dispatch->wasHandled();
        } catch (\Throwable $e) {
            Log::error('FlowMaker dispatch fallback to legacy bot: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Si el button_reply.id corresponde a un carrito (cart_accept_/cart_pay_/
     * cart_cancel_), lo procesa y devuelve true (mensaje consumido). Si no es un
     * boton de carrito, devuelve false para que siga el flujo normal.
     */
    private function handleCartButton(\App\Models\Contact $contact, string $btnId): bool
    {
        $map = [
            'cart_accept_' => 'accept',
            'cart_pay_' => 'pay',
            'cart_cancel_' => 'cancel',
        ];

        foreach ($map as $prefix => $accion) {
            if (str_starts_with($btnId, $prefix)) {
                $id = (int) substr($btnId, strlen($prefix));
                $cartOrder = \App\Models\CartOrder::find($id);
                if (!$cartOrder || $cartOrder->contact_id !== $contact->id) {
                    Log::warning('cart_order.boton_sin_match', ['btn_id' => $btnId, 'contact_id' => $contact->id]);
                    return false;
                }
                try {
                    app(\App\Services\Pedidos\CartOrderCoordinator::class)->procesarRespuesta($cartOrder, $accion);
                } catch (\Throwable $e) {
                    Log::error('cart_order.procesar_error', ['error' => $e->getMessage(), 'cart_order_id' => $id]);
                }
                return true;
            }
        }

        return false;
    }

    /**
     * Resuelve el BotPhoneNumber que recibio el mensaje a partir del
     * phone_number_id que Meta envia en metadata. Estrategia cero-downtime:
     * si no hay match exacto se usa el numero principal, y si la tabla esta
     * vacia se devuelve null (el driver legacy cae al .env). Nunca corta el
     * webhook por un numero desconocido.
     */
    private function resolveBotPhone(array $value): ?BotPhoneNumber
    {
        $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;

        if ($phoneNumberId) {
            $botPhone = BotPhoneNumber::findByPhoneNumberId((string) $phoneNumberId);
            if ($botPhone !== null) {
                return $botPhone;
            }
            if (BotPhoneNumber::query()->exists()) {
                Log::warning('Webhook para phone_number_id sin BotPhoneNumber asociado', [
                    'phone_number_id' => $phoneNumberId,
                ]);
            }
        }

        return BotPhoneNumber::primary();
    }

    /**
     * Persiste el mensaje entrante cuando el FlowMaker ya lo proceso, para que
     * el chat del agente humano siga viendo lo mismo. Refleja la representacion
     * legacy por tipo pero con skipBotReply para no re-disparar el bot legacy.
     * No relanza excepciones: un fallo de persistencia no debe tumbar el webhook.
     */
    private function persistInboundForAgentChat(Contact $contact, array $rawMessage, $type, $messageID, $context, ?BotPhoneNumber $botPhone = null): void
    {
        try {
            // Multi-numero (Prompt 10): la URL de media de Meta solo es
            // descargable con el token del numero que la recibio. Si no hay
            // numero resuelto, los download* caen al .env (legacy).
            $mediaToken = $botPhone?->getAccessToken();
            $mediaPhoneId = $botPhone?->phone_number_id;

            switch ($type) {
                case 'text':
                    $contact->sendMessage($rawMessage['text']['body'] ?? '', true, false, "TEXT", $messageID, $context, true);
                    break;

                case 'location':
                    $message = $contact->sendMessage("Ubicación recibida", true, false, "LOCATION", $messageID, $context, true);
                    $message->header_location = json_encode([
                        'latitude' => $rawMessage['location']['latitude'] ?? null,
                        'longitude' => $rawMessage['location']['longitude'] ?? null,
                        'name' => $rawMessage['location']['name'] ?? 'Sin nombre',
                        'address' => $rawMessage['location']['address'] ?? 'Sin dirección',
                    ]);
                    $message->save();
                    break;

                case 'image':
                    $urlLink = $this->downloadAndStoreMediaImg($rawMessage['image']['id'], ".jpg", $mediaToken, $mediaPhoneId);
                    $contact->sendMessage($urlLink, true, false, "IMAGE", $messageID, $context, true);
                    break;

                case 'audio':
                    $urlLink = $this->downloadAndStoreMedia($rawMessage['audio']['id'], '.ogg', $mediaToken, $mediaPhoneId);
                    $contact->sendMessage($urlLink, true, false, "AUDIO", $messageID, $context, true);
                    break;

                case 'video':
                    $urlLink = $this->downloadAndStoreMediaVideo($rawMessage['video']['id'], '.mp4', $mediaToken, $mediaPhoneId);
                    $contact->sendMessage($urlLink, true, false, "VIDEO", $messageID, $context, true);
                    break;

                case 'document':
                    $mimeType = $rawMessage['document']['mime_type'] ?? '';
                    $extension = '.doc';
                    if ($mimeType == 'application/pdf') {
                        $extension = '.pdf';
                    } else if ($mimeType == 'application/vnd.ms-excel') {
                        $extension = '.xls';
                    } else if ($mimeType == 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
                        $extension = '.docx';
                    }
                    $urlLink = $this->downloadAndStoreMediaDocument($rawMessage['document']['id'], $extension, $mediaToken, $mediaPhoneId);
                    $contact->sendMessage($urlLink, true, false, "DOCUMENT", $messageID, $context, true);
                    break;

                case 'interactive':
                    $interactive = $rawMessage['interactive'] ?? [];
                    $title = $interactive['button_reply']['title']
                        ?? $interactive['list_reply']['title']
                        ?? 'Respuesta interactiva';
                    $contact->sendMessage($title, true, false, "TEXT", $messageID, $context, true);
                    break;
            }
        } catch (\Throwable $e) {
            Log::error('FlowMaker persistInboundForAgentChat failed: ' . $e->getMessage());
        }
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
    // Verificación del webhook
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
            $verifyToken = WhatsAppCredentials::verifyToken();
            Log::info($verifyToken);

            // Verifica si el modo es 'subscribe' y el token es el correcto
            if ($mode === 'subscribe' && $token === $verifyToken) {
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

    private function downloadAndStoreMedia($mediaId, $extension, ?string $accessToken = null, ?string $phoneId = null)
    {
        try {
            Log::info('Iniciando la descarga de media', [$mediaId]);
            $whatsappPhoneId = $phoneId ?: WhatsAppCredentials::phoneId();
            $accessToken = $accessToken ?: WhatsAppCredentials::accessToken();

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
                    $fileName = 'audiosWhatsapp/' . $name;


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

    private function downloadAndStoreMediaImg($mediaId, $extension, ?string $accessToken = null, ?string $phoneId = null)
    {
        try {
            Log::info('Iniciando la descarga de media', [$mediaId]);
            $whatsappPhoneId = $phoneId ?: WhatsAppCredentials::phoneId();
            $accessToken = $accessToken ?: WhatsAppCredentials::accessToken();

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

    private function downloadAndStoreMediaVideo($mediaId, $extension, ?string $accessToken = null, ?string $phoneId = null)
    {
        try {
            Log::info('Iniciando la descarga de video', [$mediaId]);
            $whatsappPhoneId = $phoneId ?: WhatsAppCredentials::phoneId();
            $accessToken = $accessToken ?: WhatsAppCredentials::accessToken();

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
    // =========================================================================
    // Módulo Autorizaciones Microsip
    // =========================================================================

    /**
     * Intercepta respuestas a botones con prefix msip_auth_ y procesa la
     * autorización o rechazo de una solicitud Microsip.
     *
     * Flujo:
     *  1. Parsear UUID, acción y authorizer_id del button_id.
     *  2. Validar que el teléfono que responde coincida con el del autorizador.
     *  3. Llamar al MicrosipAuthorizationResponderService (máquina de estados).
     *  4. Enviar el mensaje WhatsApp de confirmación apropiado.
     *
     * El método siempre consume el botón (no devuelve false) porque el
     * formato msip_auth_ es propiedad de este módulo; si hay un error de
     * parseo o un fallo de validación, se avisa al usuario por WhatsApp.
     */
    private function handleMicrosipAuthButton(string $fromPhone, string $btnId): void
    {
        $whatsapp = app(MicrosipAuthorizationWhatsAppService::class);

        // Formato: msip_auth_{uuid}_{AUTORIZADO|RECHAZADO}_{authorizer_id}
        if (!preg_match(
            '/^msip_auth_([0-9a-f\-]{36})_(AUTORIZADO|RECHAZADO)_(\d+)$/',
            $btnId,
            $m
        )) {
            Log::warning('microsip_auth: button_id con formato invalido', ['btn_id' => $btnId]);
            $whatsapp->enviarNoAutorizado($fromPhone);
            return;
        }

        [, $uuid, $accion, $authorizerIdStr] = $m;
        $authorizerId = (int) $authorizerIdStr;

        // Validar que el autorizador exista y esté activo
        $authorizer = \App\Models\Microsip\MicrosipAuthorizer::find($authorizerId);

        if (!$authorizer || !$authorizer->activo) {
            Log::warning('microsip_auth: autorizador no encontrado o inactivo en webhook', [
                'authorizer_id' => $authorizerId,
                'btn_id'        => $btnId,
            ]);
            $whatsapp->enviarNoAutorizado($fromPhone);
            return;
        }

        // Validar que el teléfono que responde coincida con el autorizador registrado
        if ($this->normalizePhone($fromPhone) !== $this->normalizePhone($authorizer->telefono_whatsapp)) {
            Log::warning('microsip_auth: telefono no coincide con autorizador', [
                'from_phone'       => $fromPhone,
                'authorizer_phone' => $authorizer->telefono_whatsapp,
                'authorizer_id'    => $authorizerId,
            ]);
            $whatsapp->enviarNoAutorizado($fromPhone);
            return;
        }

        // Delegar al servicio de negocio
        $result = app(MicrosipAuthorizationResponderService::class)->responder(
            uuid:         $uuid,
            accion:       $accion,
            authorizerId: $authorizerId,
            mensaje:      null,
            ip:           null,      // El webhook no tiene IP de origen confiable
            userAgent:    'WhatsApp'
        );

        if (!$result['success']) {
            $solicitud = $result['solicitud'];

            if ($result['reason'] === MicrosipAuthorizationResponderService::REASON_EXPIRADA && $solicitud) {
                $whatsapp->enviarExpirada($fromPhone, $solicitud);
            } elseif ($solicitud) {
                $whatsapp->enviarYaFueAtendida($fromPhone, $solicitud);
            } else {
                // Solicitud no encontrada (UUID inválido)
                $whatsapp->enviarNoAutorizado($fromPhone);
            }

            return;
        }

        // Éxito: enviar confirmación al autorizador
        try {
            $whatsapp->enviarConfirmacion($authorizer, $result['solicitud'], $accion);
        } catch (\Throwable $e) {
            Log::error('microsip_auth: fallo al enviar confirmacion WA', [
                'authorizer_id' => $authorizerId,
                'error'         => $e->getMessage(),
            ]);
        }
    }

    /**
     * Normaliza un número de teléfono para comparación.
     * Elimina el + inicial y convierte 521XXXXXXXXXX → 52XXXXXXXXXX
     * (Meta suele enviar la variante sin el 1 de larga distancia).
     */
    private function normalizePhone(string $phone): string
    {
        $phone = ltrim($phone, '+');
        $phone = preg_replace('/[\s\-]/', '', $phone);

        // Números mexicanos: 521XXXXXXXXX (13 dígitos) → 52XXXXXXXXX (12 dígitos)
        if (str_starts_with($phone, '521') && strlen($phone) === 13) {
            $phone = '52' . substr($phone, 3);
        }

        return $phone;
    }

    // =========================================================================

    private function downloadAndStoreMediaDocument($mediaId, $extension, ?string $accessToken = null, ?string $phoneId = null)
    {
        try {
            Log::info('Iniciando la descarga de media', [$mediaId]);
            $whatsappPhoneId = $phoneId ?: WhatsAppCredentials::phoneId();
            $accessToken = $accessToken ?: WhatsAppCredentials::accessToken();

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
                    $fileName =  uniqid() . $extension;
                    Log::info('Guardando archivo en: ' . $fileName);

                    // Asegurarse de que la carpeta exista
                    if (!is_dir(public_path('documentsWhatsapp'))) {
                        mkdir(public_path('documentsWhatsapp'), 0755, true);
                    }

                    // Guardar el archivo directamente en la carpeta public/documentsWhatsapp
                    file_put_contents(public_path('documentsWhatsapp/'.$fileName), $mediaContent);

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
}

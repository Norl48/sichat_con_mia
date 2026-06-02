<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\User;
use App\Models\Reply;
use App\Models\Config;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Template;
use Illuminate\Http\Request;
use App\Traits\WhatsAppTrait;
use App\Services\Whatsapp\WhatsAppCredentials;
use Illuminate\Http\Response;
use App\Events\Chatlistchange;
use App\Models\RespuestaEncuesta;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Models\RegistroConversacion;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class HelpersChatController extends Controller
{
    public static function enviarMensajeRandom($id_contact, $texto)
    {
        try {
            $whatsappPhoneId = WhatsAppCredentials::phoneId();
            $whatsappPermanentAccesToken = WhatsAppCredentials::accessToken();
            $sendPhoneNumber = Contact::where('id', $id_contact)->get()->first()->phone;
            $url = WhatsAppTrait::$facebookAPI . $whatsappPhoneId . '/messages';

            $phone = self::formatPhoneNumber($sendPhoneNumber);
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $whatsappPermanentAccesToken,
                'Content-Type' => 'application/json',
            ])->post($url, [
                        "messaging_product" => "whatsapp",
                        "recipient_type" => "individual",
                        "to" => $phone,
                        "type" => "text",
                        "text" => [
                            "body" => $texto
                        ]
                    ]);


            $statusCode = $response->status();
            $content = json_decode($response->body(), true);
            $message = new Message();
            // $message->update_at = now();
            if (isset($content['messages'])) {
                $message->fb_message_id = $content['messages'][0]['id'];
                $message->error = "";
            } else {
                $message->error = isset($content['error']) ? $content['error']['message'] : "Unknown error";
                //dd($content);
            }
            // Guardar el mensaje
            $clean_message = str_replace("\n", '', $texto);
            $message->created_at = now();
            $message->contact_id = $id_contact;
            $message->components = "";
            $message->buttons = "";
            $message->status = 1;
            $message->value = $clean_message;
            $message->save();
            event(new MessageSent($message));
        } catch (\Exception $e) {
            \Log::error("=============== Error ==============");
            \Log::error(json_encode($e));
        }
    }
    public static function enviarConsultores($id_contact)
    {
        // if (VerificarHorariosController::enviarDisponibilidad($id_contact)) {
        //     return;
        // }
        try {
            $whatsappPhoneId = WhatsAppCredentials::phoneId();

            $whatsappPermanentAccesToken = WhatsAppCredentials::accessToken();
            ;

            $sendPhoneNumber = Contact::where('id', $id_contact)->get()->first()->phone;

            $url = WhatsAppTrait::$facebookAPI . $whatsappPhoneId . '/messages';

            $consultores = \DB::select("
                SELECT id, name, descripcion
                FROM users
                WHERE rol = 'CONSULTOR'
                and estatus = 1
                limit 10;
            ");
            $rows = array_map(function ($consultor) {
                if ($consultor->descripcion) {
                    return [
                        "id" => $consultor->id,
                        "title" => $consultor->name,
                        "description" => $consultor->descripcion
                    ];
                } else {
                    return [
                        "id" => $consultor->id,
                        "title" => $consultor->name
                    ];
                }
            }, $consultores);


            $mensaje_saludo = Config::where('key', 'respuestaSaludo')->first();

            $mensaje_saludo = $mensaje_saludo->value;
            $mensaje_saludo = str_replace([" \r\n", " \r", " \n"], '\n', $mensaje_saludo);


            $formattedPhoneNumber = preg_replace('/^52[1]/', '52', $sendPhoneNumber);
            $sendPhoneNumber = '+' . $formattedPhoneNumber;

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $whatsappPermanentAccesToken,
                'Content-Type' => 'application/json',
            ])->post($url, [
                        "messaging_product" => "whatsapp",
                        "recipient_type" => "individual",
                        "to" => $sendPhoneNumber,
                        "type" => "interactive",
                        "interactive" => [
                            "type" => "list",
                            "header" => [
                                "type" => "text",
                                "text" => "Sidev"
                            ],
                            "body" => [
                                "text" => $mensaje_saludo
                            ],
                            "action" => [
                                "button" => "Seleccionar",
                                "sections" => [
                                    [
                                        "rows" => $rows
                                    ],
                                ]
                            ]
                        ]
                    ]);
            $content = json_decode($response->body(), true);
            $message = new Message();
            // $message->update_at = now();
            if (isset($content['messages'])) {
                $message->fb_message_id = $content['messages'][0]['id'];
                $message->error = "";
            } else {
                $message->error = isset($content['error']) ? $content['error']['message'] : "Unknown error";
                //dd($content);
            }
            // Guardar el mensaje
            $message->created_at = now();
            $message->header_text = "Sidev";
            $message->contact_id = $id_contact;
            $message->components = json_encode($rows);
            $message->buttons = "";
            $message->status = 1;
            $message->value = "Mensaje automatico de consultores, selecciona un consultor";
            $message->save();
            event(new MessageSent($message));
        } catch (\Exception $e) {
            \Log::error($e);
        }
    }
    public static function enviarOpciones($id_contact)
    {
        // if (VerificarHorariosController::enviarDisponibilidad($id_contact)) {
        //     return;
        // }
        try {
            $whatsappPhoneId = WhatsAppCredentials::phoneId();

            $whatsappPermanentAccesToken = WhatsAppCredentials::accessToken();
            ;

            $sendPhoneNumber = Contact::where('id', $id_contact)->get()->first()->phone;

            $url = WhatsAppTrait::$facebookAPI . $whatsappPhoneId . '/messages';


            $formattedPhoneNumber = preg_replace('/^52[1]/', '52', $sendPhoneNumber);
            $sendPhoneNumber = '+' . $formattedPhoneNumber;

            $rows = [
                [
                    "id" => "agendar_cita",
                    "title" => "Agendar una cita",
                    "description" => "Programa una cita con un consultor"
                ],
                [
                    "id" => "seleccionar_consultor",
                    "title" => "Soporte",
                    "description" => "Recibe ayuda técnica o consultas"
                ]
            ];


            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $whatsappPermanentAccesToken,
                'Content-Type' => 'application/json',
            ])->post($url, [
                        "messaging_product" => "whatsapp",
                        "recipient_type" => "individual",
                        "to" => $sendPhoneNumber,
                        "type" => "interactive",
                        "interactive" => [
                            "type" => "list",
                            "header" => [
                                "type" => "text",
                                "text" => "Sidev"
                            ],
                            "body" => [
                                "text" => "👋 ¡Hola! Soy SiChat, el asistente virtual de Solutec.\nEstoy aquí para apoyarte 😊\nPor favor, elige una de las siguientes opciones para comenzar:"
                            ],
                            "action" => [
                                "button" => "Seleccionar",
                                "sections" => [
                                    [
                                        "rows" => $rows
                                    ],
                                ]
                            ]
                        ]
                    ]);
            $content = json_decode($response->body(), true);
            $message = new Message();
            // $message->update_at = now();
            if (isset($content['messages'])) {
                $message->fb_message_id = $content['messages'][0]['id'];
                $message->error = "";
            } else {
                $message->error = isset($content['error']) ? $content['error']['message'] : "Unknown error";
                //dd($content);
            }
            // Guardar el mensaje
            $message->created_at = now();
            $message->header_text = "Sidev";
            $message->contact_id = $id_contact;
            $message->components = json_encode($rows);
            $message->buttons = "";
            $message->status = 1;
            $message->value = "Mensaje automatico, selecciona un consultor";
            $message->save();
            event(new MessageSent($message));
        } catch (\Exception $e) {
            \Log::error($e);
        }
    }
    public static function volverEnviarConsultores($id_contact)
    {
        try {

            $whatsappPhoneId = WhatsAppCredentials::phoneId();
            $whatsappPermanentAccesToken = WhatsAppCredentials::accessToken();

            $sendPhoneNumber = Contact::where('id', $id_contact)->first()->phone;
            $consultorActive = Contact::where('id', $id_contact)->first()->user_id;
            $formattedPhoneNumber = preg_replace('/^52[1]/', '52', $sendPhoneNumber);
            $sendPhoneNumber = '+' . $formattedPhoneNumber;

            $url = WhatsAppTrait::$facebookAPI . $whatsappPhoneId . '/messages';

            $consultores = User::select('id', 'name', 'descripcion')
                ->where('rol', 'CONSULTOR')
                ->where('estatus', 1)
                ->where('id', '!=', $consultorActive)
                ->get();

            $rows = $consultores->map(function ($consultor) {
                return [
                    "id" => $consultor->id,
                    "title" => $consultor->name,
                    "description" => $consultor->descripcion ?? null
                ];
            })->toArray();

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $whatsappPermanentAccesToken,
                'Content-Type' => 'application/json',
            ])->post($url, [
                        "messaging_product" => "whatsapp",
                        "recipient_type" => "individual",
                        "to" => $sendPhoneNumber,
                        "type" => "interactive",
                        "interactive" => [
                            "type" => "list",
                            "header" => [
                                "type" => "text",
                                "text" => "Sidev"
                            ],
                            "body" => [
                                "text" => "Elige un nuevo consultor de la lista para ser atendido."
                            ],
                            "action" => [
                                "button" => "Seleccionar",
                                "sections" => [
                                    [
                                        "rows" => $rows
                                    ],
                                ]
                            ]
                        ]
                    ]);

            $message = new Message();
            $content = json_decode($response->body(), true);

            if (isset($content['messages'])) {
                $message->fb_message_id = $content['messages'][0]['id'];
                $message->error = "";
            } else {
                $message->error = isset($content['error']) ? $content['error']['message'] : "Unknown error";
                //dd($content);

                // Guardar el mensaje
                $message->created_at = now();
                $message->header_text = "Sidev";
                $message->contact_id = $id_contact;
                $message->components = json_encode($rows);
                $message->buttons = "";
                $message->status = 1;
                $message->value = "Mensaje automatico, reasignar consultor, Elige un nuevo consultor de la lista para ser atendido.";
                $message->save();
                event(new MessageSent($message));
            }
        } catch (\Exception $e) {
            \Log::error('Error al enviar consultores: ' . $e->getMessage());
        }
    }
    public static function enviarGraciasPorSeleccionar($id_contact)
    {
        try {
            Log::info('llego al gracias');
            $whatsappPhoneId = WhatsAppCredentials::phoneId();
            $whatsappPermanentAccesToken = WhatsAppCredentials::accessToken();
            $sendPhoneNumber = Contact::where('id', $id_contact)->get()->first()->phone;
            $url = WhatsAppTrait::$facebookAPI . $whatsappPhoneId . '/messages';

            $cantidadContactosFila = \DB::selectOne("SELECT COUNT(*) AS count FROM contacts c WHERE c.user_id = (SELECT user_id FROM contacts co WHERE co.id = ?);", [$id_contact])->count;
            $promedioConversaciones = RegistroConversacion::promedioConversaciones(
                \DB::selectOne("SELECT user_id FROM contacts co WHERE co.id = ?", [$id_contact])->user_id
            );
            $promedioConversaciones->avgTime = round($promedioConversaciones->avgTime);
            $texto = null;

            if ($cantidadContactosFila <= 1) {
                $texto = "¡Hola! 😊 Gracias por escribirnos.\n\nEn breve, el consultor se pondrá en contacto contigo.\nSi quieres hablar con otra persona, solo presiona Reasignar.";
            } else {
                $cantidadContactosFila--;
                $tiempoMultiplicado = round($promedioConversaciones->avgTime * $cantidadContactosFila);
                $texto = "¡Hola! 😊 Gracias por escribirnos.\n\nEn breve, el consultor se pondrá en contacto contigo.\nSi quieres hablar con otra persona, solo presiona Reasignar.";

            }

            $formattedPhoneNumber = preg_replace('/^52[1]/', '52', $sendPhoneNumber);
            $sendPhoneNumber = '+' . $formattedPhoneNumber;

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $whatsappPermanentAccesToken,
                'Content-Type' => 'application/json',
            ])->post($url, [
                        "messaging_product" => "whatsapp",
                        "recipient_type" => "individual",
                        "to" => $sendPhoneNumber,
                        "type" => "interactive",
                        "interactive" => [
                            "type" => "button",
                            "body" => [
                                "text" => $texto
                            ],
                            "action" => [
                                "buttons" => [
                                    [
                                        "type" => "reply",
                                        "reply" => [
                                            "id" => "reasignar_consultor",
                                            "title" => "Reasignar"
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]);

            $statusCode = $response->status();
            $content = json_decode($response->body(), true);
            $message = new Message();

            if (isset($content['messages'])) {
                $message->fb_message_id = $content['messages'][0]['id'];
                $message->error = "";
            } else {
                $message->error = isset($content['error']) ? $content['error']['message'] : "Unknown error";
            }

            $clean_message = str_replace("\n", '', $texto);
            $message->created_at = now();
            $message->contact_id = $id_contact;
            $message->components = "";
            $message->buttons = "";
            $message->status = 1;
            $message->value = $clean_message;
            $message->save();
            event(new MessageSent($message));
        } catch (\Exception $e) {
            \Log::error("============= error ===========");
            \Log::error(json_encode($e));
        }
    }
    public static function enviarGraciasPorContestarEncuesta($id_contact)
    {
        try {
            $whatsappPhoneId = WhatsAppCredentials::phoneId();
            $whatsappPermanentAccesToken = WhatsAppCredentials::accessToken();
            $sendPhoneNumber = Contact::where('id', $id_contact)->first()->phone;
            $url = WhatsAppTrait::$facebookAPI . $whatsappPhoneId . '/messages';

            $contact = Contact::where('id', $id_contact)->first();
            if (!$contact) {
                \Log::error("Contacto no encontrado con id: " . $id_contact);
                return false;
            }

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $whatsappPermanentAccesToken,
                'Content-Type' => 'application/json',
            ])->post($url, [
                        "messaging_product" => "whatsapp",
                        "recipient_type" => "individual",
                        "to" => $sendPhoneNumber,
                        "type" => "text",
                        "text" => [
                            "body" => "Queremos darte las gracias por tomarte el tiempo de completar nuestra encuesta. 💡 Tu opinión es increíblemente valiosa para nosotros y nos impulsa a seguir mejorando. 🌟\n\n✨ Si tienes más ideas o comentarios, no dudes en compartirlos. ¡Estamos aquí para escucharte!\n\n📢 ¡Gracias por ayudarnos a ser mejores! 💚"
                        ]
                        // "text" => [
                        //     "body" => "¡Gracias por completar nuestra encuesta! Tu opinión es muy valiosa para nosotros y nos ayudará a mejorar nuestros servicios."
                        // ]
                    ]);

            $statusCode = $response->status();
            $content = json_decode($response->body(), true);
            $message = new Message();

            if (isset($content['messages'])) {
                $message->fb_message_id = $content['messages'][0]['id'];
                $message->error = "";
            } else {
                $message->error = isset($content['error']) ? $content['error']['message'] : "Unknown error";
            }



            $contact->has_chat = 0;
            $contact->save();

            // Guardar el mensaje
            $message->created_at = now();
            $message->contact_id = $id_contact;
            $message->components = "";
            $message->buttons = "";
            $message->status = 1;
            $message->value = "Gracias por contestar la encuesta";
            $message->save();
            event(new MessageSent($message));
        } catch (\Exception $e) {
            \Log::error("=============== Error ==============");
            \Log::error(json_encode($e));
        }
    }
    public static function enviarMensajeMotivoReasignacion($id_contact, $message, $user_id)
    {
        try {
            $whatsappPhoneId = WhatsAppCredentials::phoneId();
            $whatsappPermanentAccesToken = WhatsAppCredentials::accessToken();
            $sendPhoneNumber = Contact::where('id', $id_contact)->get()->first()->phone;
            $url = WhatsAppTrait::$facebookAPI . $whatsappPhoneId . '/messages';
            $user = User::find($user_id);
            if ($message != '') {
                $message = "Una disculpa se asingo tu soporte a " . $user->name . " por el siguiente motivo:\n\n" . $message;
            } else {
                $message = "Se asingo tu soporte a " . $user->name . " debido a que el consultor no esta disponible";
            }
            $clean_message = str_replace("\n", '', $message);
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $whatsappPermanentAccesToken,
                'Content-Type' => 'application/json',
            ])->post($url, [
                        "messaging_product" => "whatsapp",
                        "recipient_type" => "individual",
                        "to" => $sendPhoneNumber,
                        "type" => "text",
                        "text" => [
                            "body" => $message
                        ]
                    ]);


            $statusCode = $response->status();
            $content = json_decode($response->body(), true);
            $message = new Message();
            // $message->update_at = now();
            if (isset($content['messages'])) {
                $message->fb_message_id = $content['messages'][0]['id'];
                $message->error = "";
            } else {
                $message->error = isset($content['error']) ? $content['error']['message'] : "Unknown error";
                //dd($content);
            }
            // Guardar el mensaje
            $message->created_at = now();
            $message->contact_id = $id_contact;
            $message->components = "";
            $message->buttons = "";
            $message->status = 1;
            $message->value = $clean_message;
            $message->save();
            event(new Chatlistchange($id_contact));
            event(new MessageSent($message));
        } catch (\Exception $e) {
            \Log::error("=============== Error ==============");
            \Log::error(json_encode($e));
        }
    }
    public static function enviarEncuesta($id_contact)
    {
        try {
            $whatsappPhoneId = WhatsAppCredentials::phoneId();
            $whatsappPermanentAccesToken = WhatsAppCredentials::accessToken();
            $contact = Contact::where('id', $id_contact)->get()->first();
            $url = WhatsAppTrait::$facebookAPI . $whatsappPhoneId . '/messages';
            $configs = \DB::table('configs')->whereIn('key', [
                'nameSurvey',
                'lenguageSurvey',
                'withImagen',
                'imagenEncuesta',
            ])->pluck('value', 'key');
            $contact->enable_auto_responses = 1;
            $contact->update();

            $componentes = [];
            if ($configs->get("withImagen")) {

                $componentes = [
                    [
                        "type" => "header",
                        "parameters" => [
                            [
                                "type" => "image",
                                "image" => [
                                    "link" => env("APP_URL") . "/imagenes/" . $configs->get("imagenEncuesta")
                                ]
                            ]
                        ]
                    ],
                    [
                        "type" => "button",
                        "sub_type" => "flow",
                        "index" => "0",
                        "parameters" => [
                            [
                                "type" => "action",
                                "action" => [
                                    "flow_token" => "FLOW_TOKEN"
                                ]
                            ]
                        ]
                    ]
                ];
            } else {
                $componentes = [
                    [
                        "type" => "button",
                        "sub_type" => "flow",
                        "index" => "0",
                        "parameters" => [
                            [
                                "type" => "action",
                                "action" => [
                                    "flow_token" => "FLOW_TOKEN"
                                ]
                            ]
                        ]
                    ]
                ];


            }
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $whatsappPermanentAccesToken,
                'Content-Type' => 'application/json',
            ])->post($url, [
                        "messaging_product" => "whatsapp",
                        "to" => $contact->phone,
                        "type" => "template",
                        "template" => [
                            "name" => $configs->get('nameSurvey'),
                            "language" => [
                                "code" => $configs->get('lenguageSurvey')
                            ],
                            "components" => $componentes
                        ]
                    ]);
            $statusCode = $response->status();
            $content = json_decode($response->body(), true);
            $message = new Message();

            if (isset($content['messages']) && is_array($content['messages']) && !empty($content['messages'])) {
                $message->fb_message_id = $content['messages'][0]['id'] ?? null;
                $message->error = "";
            } else {
                $message->error = $content['error']['message'] ?? "Unknown error";
            }

            if (isset($message->fb_message_id)) {
                $id_user = RegistroConversacion::obtenerUltimaConversacion($contact->id);
                RespuestaEncuesta::create(
                    [
                        'id_contacto' => $contact->id,
                        'id_campaing' => NULL,
                        'id_usuario' => $id_user,
                        'fb_message_id_encuesta' => $message->fb_message_id,
                        'respuesta_encuesta' => NULL,
                        'created_at' => now(),
                    ]
                );
            }
            // Guardar el mensaje
            $message->created_at = now();
            $message->contact_id = $id_contact;
            $message->components = json_encode($componentes);
            $message->buttons = "";
            $message->status = 1;
            $message->value = "Encuesta de satisfacción";
            $message->save();
            event(new MessageSent($message));
            // Actualizar el usuario para que siga respondiendo el bot

            return true;
            // Handle the response as needed based on $statusCode and $content
        } catch (\Exception $e) {
            \Log::error("============= error ===========");
            \Log::error(json_encode($e));
            //dd($e);
            // Handle the exception
        }
    }

    private static function formatPhoneNumber($sendPhoneNumber)
    {
        // Verificar si el número comienza con 521 (México)
        if (substr($sendPhoneNumber, 0, 3) === '521') {
            // Reemplaza 521 por +52
            return '+52' . substr($sendPhoneNumber, 3);
        }
        return $sendPhoneNumber; // Si no tiene el prefijo 521, devuelve el número original
    }




}

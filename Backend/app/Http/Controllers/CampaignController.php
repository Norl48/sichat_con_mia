<?php

namespace App\Http\Controllers;

use Exception;
use Carbon\Carbon;
use App\Models\Group;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Campaign;
use App\Models\WaTemplate;
use Illuminate\Http\Request;
use App\Traits\WhatsAppTrait;
use App\Http\Helpers\ApiResponse;
use App\Models\RespuestaEncuesta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator; // Importa la Facade de Validator

class CampaignController extends Controller
{
    use WhatsAppTrait;

    public function index()
    {
        try {
            $campaigns = Campaign::join('wa_templates', 'wa_templates.template_id', '=', 'wa_campaings.template_id')
                ->select(
                    'wa_campaings.id',
                    'wa_campaings.created_at',
                    'wa_campaings.name',
                    'wa_campaings.timestamp_for_delivery',
                    'wa_campaings.send_to',
                    'wa_campaings.sended_to',
                    'wa_campaings.delivered_to',
                    'wa_campaings.read_by',
                    'wa_templates.name as template_name',
                    'wa_campaings.total_contacts as send',


                    DB::raw('(SELECT COUNT(*) FROM contacts) as total_contacts')
                )
                ->orderBy('wa_campaings.created_at', 'desc')
                ->where("wa_campaings.id","!=",1)
                ->get();

            return ApiResponse::response('success', 'Lista de campañas obtenida correctamente', $campaigns);
        } catch (Exception $e) {
            return ApiResponse::response('error', 'Error al obtener campañas: ' . $e->getMessage(), null, 500);
        }
    }
    public function show($id)
    {
        try {
            $campaign = Campaign::join('wa_templates', 'wa_templates.template_id', '=', 'wa_campaings.template_id')
                ->select(
                    'wa_campaings.id',
                    'wa_campaings.created_at',
                    'wa_campaings.name',
                    'wa_campaings.timestamp_for_delivery',
                    'wa_campaings.send_to',
                    'wa_campaings.sended_to',
                    'wa_campaings.delivered_to',
                    'wa_campaings.read_by',
                    'wa_templates.name as template_name',
                    'wa_campaings.total_contacts as send',

                    DB::raw('(SELECT COUNT(*) FROM contacts) as total_contacts')
                )
                ->where('wa_campaings.id', $id)
                ->with('messages.contact')
                ->first();

            if (!$campaign) {
                return ApiResponse::response('error', 'Campaña no encontrada', null, 404);
            }

            return ApiResponse::response('success', 'Campaña obtenida correctamente', $campaign);
        } catch (Exception $e) {
            return ApiResponse::response('error', 'Error al obtener la campaña: ' . $e->getMessage(), null, 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:191',
                'template_id' => 'required|exists:wa_templates,template_id',
                'group_id' => 'required|exists:groups,id',
                'timestamp_for_delivery' => $request->ignore_scheduled_time ? 'nullable|date' : 'required|date',
                'components' => 'nullable|array',
                'media_link' => 'nullable|string|max:191',
                'is_bot_active' => 'boolean',
                'is_bot' => 'boolean',
                'is_api' => 'boolean',
                'is_active' => 'boolean',
                'ignore_scheduled_time' => 'required|boolean',
                'is_all' => 'sometimes|boolean'
            ]);

            if ($validator->fails()) {
                return ApiResponse::response('error', 'Error de validación', $validator->errors(), 400);
            }

            $existingName = Campaign::where('name', $request->name)->first();
            if ($existingName) {
                return ApiResponse::response(status: 'error', message: 'Nombre no disponible', code: 400);
            }

            $template = WaTemplate::where('template_id', $request->template_id)->first();
            if (!$template) {
                return ApiResponse::response('error', 'Plantilla no encontrada', null, 404);
            }

            $components = $request->components;
            $parameters = [];
            $phone = $request->input('phone');
            $components = $request->input('components');
            $hasVariables = $template['hasVariables'];
            $imageBase64 = $request->input('imagen');
            $documentBase64 = $request->input('document');

            $totalContacts = 0;

            if ($request->group_id == 1) {
                $totalContacts = Contact::count();
            } else {
                $group = Group::find($request->group_id);
                $totalContacts = $group->contacts()->count();
                if (!$group) {
                    return ApiResponse::response('error', 'Grupo no encontrado', null, 404);
                }
            }

            $formattedComponents = [];
            $encuesta = '';

            foreach ($components as $component) {
                if (strtolower($component['type']) === 'header' && isset($component['parameters'])) {
                    if (!empty($imageBase64)) {
                        $formattedComponents[] = [
                            'type' => 'header',
                            'parameters' => [
                                    [
                                        'type' => 'image',
                                        'image' => [
                                                'link' => $this->uploadBase64ImageToServer($imageBase64, env('APP_URL'))
                                            ]
                                    ]
                                ]
                        ];
                    } elseif (!empty($documentBase64)) {
                        $formattedComponents[] = [
                            'type' => 'header',
                            'parameters' => [
                                    [
                                        'type' => 'document',
                                        'document' => [
                                                'link' => $this->uploadBase64DocumentToServer($documentBase64, env('APP_URL'))
                                            ]
                                    ]
                                ]
                        ];
                    }
                }

                if (strtolower($component['type']) === 'body' && isset($component['parameters'])) {
                    $formattedBodyParams = [];
                    foreach ($component['parameters'] as $param) {
                        $text = $param['text'];
                        $placeholder = $param['placeholder'];
                        if(isset($placeholder) && is_string($placeholder)){
                            $formattedBodyParams[] = [
                                'type' => 'text',
                                'parameter_name' => $placeholder,
                                'text' => $text
                            ];
                        }else{
                            $formattedBodyParams[] = [
                                'type' => 'text',
                                'text' => $text
                            ];
                        }
                    }
                    $formattedComponents[] = [
                        'type' => 'body',
                        'parameters' => $formattedBodyParams
                    ];
                }

                if (strtolower($component['type']) === 'button' && isset($component['parameters'])) {
                    $formattedComponents[] = [
                        'type' => 'button',
                        'sub_type' => 'copy_code',
                        'index' => '0',
                        'parameters' => [
                                [
                                    'type' => 'COUPON_CODE',
                                    'coupon_code' => $component['parameters'][0]['coupon_code']
                                ]
                            ]
                    ];
                }

                if (strtolower($component['type']) === 'flow') {
                    $formattedComponents[] = $component;
                    $encuesta = 'Encuesta';

                }
            }

            if (empty($formattedComponents)) {
                $formattedComponents = [];
            }


            $campaign = Campaign::create([
                'name' => $request->name,
                'template_id' => $request->template_id,
                'group_id' => $request->group_id,
                'timestamp_for_delivery' => $request->ignore_scheduled_time ? now() : $request->timestamp_for_delivery,
                'variables' => json_encode($formattedComponents),
                'ignore_scheduled_time' => $request->ignore_scheduled_time,
                'total_contacts' => $totalContacts,
                'variables_match' => $encuesta
            ]);

            // if ($request->ignore_scheduled_time) {
            //     return $this->send(new Request(['name' => $campaign->name]));
            // }

            return ApiResponse::response('success', 'Campaña creada con éxito', $campaign, 201);
        } catch (Exception $e) {
            \Log::debug(json_encode($e->getMessage()));
            return ApiResponse::response('error', 'Error al crear la campaña: ' . $e->getMessage(), null, 500);
        }
    }
    public function destroy($id)
    {
        try {
            $campaign = Campaign::find($id);

            if (!$campaign) {
                return ApiResponse::response('error', 'Campaña no encontrada', null, 404);
            }

            $campaign->delete();

            return ApiResponse::response('success', 'Campaña eliminada con éxito');
        } catch (Exception $e) {
            return ApiResponse::response('error', 'Error al eliminar la campaña: ' . $e->getMessage(), null, 500);
        }
    }
    public function send(Request $request)
{
    try {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
        ]);

        if ($validator->fails()) {
            return ApiResponse::response('error', 'Error de validación', $validator->errors(), 422);
        }

        $campaign = Campaign::where('name', $request->name)->first();
        if (!$campaign) {
            return ApiResponse::response('error', 'Campaña no encontrada', null, 404);
        }

        if ($campaign->group_id == 1) {
            $contactsQuery = Contact::query();
        } else {
            $group = Group::find($campaign->group_id);
            if (!$group) {
                return ApiResponse::response('error', 'Grupo no encontrado', null, 404);
            }

            $contactsQuery = $group->contacts();
        }

        if ($contactsQuery->count() === 0) {
            return ApiResponse::response('error', 'No se encontraron contactos para este grupo', null, 404);
        }

        $templateId = trim((string) $campaign->template_id);
        $template = DB::table('wa_templates')->where('template_id', $templateId)->first();

        if (!$template) {
            return ApiResponse::response('error', 'Plantilla no encontrada', null, 404);
        }

        $components = json_decode($campaign->variables, true) ?: [];
        $failedContacts = [];

        $contactsQuery->chunk(20, function ($contacts) use ($template, $components, $campaign, &$failedContacts) {
            foreach ($contacts as $contact) {
                try {
                    $response = $this->sendTemplate(
                        $contact->phone,
                        $template->name,
                        $components,
                        $template->language,
                        false
                    );

                    // Registro del mensaje enviado
                    Message::create([
                        'fb_message_id' => $response['messages'][0]['id'],
                        'contact_id' => $contact->id,
                        'campaign_id' => $campaign->id,
                        'is_campign_messages' => 1,
                        'value' => 'Campaña enviada: ' . $campaign->name,
                        'is_message_by_contact' => 0,
                        'status' => 1,
                        'buttons' => '[]',
                        'components' => '',
                    ]);

                    RespuestaEncuesta::create(
                        [
                            'id_contacto' => $contact->id,
                            'id_campaing' => $campaign->id,
                            'fb_message_id_encuesta' => $response['messages'][0]['id'],
                            'respuesta_encuesta' => NULL,
                            'created_at' => now(),
                        ]
                    );

                } catch (Exception $ex) {
                    Log::error("Error al enviar a {$contact->phone}: {$ex->getMessage()}");
                    $failedContacts[] = $contact->phone;
                }
            }
        });

        $campaign->used = 1;
        $campaign->save();

        $responseMessage = 'Campaña enviada con éxito';
        if (!empty($failedContacts)) {
            $responseMessage .= ', aunque hubo errores al enviar a algunos contactos.';
        }

        return ApiResponse::response('success', $responseMessage, [
            'campaign' => $campaign,
            'failed_contacts' => $failedContacts,
        ]);
    } catch (Exception $e) {
        Log::error("Error global al enviar la campaña: {$e->getMessage()}");
        return ApiResponse::response('error', 'Error al enviar la campaña: ' . $e->getMessage(), null, 500);
    }
}
    public function getTemplateNameById($id)
    {
        // Buscar el template por ID
        $template = WaTemplate::where('template_id', $id)->get()->first();
        if ($template) {
            // Retornar el nombre del template si existe
            return $template->name;
        } else {
            // Manejar el caso donde no se encuentra el template
            return null;//'Template no encontrado';
        }
    }
    private function sendMessage($template_id, $phone)
    {
        try {
            // Aquí iría la integración con el proveedor de mensajería (Twilio, WhatsApp Business, etc.)
            // Ejemplo usando GuzzleHttp para enviar a la API de WhatsApp:
            $client = new \GuzzleHttp\Client();
            $response = $client->post('https://api.whatsapp.com/send', [
                'json' => [
                    'to' => $phone,
                    'template' => $template_id,
                    'message' => 'Este es un mensaje de prueba',
                ]
            ]);

            return json_decode($response->getBody(), true);
        } catch (Exception $e) {
            // Manejar los errores de la API de mensajería
            return ApiResponse::response('error', 'Error al enviar el mensaje: ' . $e->getMessage(), null, 500);
        }
    }
    private function uploadBase64ImageToServer($base64Image, $serverUrl)
    {
        // Decodificar la imagen base64
        $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $base64Image));

        // Crear un nombre único para la imagen
        $imageName = uniqid() . '.jpg';

        // Definir la ruta en tu servidor real (ajusta el servidor URL)
        $path = public_path('imagenes');

        // Asegurarse de que el directorio existe
        if (!file_exists($path)) {
            mkdir($path, 0755, true);
        }

        // Guardar la imagen en el servidor
        file_put_contents($path . '/' . $imageName, $imageData);

        // Retornar el enlace de la imagen en tu servidor
        $linkEnd = $serverUrl . '/imagenes/' . $imageName;
        return $linkEnd;
    }
    private function uploadBase64DocumentToServer($base64Doc, $serverUrl)
    {
        // Extraer el tipo de documento del base64
        if (preg_match('/^data:(application\/[a-zA-Z0-9-.]+);base64,/', $base64Doc, $type)) {
            $documentData = substr($base64Doc, strpos($base64Doc, ',') + 1);
            $documentData = base64_decode($documentData);

            // Obtener la extensión basada en el tipo MIME
            $fileType = explode('/', $type[1]);
            $extension = $fileType[1]; // Ejemplo: pdf, docx, etc.

            // Crear un nombre único para el documento
            $documentName = uniqid() . '.' . $extension;

            // Definir la ruta en tu servidor real (ajusta el servidor URL)
            $path = public_path('documentsWhatsapp');

            // Asegurarse de que el directorio existe
            if (!file_exists($path)) {
                mkdir($path, 0755, true);
            }

            // Guardar el documento en el servidor
            file_put_contents($path . '/' . $documentName, $documentData);

            // Retornar el enlace del documento en tu servidor
            return $serverUrl . '/documentsWhatsapp/' . $documentName;
        } else {
            // Si el base64 no es válido, retornar un error
            throw new Exception('Formato de documento no válido.');
        }
    }
}

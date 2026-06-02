<?php

namespace App\Http\Controllers;

use App\Traits\WhatsAppTrait;
use App\Services\Whatsapp\WhatsAppCredentials;
use GuzzleHttp\Client;
use App\Models\WaTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Http\Helpers\ApiResponse;

class PlantillasController extends Controller
{
    public function fetchTemplates()
    {
        // Obtener las variables de entorno
        $WHATSAPP_ACCOUNT_ID = WhatsAppCredentials::businessAccountId();
        $accessToken = WhatsAppCredentials::accessToken();

        // URL de la API de WhatsApp
        $apiUrl = "https://graph.facebook.com/v20.0/$WHATSAPP_ACCOUNT_ID/message_templates";

        // Configurar el cliente Guzzle
        $client = new Client();

        try {
            // Iniciar la transacción
            DB::beginTransaction();

            // Realizar la solicitud GET a la API de WhatsApp
            $response = $client->request('GET', $apiUrl, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type' => 'application/json',
                ]
            ]);

            $templates = json_decode($response->getBody(), true);

            if (!isset($templates['data']) || empty($templates['data'])) {
                return ApiResponse::response('error', 'No se encontraron plantillas en la respuesta', null, 404);
            }


            // Reemplazo total: vaciamos la tabla (incluido lo soft-deleted) y
            // reinsertamos exactamente lo que devuelve Meta, que es la fuente de
            // verdad. Las campanias referencian por template_id (id de Meta), no
            // por el id local, asi que limpiar no rompe ninguna referencia. Va
            // dentro de la transaccion con DELETE (no TRUNCATE) para poder
            // revertir si la insercion falla y no dejar la tabla vacia.
            WaTemplate::withTrashed()->forceDelete();

            foreach ($templates['data'] as $template) {
                WaTemplate::create([
                    'name' => $template['name'],
                    'status' => $template['status'],
                    // estatus es un flag local tinyint(1), no el estado de Meta:
                    // solo las plantillas APPROVED quedan activas (1).
                    'estatus' => $template['status'] === 'APPROVED' ? 1 : 0,
                    'category' => $template['category'],
                    'language' => $template['language'],
                    'components' => json_encode($template['components']),
                    'template_id' => $template['id'],
                ]);
            }

            // Confirmar la transacción
            DB::commit();

            // Retornar un mensaje de éxito
            return ApiResponse::response('success', 'Plantillas obtenidas y actualizadas con éxito', $templates, 200);

        } catch (\Exception $e) {
            // En caso de error, revertir la transacción
            DB::rollBack();
            Log::debug(json_encode($e->getMessage()));

            // Manejo de errores
            return ApiResponse::response('error', 'Error al obtener las plantillas: ' . $e->getMessage(), null, 500);
        }
    }


    public function getTemplates()
    {
        try {
            // Obtener todas las plantillas activas (estatus = 1) desde la base de datos
            $templates = WaTemplate::whereNull('deleted_at')->get();

            // Verificar si hay plantillas disponibles
            if ($templates->isEmpty()) {
                return ApiResponse::response('error', 'No se encontraron plantillas', null, 404);
            }

            // Formatear los datos para que coincidan con el formato de la API de WhatsApp
            $formattedTemplates = [
                'data' => $templates->map(function ($template) {
                    return [
                        'name' => $template->name,
                        'components' => json_decode($template->components, true), // Decodificar los componentes desde JSON
                        'language' => $template->language,
                        'estatus' => $template->status,
                        'category' => $template->category,
                        'id' => $template->template_id,
                    ];
                }),
                'paging' => [
                    'cursors' => [
                        'before' => 'MAZDZD', // Puedes ajustarlo según tus necesidades
                        'after' => 'MjQZD'
                    ]
                ]
            ];


            // Retornar las plantillas formateadas con éxito
            return ApiResponse::response('success', 'Plantillas obtenidas con éxito', $formattedTemplates, 200);

        } catch (\Exception $e) {
            // Manejo de errores
            return ApiResponse::response('error', 'Error al obtener las plantillas: ' . $e->getMessage(), null, 500);
        }
    }


    public function deleteTemplate(Request $request, string $id)
    {
        // El frontend envía el template_id de Meta (no el id local de BD)
        $template = WaTemplate::where('template_id', $id)->firstOrFail();
        $token      = WhatsAppCredentials::accessToken();
        $accountId  = WhatsAppCredentials::businessAccountId();

        try {
            // Eliminar en Meta (por nombre; borra todas las variantes de idioma con ese nombre)
            $metaResponse = Http::withToken($token)
                ->delete("https://graph.facebook.com/v22.0/{$accountId}/message_templates", [
                    'name'   => $template->name,
                    'hsm_id' => $template->template_id,
                ]);

            if (!$metaResponse->successful()) {
                Log::warning('PlantillasController.delete: Meta devolvio error', $metaResponse->json());
                // Continuar aunque Meta falle (la plantilla puede ya no existir allá)
            }

            $template->forceDelete();

            return ApiResponse::response('success', 'Plantilla eliminada correctamente.');
        } catch (\Exception $e) {
            Log::error('PlantillasController.delete: ' . $e->getMessage());
            return ApiResponse::response('error', 'Error al eliminar la plantilla: ' . $e->getMessage(), null, 500);
        }
    }

    public function updateTemplate(Request $request, string $id)
    {
        // El frontend envía el template_id de Meta (no el id local de BD)
        $template = WaTemplate::where('template_id', $id)->firstOrFail();
        $token    = WhatsAppCredentials::accessToken();

        $validator = Validator::make($request->all(), [
            'components' => 'required|array',
        ]);

        if ($validator->fails()) {
            return ApiResponse::response('error', $validator->errors()->first(), $validator->errors(), 400);
        }

        try {
            $components = $request->input('components');
            $formattedComponents = [];

            foreach ($components as $index => $component) {
                if ($component['type'] === 'HEADER' && in_array($component['format'] ?? '', ['IMAGE', 'VIDEO', 'DOCUMENT'])) {
                    $inputName = "components.$index.file";
                    $file = $request->file($inputName);
                    if ($file) {
                        $filename  = uniqid() . '_' . $file->getClientOriginalName();
                        $tempPath  = $file->storeAs('temp_whatsapp_uploads', $filename, 'public');
                        $fullPath  = storage_path('app/public/temp_whatsapp_uploads/' . $filename);
                        $handle    = WhatsAppTrait::uploadViaUploadSession($fullPath);
                        if (!$handle) {
                            return ApiResponse::response('error', 'Error al subir archivo a Meta.', null, 500);
                        }
                        if (is_string($component['example'] ?? null)) {
                            $component['example'] = json_decode($component['example'], true);
                        }
                        $component['example']['header_handle'] = [$handle];
                        unlink($fullPath);
                    }
                }

                if (isset($component['example']) && is_string($component['example'])) {
                    $component['example'] = json_decode($component['example'], true);
                }

                unset($component['file']);
                $formattedComponents[] = $component;
            }

            // Meta actualiza usando el template_id como endpoint
            $metaResponse = Http::withToken($token)
                ->post("https://graph.facebook.com/v22.0/{$template->template_id}", [
                    'components' => $formattedComponents,
                ]);

            Log::debug('PlantillasController.update Meta response: ' . json_encode($metaResponse->json()));

            if (!$metaResponse->successful()) {
                return ApiResponse::response('error', 'Error al actualizar la plantilla en Meta.', $metaResponse->json(), 500);
            }

            // Guardar los componentes actualizados en local y marcar como PENDING (Meta la revisará)
            $template->update([
                'components' => json_encode($formattedComponents),
                'status'     => 'PENDING',
                'estatus'    => 0,
            ]);

            return ApiResponse::response('success', 'Plantilla actualizada. Quedará PENDING mientras Meta la revisa.');
        } catch (\Exception $e) {
            Log::error('PlantillasController.update: ' . $e->getMessage());
            return ApiResponse::response('error', 'Error interno al actualizar: ' . $e->getMessage(), null, 500);
        }
    }

    public function createTemplates(Request $request)
    {
        try {
            $token = WhatsAppCredentials::accessToken();
            $account_id = WhatsAppCredentials::businessAccountId();

            Log::debug(json_encode($request->all()));

            $validator = Validator::make($request->all(), [
                'category' => 'required|string|in:UTILITY,MARKETING,AUTHENTICATION',
                'components' => 'required|array',
                'language' => 'required|string',
                'name' => 'required|string|max:255',
            ]);

            if ($validator->fails()) {
                return ApiResponse::response('error', $validator->errors()->first(), $validator->errors(), 400);
            }

            $components = $request->input('components');
            $formattedComponents = [];

            foreach ($components as $index => $component) {
                // 📤 Subir archivo si HEADER contiene medios
                if ($component['type'] === 'HEADER' && in_array($component['format'], ['IMAGE', 'VIDEO', 'DOCUMENT'])) {
                    $inputName = "components.$index.file";
                    $file = $request->file($inputName);

                    if (!$file) {
                        return ApiResponse::response('error', "Falta el archivo para el componente HEADER en índice $index.", null, 400);
                    }

                    $filename = uniqid() . '_' . $file->getClientOriginalName();
                    $tempPath = $file->storeAs('temp_whatsapp_uploads', $filename, 'public');
                    $fullPath = storage_path('app/public/temp_whatsapp_uploads/' . $filename);

                    $uploadHandle = WhatsAppTrait::uploadViaUploadSession($fullPath);
                    if (!$uploadHandle) {
                        return ApiResponse::response('error', 'Error al subir archivo a Facebook', null, 500);
                    }
                    if (is_string($component['example'])) {
                        $component['example'] = json_decode($component['example'], true);
                    }
                    // Inyectar el media ID en el ejemplo del componente
                    $component['example']['header_handle'] = [$uploadHandle];

                    // Eliminar el archivo físico después de subirlo
                    unlink($fullPath);
                }

                // Decodificar 'example' si viene como string JSON
                if (isset($component['example']) && is_string($component['example'])) {
                    $component['example'] = json_decode($component['example'], true);
                }

                unset($component['file']); // Por limpieza
                $formattedComponents[] = $component;
            }

            $payload = [
                'name' => $request->name,
                'language' => $request->language,
                'category' => $request->category,
                'components' => $formattedComponents
            ];

            Log::debug('Payload enviado a Meta:');
            Log::debug(json_encode($payload));

            $templateResponse = Http::withToken($token)
                ->post("https://graph.facebook.com/v22.0/$account_id/message_templates", $payload);

            if (!$templateResponse->successful()) {
                Log::debug('Error que envía Meta:', $templateResponse->json());
                return ApiResponse::response('error', 'Error al crear la plantilla en Facebook', $templateResponse->json(), 500);
            }

            Log::debug(json_encode($templateResponse->json()));

            return ApiResponse::response('success', 'Plantilla creada correctamente', $templateResponse->json());

        } catch (\Exception $e) {
            Log::error('Error al crear plantilla: ' . $e->getMessage());
            return ApiResponse::response('error', 'Error interno al crear la plantilla: ' . $e->getMessage(), null, 500);
        }
    }


}

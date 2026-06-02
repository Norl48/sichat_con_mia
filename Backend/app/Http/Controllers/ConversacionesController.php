<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Contact;
use App\Models\Message;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Log;
use App\Models\RegistroConversacion;
use Illuminate\Support\Facades\Validator;
use Psy\CodeCleaner\FunctionContextPass;
use App\Http\Controllers\HelpersChatController;

class ConversacionesController extends Controller
{
    public function iniciarConversacion(Request $request)
    {
        // Validar los datos de entrada
        $validator = Validator::make($request->all(), [
            'id_user' => 'required|integer|exists:users,id',
            'id_contacto' => 'required|integer|exists:contacts,id',
        ]);

        if ($validator->fails()) {
            return ApiResponse::response('Error', $validator->errors()->first(), $validator->errors(), 400);
        }

        try {
            $existsConversacion = RegistroConversacion::where('id_user', $request->id_user)->where("id_contacto", $request->id_contacto)->whereNull('finish_at')->exists();

            if ($existsConversacion) {
                return ApiResponse::response('error', 'Ya exsite una conversacion con este contacto', [], 400);
            }
            // Llamar al método estático del modelo para iniciar la conversación
            $conversacion = RegistroConversacion::StartConversation(
                (int) $request->id_user,
                (int) $request->id_contacto
            );

            return ApiResponse::response('success', 'Conversación iniciada exitosamente', $conversacion, 201);
        } catch (\Exception $e) {
            Log::error('Error al iniciar la conversación: ' . $e->getMessage());
            return ApiResponse::response('error', $e->getMessage(), [], 500);
        }
    }
    public function obtenerMensajesDeConversacionActiva(Request $request)
    {
        // Validar los datos utilizando Validator facade
        $validator = Validator::make($request->all(), [
            'id_contacto' => 'required|integer|exists:contacts,id',
            'before_id' => 'nullable|integer', // paginacion: trae mensajes mas viejos que este id
        ]);

        // Si la validación falla, retornar una respuesta con código 400
        if ($validator->fails()) {
            return ApiResponse::response('error', 'Error en la validación', $validator->errors(), 400);
        }

        try {
            // Obtener el id_contacto desde el request validado
            $id_contacto = $request->input('id_contacto');
            $beforeId = $request->input('before_id');

            // Tamanio de pagina. La primera carga trae los mas recientes; al
            // hacer scroll hacia arriba el front pide los anteriores con before_id.
            $limit = 60;

            // Marcar como leidos solo en la carga inicial (sin before_id) y solo
            // los que estaban sin leer: evita un UPDATE masivo en cada paginacion.
            if (!$beforeId) {
                Message::where('contact_id', $id_contacto)
                    ->where('read', false)
                    ->update(['read' => true]);
            }

            // Pedimos limit + 1 para saber si quedan mensajes mas viejos sin
            // necesidad de un COUNT adicional.
            $rows = Message::with('contexto')
                ->where('contact_id', $id_contacto)
                ->when($beforeId, fn ($q) => $q->where('id', '<', (int) $beforeId))
                ->orderBy('id', 'desc') // Primero los mas recientes
                ->limit($limit + 1)
                ->get();

            $hasMore = $rows->count() > $limit;
            if ($hasMore) {
                $rows = $rows->slice(0, $limit);
            }

            $oldestId = $rows->min('id');

            $messages = $rows
                ->sortBy('created_at') // Orden ascendente por fecha para el render
                ->groupBy(function ($message) {
                    return Carbon::parse($message->created_at)->format('Y-m-d'); // Agrupamos por fecha
                })
                ->toArray();

            // Retornar los mensajes paginados en una respuesta JSON
            return ApiResponse::response('success', 'Mensajes obtenidos exitosamente', [
                'messages' => $messages,
                'oldest_id' => $oldestId,
                'has_more' => $hasMore,
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error al obtener los mensajes de la conversación activa: ' . $e->getMessage());
            return ApiResponse::response('error', 'Error al obtener los mensajes', [], 500);
        }
    }
    public function terminarConversacion(Request $request)
    {
        // Validar los datos de entrada
        $validator = Validator::make($request->all(), [
            'id_contacto' => 'required|integer|exists:contacts,id',
        ]);

        if ($validator->fails()) {
            return ApiResponse::response('error', $validator->errors()->first(), $validator->errors(), 400);
        }

        try {
            // Buscar el contacto por el ID proporcionado
            $contacto = Contact::find($request->id_contacto);

            // Verificar si hay una conversación activa para este contacto
            $conversacionActiva = RegistroConversacion::where('id_contacto', $contacto->id)
                ->whereNull('finish_at')
                ->first();

            if ($conversacionActiva) {
                // Terminar la conversación activa actualizando el campo 'finish_at'
                $conversacionActiva->finish_at = now();
                $diff = $conversacionActiva->created_at->diffInMinutes(now());

                $conversacionActiva->tiempo_conversacion = $diff;
                $conversacionActiva->save();
            }



            $contacto->user_id = null;
            $contacto->has_chat = 0;
            $contacto->save();

            $id_contact = $contacto->id;
            HelpersChatController::enviarEncuesta($id_contact);


            return ApiResponse::response('success', 'Conversación terminada exitosamente', [], 200);
        } catch (\Exception $e) {
            Log::error('Error al terminar la conversación: ' . $e->getMessage());
            return ApiResponse::response('error', 'Error al terminar la conversación', [], 500);
        }
    }

    public function desasignarTodasConversaciones()
    {
        try {
            // Obtener todos los contactos que tienen un chat activo (has_chat = 1)
            $contactosConChat = Contact::where('has_chat', 1)->get();

            foreach ($contactosConChat as $contacto) {
                // Finalizar cualquier conversación activa para este contacto
                $conversacionActiva = RegistroConversacion::where('id_contacto', $contacto->id)
                    ->whereNull('finish_at') // Asegura que la conversación esté activa
                    ->first();

                if ($conversacionActiva) {
                    // Terminar la conversación activa actualizando el campo 'finish_at'
                    $conversacionActiva->finish_at = now();
                    $conversacionActiva->save();
                }

                // Desasignar el consultor del contacto y desactivar el chat
                $contacto->user_id = null;
                $contacto->has_chat = 0;
                $contacto->save();

                $HelpersChatController = new HelpersChatController();
                $id_contact = $contacto->id;
                $HelpersChatController->enviarEncuesta($id_contact);


            }

            return ApiResponse::response('success', 'Todas las conversaciones fueron desasignadas exitosamente', [], 200);
        } catch (\Exception $e) {
            Log::error('Error al desasignar todas las conversaciones: ' . $e->getMessage());
            return ApiResponse::response('error', 'Error al desasignar las conversaciones', [], 500);
        }
    }


}


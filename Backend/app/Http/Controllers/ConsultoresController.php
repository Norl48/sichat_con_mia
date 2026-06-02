<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\User;
use App\Models\Contact;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\HelpersChatController;

class ConsultoresController extends Controller
{
    public function obtenerContactosAsignados(Request $request)
    {
        // Validar que el 'id' esté presente y sea un número entero
        $validatedData = $request->validate([
            'id' => 'required|integer|exists:users,id',
            'channel' => 'nullable|in:all,whatsapp,webchat',
            'bot_phone_id' => 'nullable',
        ]);

        // Obtener el id del usuario desde el request
        $id = $validatedData['id'];

        // Obtener el usuario por ID
        $usuario = User::find($id);

        // Si el usuario no existe, devolver un mensaje de error
        if (!$usuario) {
            return ApiResponse::response('error', 'Usuario no encontrado', [], code: 404);
        }

        // Validar que el usuario no sea un administrador
        if ($usuario->rol == 'ADMIN') {
            return ApiResponse::response('error', 'Este usuario no es consultor', [], code: 404);
        }

        // Obtener los contactos asignados a ese usuario al igual que verifica si existe una conversacion activa
        $contactos = $usuario->contactos()
            ->leftJoin('registro_conversaciones', function ($join) {
                $join->on('contacts.id', '=', 'registro_conversaciones.id_contacto')
                    ->whereNull('registro_conversaciones.finish_at');
            })
            ->leftJoin('webchat_visitors', 'webchat_visitors.contact_id', '=', 'contacts.id')
            ->select(
                'contacts.*',
                'webchat_visitors.id as webchat_visitor_id',
                \DB::raw('CASE WHEN registro_conversaciones.id IS NOT NULL THEN true ELSE false END as conversacion_activa'),
                \DB::raw('registro_conversaciones.create_at as inicio_conversacion')
            );

        $channel = $validatedData['channel'] ?? 'all';
        if ($channel === 'webchat') {
            $contactos->whereNotNull('webchat_visitors.id');
        } elseif ($channel === 'whatsapp') {
            $contactos->whereNull('webchat_visitors.id');
        }

        // Multi-numero (Prompt 10): mismo filtro que ContactController::indexChat.
        $botPhoneId = $validatedData['bot_phone_id'] ?? 'all';
        if ($botPhoneId !== 'all' && $botPhoneId !== null && $botPhoneId !== '') {
            $contactos->whereExists(function ($q) use ($botPhoneId) {
                $q->select(\DB::raw(1))
                    ->from('messages')
                    ->whereColumn('messages.contact_id', 'contacts.id')
                    ->where('messages.bot_phone_id', $botPhoneId);
            });
        }

        $contactos = $contactos->get();


        // Devolver los contactos en formato JSON con ApiResponse
        return ApiResponse::response('success', 'Contactos obtenidos exitosamente', $contactos, 200);
    }

    public function actualizarUltimaConexion(Request $request)
    {
        // Validar que el ID esté presente y sea válido
        $validatedData = $request->validate([
            'id' => 'required|integer|exists:users,id',
        ]);

        $id = $validatedData['id'];

        // Buscar al usuario
        $usuario = User::find($id);

        if (!$usuario) {
            return ApiResponse::response('error', 'Usuario no encontrado', [], 404);
        }

        // Actualizar el campo 'ultima_conexion' con la hora actual
        $usuario->ultima_conexion = now();
        $usuario->save();

        return ApiResponse::response();
    }

    public function actualizarDatos(Request $request)
    {
        try {

            $validatedData = $request->validate([
                'id' => 'required|integer|exists:users,id',
                'name' => 'required|string',
                'password' => 'required|string',
            ]);


            $id = $validatedData['id'];


            $usuario = User::find($id);

            if (!$usuario) {
                return ApiResponse::response('error', 'Usuario no encontrado', [], code: 404);
            }

            if ($usuario->rol == 'ADMIN') {
                return ApiResponse::response('error', 'Este usuario no es consultor', [], code: 404);
            }






            return ApiResponse::response('success', 'Informacion actualizada exitosamente', [], 200);
        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Error: ' . $e->getMessage(), code: 500);

        }

    }
    public function reasignar(Request $request)
    {
        try {
            $json = json_decode($request->getContent());
            Log::info('info', [$json]);

            if (empty($json)) {
                return ApiResponse::response('Invalid JSON', code: 400);
            }

            // Validación de los campos necesarios
            $validator = Validator::make((array) $json, [
                'id_contact' => 'required|integer',
                'id_user' => 'required|integer',
                'mensaje' => 'required|string',
            ]);

            if ($validator->fails()) {
                return ApiResponse::response('Error en los datos proporcionados', $validator->errors(), code: 400);
            }

            $contact = Contact::find($json->id_contact);

            if (!$contact) {
                return ApiResponse::response('Contact not found', code: 404);
            }

            $contact->user_id = $json->id_user;
            $contact->save();

            HelpersChatController::enviarMensajeMotivoReasignacion($json->id_contact, $json->mensaje, $json->id_user);

            return ApiResponse::response('Success', 'OK', $json);
        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }
    }

}



<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;

class MessageController extends Controller
{
    public function sendMessage(Request $request)
    {
        // Validar los datos recibidos
        $validatedData = $request->validate([
            'message' => 'required|string',
        ]);

        // Obtener el mensaje del request
        $message = $validatedData['message'];
       /* $message = [
            'user' => 'John Doe',
            'content' => 'Hello, world!',
            'timestamp' => now()->toDateTimeString(),
        ];*/
        

        // Emitir el evento de transmisión
        broadcast(new MessageSent($message))->toOthers();

        // Retornar una respuesta
        return ApiResponse::response(message:'Enviado correctamente', code: 201);
    }
}

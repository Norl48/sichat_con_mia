<?php

namespace App\Http\Controllers;

use App\Models\User;
use Exception;
use App\Models\Contact;
use App\Models\Message;
use App\Events\MessageSent;
use App\Events\WebChatMessageSent;
use App\Models\WebChatVisitor;
use Illuminate\Http\Request;
use App\Traits\WhatsAppTrait;
use App\Http\Helpers\ApiResponse;
use App\Models\RespuestaEncuesta;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;

class WhatsappController extends Controller
{
    use WhatsAppTrait;

    public function sendMessage(Request $request)
    {
        $user = auth()->user();
        $userRole = $user->rol;



        try {
            $phone = $request->input('phone');
            $message = $request->input('message');

            $user = User::find($user->id);
            $user->ultimo_mensaje = $message;
            $user->save();

            // Formatear el número de teléfono recibido para buscarlo en la base de datos
            $formattedPhone = $this->formatPhoneNumber($phone);


            // Buscar el contacto por teléfono
            $contact = Contact::where('phone', $phone)->first();

            if (!$contact) {
                return ApiResponse::response(status: 'error', message: 'Contact not found for the provided phone number', code: 404);
            }

            if ($userRole == 'ADMIN') {
                $contact->is_chat_with_admin = true;
                $contact->last_admin_interaction = Date::now();
                $contact->save();
            }

            // Detectar si es contacto de WebChat (phone empieza con "wc_").
            // En ese caso no enviamos por WhatsApp; guardamos el mensaje y lo
            // empujamos al widget via Pusher con WebChatMessageSent.
            $isWebChat = str_starts_with((string) $phone, 'wc_');

            if ($isWebChat) {
                $savedMessage = Message::create([
                    'fb_message_id' => null,
                    'contact_id' => $contact->id,
                    'value' => $message,
                    'is_message_by_contact' => 0,
                    'sent_by_user_id' => $user->id,
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'header_text' => '', 'footer_text' => '', 'header_image' => '',
                    'header_video' => '', 'header_location' => '', 'header_document' => '',
                    'buttons' => '[]', 'error' => '', 'is_campign_messages' => 0,
                    'message_type' => 1, 'components' => '',
                ]);

                // Empujar al widget del visitante si hay visitor ligado
                $visitor = WebChatVisitor::where('contact_id', $contact->id)->first();
                if ($visitor) {
                    event(new WebChatMessageSent($visitor, [
                        'id'       => $savedMessage->id,
                        'from'     => 'agent',
                        'type'     => 'text',
                        'text'     => $message,
                        'sent_at'  => now()->toIso8601String(),
                    ]));
                }

                event(new MessageSent($savedMessage));

                $user->ultimo_mensaje_id = $savedMessage->id;
                $user->ultimo_mensaje_contact_id = $contact->id;
                $user->save();

                return ApiResponse::response('Success', 'Message sent via WebChat', $savedMessage);
            }

            // Contacto WhatsApp normal: enviar por API de Meta
            $response = $this->sendWhatsAppMessage($phone, $message);
            $savedMessage = Message::create([
                'fb_message_id' => $response,
                'contact_id' => $contact->id,
                'value' => $message,
                'is_message_by_contact' => 0,
                'sent_by_user_id' => $user->id,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                "header_text" => '', "footer_text" => '', "header_image" => '',
                "header_video" => '', "header_location" => '', "header_document" => '',
                "buttons" => '[]', "error" => '', "is_campign_messages" => 0,
                "message_type" => 1, "components" => ''
            ]);

            $user->ultimo_mensaje_id = $savedMessage->id;
            $user->ultimo_mensaje_contact_id = $contact->id;
            $user->save();

            event(new MessageSent($savedMessage));

            return ApiResponse::response('Success', 'Message sent and saved successfully', $savedMessage);
        } catch (Exception $e) {
            Log::error("Error in sendMessage: " . $e->getMessage());
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }
    }
    public function sendAudio(Request $request)
    {
        $user = auth()->user();
        Log::info("Usuario que envía el mensaje: {$user->rol}");
        $userRole = $user->rol;

        try {
            $phone = $request->input('phone');
            $audio = $request->file('file'); // El archivo de audio que se sube

            $user = User::find($user->id);
            $user->ultimo_mensaje = '🎵 Audio enviado';
            $user->save();

            // Verificar si se ha enviado un archivo de audio
            if (!$audio) {
                return ApiResponse::response('error', 'No audio file provided', [], 400);
            }

            // Convertir el archivo a base64
            $audioContent = file_get_contents($audio->getPathname());
            $base64Audio = base64_encode($audioContent);

            // Enviar el archivo en base64 al API de conversión para convertir los audios a .ogg
            $dataToSend = [
                'file' => $base64Audio,
                'format' => "ogg"
            ];

            $response = Http::withHeaders([])->post(env("URL_TOOL_TO_CONVERT") . "/api/convert-audio", $dataToSend);

            // Verificar si la respuesta es exitosa
            if ($response->failed()) {
                Log::error("Error al convertir el archivo: " . $response->body());
                return ApiResponse::response("ERROR", "Error al convertir el archivo a OGG.", [], 500);
            }

            // Recibir la respuesta con el archivo convertido en base64
            $responseData = $response->json();

            // Verificar que la respuesta sea exitosa
            if (!$responseData['success']) {
                Log::error("Error en la conversión del archivo: " . $responseData['converted_file']);
                return ApiResponse::response("ERROR", "Error en la conversión del archivo a OGG.", [], 500);
            }

            // Obtener el archivo convertido en base64
            $convertedAudioBase64 = $responseData['converted_file']; // El archivo convertido en base64

            // Decodificar el archivo base64 y guardarlo como .ogg
            $decodedAudio = base64_decode($convertedAudioBase64);
            $outputFileName = uniqid() . '.ogg';
            $outputFilePath = public_path('audiosWhatsapp/' . $outputFileName);
            file_put_contents($outputFilePath, $decodedAudio);

            // Verificar si se guardó correctamente
            if (!file_exists($outputFilePath)) {
                Log::error("El archivo convertido no se ha guardado correctamente: {$outputFilePath}");
                return ApiResponse::response("ERROR", "Error al guardar el archivo OGG.", [], 500);
            }

            // Eliminar el archivo temporal original
            unlink($audio->getPathname());

            // Continuar con el proceso para enviar a WhatsApp
            $formattedPhone = $this->formatPhoneNumber($phone);

            // Buscar el contacto por teléfono
            $contact = Contact::where('phone', $phone)->first();
            if (!$contact) {
                return ApiResponse::response(status: 'error', message: 'Contact not found for the provided phone number', code: 404);
            }
            if ($userRole == 'ADMIN') {
                $contact->is_chat_with_admin = true;
                $contact->last_admin_interaction = now();
                $contact->save();
            }

            // Enviar el mensaje de audio usando el archivo OGG
            $response = $this->sendWhatsAppAudioMessage($phone, $outputFileName);

            // Guardar el mensaje en la base de datos
            $savedMessage = Message::create([
                'fb_message_id' => $response,
                'contact_id' => $contact->id,
                'value' => '',
                'buttons' => "[]",
                'components' => "[]",
                'is_message_by_contact' => 0,
                'sent_by_user_id' => $user->id,
                'status' => 1,
                'header_audio' => $outputFileName,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $user->ultimo_mensaje_id = $savedMessage->id;
            $user->ultimo_mensaje_contact_id = $contact->id;
            $user->save();

            event(new MessageSent($savedMessage));

            return ApiResponse::response('Success', 'Audio sent and saved successfully', $savedMessage);
        } catch (Exception $e) {
            Log::error("Error in sendAudio: " . $e->getMessage());
            return ApiResponse::response(status: 'error', message: 'Error: ' . $e->getMessage(), code: 500);
        }
    }



    public function sendCompressedFile(Request $request)
    {
        $user = auth()->user();
        $userRole = $user->rol;

        try {
            $phone = $request->input('phone');
            $file = $request->file('file'); // El archivo comprimido que se sube

            $user = User::find($user->id);
            $user->ultimo_mensaje = '🗜️ Archivo comprimido enviado';
            $user->save();

            if (!$file) {
                return ApiResponse::response('error', 'No compressed file provided', [], 400);
            }

            // Validar extensiones permitidas
            $allowedExtensions = ['zip', 'rar', '7z', 'gz', 'tar', 'bz2'];
            $fileExtension = $file->getClientOriginalExtension();

            if (!in_array($fileExtension, $allowedExtensions)) {
                return ApiResponse::response('error', 'Unsupported compressed file type', [], 400);
            }

            // Obtener el nombre original del archivo
            $originalFileName = $file->getClientOriginalName();
            $tempFileName = uniqid() . '_' . str_replace(' ', '_', $originalFileName);
            $tempFilePath = public_path('compressedWhatsapp/' . $tempFileName);
            $file->move(public_path('compressedWhatsapp'), $tempFileName);

            if (!file_exists($tempFilePath)) {
                Log::error("El archivo no se guardó correctamente: {$tempFilePath}");
                return ApiResponse::response("ERROR", "Error al guardar el archivo comprimido.", [], 500);
            }

            // Construir la URL pública del archivo
            $publicFileUrl = env("APP_URL") . "/compressedWhatsapp/" . $tempFileName;


            // Enviar el enlace como mensaje de texto
            $messageText = "Haz clic en el siguiente enlace para descargar el archivo: " . $publicFileUrl;
            $content = $this->sendWhatsAppTextMessage($phone, $messageText);
            $contact = Contact::where('phone', $phone)->get()->first();
            $savedMessage = Message::create([
                'fb_message_id' => $content['messages'][0]['id'],
                'contact_id' => $contact->id,
                'value' => $messageText,
                'is_message_by_contact' => 0,
                'sent_by_user_id' => $user->id,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                "header_text" => '',
                "footer_text" => '',
                "header_image" => '',
                "header_video" => '',
                "header_location" => '',
                "header_document" => '',
                "buttons" => '[]',
                "error" => '',
                "is_campign_messages" => 0,
                "message_type" => 1,
                "components" => ''
            ]);

            $user->ultimo_mensaje_id = $savedMessage->id;
            $user->ultimo_mensaje_contact_id = $contact->id;
            $user->save();

            event(new MessageSent($savedMessage));


            return ApiResponse::response('Success', 'Compressed file link sent successfully', [
                'file_url' => $publicFileUrl,
                'file_name' => $originalFileName,
            ]);
        } catch (Exception $e) {
            Log::error("Error in sendCompressedFile: " . $e->getMessage());
            return ApiResponse::response('error', 'Error: ' . $e->getMessage(), [], 500);
        }
    }
    public function sendVideo(Request $request)
    {
        $user = auth()->user();
        Log::info("Usuario que envía el video: {$user->rol}");
        $userRole = $user->rol;

        try {
            $phone = $request->input('phone');
            $video = $request->file('file'); // Archivo de video que se sube
            $caption = $request->input('caption', ''); // Subtítulo opcional para el video

            $user = User::find($user->id);
            $user->ultimo_mensaje = '🎥 Video enviado';
            $user->save();

            // Verificar que el archivo esté presente
            if (!$video) {
                return ApiResponse::response('error', 'No video file provided', [], 400);
            }
            // Validar extensiones permitidas
            $allowedExtensions = ['mp4', '3gp'];
            $fileExtension = strtolower($video->getClientOriginalExtension());
            if (!in_array($fileExtension, $allowedExtensions)) {
                return ApiResponse::response('error', 'Unsupported video file type. Allowed types: .mp4, .3gp', [], 400);
            }

            // Validar MIME types permitidos
            $allowedMimeTypes = ['video/mp4', 'video/3gp'];
            $fileMimeType = $video->getMimeType();
            if (!in_array($fileMimeType, $allowedMimeTypes)) {
                return ApiResponse::response('error', 'Invalid MIME type for video. Allowed types: video/mp4, video/3gp', [], 400);
            }

            // Verificar que el tamaño del archivo no exceda 16 MB
            $maxFileSize = 16777216; // 16 MB en bytes
            if ($video->getSize() > $maxFileSize) {
                return ApiResponse::response('error', 'The video file exceeds the maximum size of 16 MB', [], 400);
            }

            // Convertir el archivo a Base64
            $videoBase64 = base64_encode(file_get_contents($video->getPathname()));

            // Enviar el video a la API de conversión
            $convertedVideoBase64 = $this->convertVideoToH264AAC($videoBase64);
            if (!$convertedVideoBase64) {
                return ApiResponse::response('error', 'Failed to convert video to H.264 and AAC.', [], 500);
            }

            // Decodificar el archivo convertido y guardarlo
            $videoFileName = uniqid() . '.mp4';
            $videoFilePath = public_path('videosWhatsapp/' . $videoFileName);
            file_put_contents($videoFilePath, base64_decode($convertedVideoBase64));

            // Verificar que el archivo se haya guardado correctamente
            if (!file_exists($videoFilePath)) {
                Log::error("El archivo de video convertido no se guardó correctamente: {$videoFilePath}");
                return ApiResponse::response("ERROR", "Error al guardar el archivo de video convertido.", [], 500);
            }


            // Verificar el tamaño del archivo convertido
            $convertedFileSize = filesize($videoFilePath);
            \Log::debug($convertedFileSize);
            if ($convertedFileSize > $maxFileSize) {
                // Eliminar el archivo si excede el límite
                unlink($videoFilePath);
                Log::error("El archivo convertido excede el tamaño permitido: {$convertedFileSize} bytes");
                return ApiResponse::response('error', 'The converted video file exceeds the maximum size of 16 MB.', [], 400);
            }


            // Construir la URL pública del archivo
            $videoUrl = env('APP_URL') . '/videosWhatsapp/' . $videoFileName;

            // Formatear el número de teléfono
            $formattedPhone = $this->formatPhoneNumber($phone);

            // Buscar el contacto por teléfono
            $contact = Contact::where('phone', $phone)->first();
            if (!$contact) {
                return ApiResponse::response('error', 'Contact not found for the provided phone number', [], 404);
            }

            if ($userRole == 'ADMIN') {
                $contact->is_chat_with_admin = true;
                $contact->last_admin_interaction = now();
                $contact->save();
            }

            // Enviar el mensaje de video usando el enlace generado
            $response = $this->sendWhatsAppVideoMessage($formattedPhone, $videoUrl, $caption);

            // Guardar el mensaje en la base de datos
            $savedMessage = Message::create([
                'fb_message_id' => $response['messages'][0]['id'],
                'contact_id' => $contact->id,
                'value' => '', // No hay mensaje de texto en este caso
                'buttons' => "[]",
                'components' => "[]",
                'is_message_by_contact' => 0,
                'sent_by_user_id' => $user->id,
                'status' => 1,
                'header_video' => $videoFileName, // Guardar el nombre del archivo de video
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $user->ultimo_mensaje_id = $savedMessage->id;
            $user->ultimo_mensaje_contact_id = $contact->id;
            $user->save();

            event(new MessageSent($savedMessage));

            return ApiResponse::response('Success', 'Video sent and saved successfully', $savedMessage);
        } catch (Exception $e) {
            Log::error("Error in sendVideo: " . $e->getMessage());
            return ApiResponse::response('error', 'Error: ' . $e->getMessage(), [], 500);
        }
    }

    private function convertVideoToH264AAC($videoBase64)
    {
        try {
            // Endpoint de la API de conversión
            $url = env("URL_TOOL_TO_CONVERT") . "/api/convert-video";
            // Construir el payload
            $payload = [
                'file' => $videoBase64,
            ];

            // Enviar la solicitud POST a la API
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])->timeout(120)->post($url, $payload);

            // Verificar que la solicitud fue exitosa
            if ($response->failed()) {
                Log::error("Error al convertir el video: " . $response->body());
                return null;
            }

            // Decodificar la respuesta JSON
            $responseData = $response->json();

            // Verificar que el campo `file` esté presente en la respuesta
            if (!$responseData['success']) {
                Log::error("Respuesta inválida de la API de conversión: " . json_encode($responseData));
                return null;
            }

            // Retornar el archivo convertido en Base64
            return $responseData['converted_file'];
        } catch (Exception $e) {
            Log::error("Error en convertVideoToH264AAC: " . $e->getMessage());
            return null;
        }
    }



    private function sendWhatsAppVideoMessage($phone, $videoLink, $caption)
    {
        Log::debug('video link', [$videoLink]);

        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
        $accessToken = $this->getToken();

        $dataToSend = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'video',
            'video' => [
                'link' => $videoLink,
                'caption' => $caption,
            ],
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ])->post($url, $dataToSend);

            $statusCode = $response->status();
            $content = $response->json();

            Log::info("Respuesta de WhatsApp: " . json_encode($content, JSON_PRETTY_PRINT));

            if (isset($content['error'])) {
                Log::error("Error al enviar el video: " . $content['error']['message']);
                return $content;
            }

            return $content;
        } catch (Exception $e) {
            Log::error("Error en sendWhatsAppVideoMessage: " . $e->getMessage());
            return [
                'error' => [
                    'message' => $e->getMessage(),
                ],
            ];
        }
    }



    public function sendWhatsAppTextMessage($phone, $message)
    {
        Log::info('Enviando mensaje de texto a través de WhatsApp');

        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
        $accessToken = $this->getToken();

        $dataToSend = [
            'messaging_product' => 'whatsapp',
            "recipient_type" => "individual",
            'to' => $phone,
            'type' => 'text',
            'text' => [
                'body' => $message,
            ],
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ])->post($url, $dataToSend);

            $statusCode = $response->status();
            $content = $response->json();

            Log::info("Respuesta de WhatsApp: " . json_encode($content, JSON_PRETTY_PRINT));

            if (isset($content['error'])) {
                Log::error("Error al enviar el mensaje de texto: " . $content['error']['message']);
                return $content;
            }

            return $content;
        } catch (Exception $e) {
            Log::error("Error en sendWhatsAppTextMessage: " . $e->getMessage());
            return [
                'error' => [
                    'message' => $e->getMessage(),
                ],
            ];
        }
    }




    public function sendImage(Request $request)
    {
        $user = auth()->user();
        Log::info("Usuario que envía el mensaje: {$user->rol}");
        $userRole = $user->rol;
        try {
            $phone = $request->input('phone');
            $image = $request->file('file'); // El archivo de imagen que se sube

            $user = User::find($user->id);
            $user->ultimo_mensaje = '📷 Imagen enviada';
            $user->save();


            // Verificar si se ha enviado un archivo de imagen
            if (!$image) {
                return ApiResponse::response('error', 'No image file provided', [], 400);
            }

            // Guardar el archivo temporalmente en el servidor
            $tempFileName = uniqid() . '.' . $image->getClientOriginalExtension();
            $tempFilePath = public_path('imagesWhatsapp/' . $tempFileName);
            $image->move(public_path('imagesWhatsapp'), $tempFileName);

            // Verificar que el archivo se ha movido correctamente
            if (!file_exists($tempFilePath)) {
                Log::error("El archivo no se ha guardado correctamente: {$tempFilePath}");
                return ApiResponse::response("ERROR", "Error al guardar el archivo.", [], 500);
            }

            // Subir el archivo a los servidores de WhatsApp y obtener el `media_id`
            // $mediaId = $this->uploadMediaToWhatsApp($tempFilePath);

            // Verificar si la carga del archivo fue exitosa
            // if (!$mediaId) {
            //     Log::error("Error al subir la imagen a WhatsApp");
            //     return ApiResponse::response("ERROR", "Error al subir la imagen a WhatsApp.", [], 500);
            // }


            // Buscar el contacto por teléfono
            $contact = Contact::where('phone', $phone)->first();

            if (!$contact) {
                return ApiResponse::response('error', 'Contact not found for the provided phone number', [], 404);
            }
            if ($userRole == 'ADMIN') {
                $contact->is_chat_with_admin = true;
                $contact->last_admin_interaction = Date::now();
                $contact->save();
            }
            // Formatear el número de teléfono para encontrar el contacto en la base de datos
            $formattedPhone = $this->formatPhoneNumber($phone);


            // Enviar el mensaje de imagen usando el media_id
            $urlMedia = env('APP_URL') . '/imagesWhatsapp/' . $tempFileName;
            $response = $this->sendWhatsAppImageMessage($formattedPhone, $urlMedia);

            // Guardar el mensaje en la base de datos
            $savedMessage = Message::create([
                'fb_message_id' => $response['messages'][0]['id'],
                'contact_id' => $contact->id,
                'value' => '', // No hay mensaje de texto en este caso
                'buttons' => "[]",
                'components' => "[]",
                'is_message_by_contact' => 0,
                'sent_by_user_id' => $user->id,
                'status' => 1,
                'header_image' => $tempFileName,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $user->ultimo_mensaje_id = $savedMessage->id;
            $user->ultimo_mensaje_contact_id = $contact->id;
            $user->save();

            event(new MessageSent($savedMessage));

            return ApiResponse::response('Success', 'Image sent and saved successfully', $savedMessage);
        } catch (Exception $e) {
            Log::error("Error in sendImage: " . $e->getMessage());
            return ApiResponse::response('error', 'Error: ' . $e->getMessage(), [], 500);
        }
    }
    public function sendArticulos(Request $request)
    {
        $user = auth()->user();
        $userRole = $user->rol;
        try {
            $phone = $request->phone;
            $articulos = $request->articulos;

            $user = User::find($user->id);
            $user->ultimo_mensaje = '🛒 Artículo enviado';
            $user->save();

            $contact = Contact::where('phone', $phone)->first();

            if (!$contact) {
                return ApiResponse::response('error', 'Contact not found for the provided phone number', [], 404);
            }
            if ($userRole == 'ADMIN') {
                $contact->is_chat_with_admin = true;
                $contact->last_admin_interaction = Date::now();
                $contact->save();
            }
            $isWebChat      = str_starts_with((string) $phone, 'wc_');
            $formattedPhone = $isWebChat ? $phone : $this->formatPhoneNumber($phone);
            $visitor        = $isWebChat ? \App\Models\WebChatVisitor::where('contact_id', $contact->id)->first() : null;

            $savedMessage = null;
            foreach ($articulos as $articulo) {
                $tempFileName = $articulo['CLAVE_ARTICULO'] . '.png';
                $urlMedia     = env('APP_URL') . '/imagenesArticulos/' . $tempFileName;
                $tieneImagen  = self::imagenExiste($urlMedia);
                $text = 'Nombre: ' . $articulo['NOMBRE'] . "\n\nPrecio: $" . round((float) $articulo['PRECIO_IMPUESTO'], 2) . "\nInventario: " . round((float) $articulo['EXISTENCIAS'], 2);

                if ($isWebChat) {
                    $savedMessage = \App\Models\Message::create([
                        'fb_message_id' => null, 'contact_id' => $contact->id,
                        'value' => $text, 'buttons' => '[]', 'components' => '[]',
                        'is_message_by_contact' => 0, 'sent_by_user_id' => $user->id,
                        'status' => 1, 'header_image' => $tieneImagen ? $urlMedia : '',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if ($visitor) {
                        $wcPayload = $tieneImagen
                            ? ['id' => $savedMessage->id, 'from' => 'agent', 'type' => 'image', 'media_url' => $urlMedia, 'text' => $text, 'sent_at' => now()->toIso8601String()]
                            : ['id' => $savedMessage->id, 'from' => 'agent', 'type' => 'text', 'text' => $text, 'sent_at' => now()->toIso8601String()];
                        event(new \App\Events\WebChatMessageSent($visitor, $wcPayload));
                    }
                } elseif ($tieneImagen) {
                    $response = $this->sendWhatsAppImageMessage($formattedPhone, $urlMedia, $text);
                    $savedMessage = \App\Models\Message::create([
                        'fb_message_id' => $response['messages'][0]['id'], 'contact_id' => $contact->id,
                        'value' => $text, 'buttons' => '[]', 'components' => '[]',
                        'is_message_by_contact' => 0, 'sent_by_user_id' => $user->id,
                        'status' => 1, 'header_image' => $urlMedia,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    $response = $this->sendWhatsAppMessage($phone, $text);
                    $savedMessage = \App\Models\Message::create([
                        'fb_message_id' => $response, 'contact_id' => $contact->id,
                        'value' => $text, 'buttons' => '[]', 'components' => '[]',
                        'is_message_by_contact' => 0, 'sent_by_user_id' => $user->id,
                        'status' => 1, 'header_image' => '',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $user->ultimo_mensaje_id = $savedMessage->id;
                $user->ultimo_mensaje_contact_id = $contact->id;
                $user->save();
            }
            if ($savedMessage) { event(new \App\Events\MessageSent($savedMessage)); }
            return ApiResponse::response('Success', 'Articulo(s) enviado(s) correctamente', $savedMessage);
        } catch (Exception $e) {
            Log::error("Error in sendImage: " . $e->getMessage());
            return ApiResponse::response('error', 'Error: ' . $e->getMessage(), [], 500);
        }
    }
    function imagenExiste($url)
    {
        $headers = @get_headers($url);
        return $headers && strpos($headers[0], '200') !== false;
    }
    public function sendLocation(Request $request)
    {
        $user = auth()->user();
        $userRole = $user->rol;
        try {
            $phone = $request->input('phone');
            $latitude = $request->input('latitude');
            $longitude = $request->input('longitude');
            $name = $request->input('name', 'Sin nombre'); // Valor por defecto si no se proporciona
            $address = $request->input('address', 'Sin dirección'); // Valor por defecto si no se proporciona

            $user = User::find($user->id);
            $user->ultimo_mensaje = '📍 Ubicación enviada';
            $user->save();

            // Formatear el número de teléfono (dependiendo de tu implementación)
            $formattedPhone = $this->formatPhoneNumber($phone);

            // Verificar si el contacto existe
            $contact = Contact::where('phone', $phone)->first();

            if (!$contact) {
                return ApiResponse::response(status: 'error', message: 'Contact not found for the provided phone number', code: 404);
            }

            if ($userRole == 'ADMIN') {
                $contact->is_chat_with_admin = true;
                $contact->last_admin_interaction = Date::now();
                $contact->save();
            }

            // Enviar la ubicación (aquí puedes integrar tu lógica para enviar la ubicación por WhatsApp)
            $response = $this->sendWhatsAppLocationMessage($formattedPhone, $latitude, $longitude, $name, $address);

            // Crear un array con los datos de la ubicación para guardarlos como JSON
            $locationData = [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'name' => $name,
                'address' => $address,
            ];

            // Convertir el array en una cadena JSON
            $headerLocationJson = json_encode($locationData);

            // Guardar el mensaje en la base de datos con el header_location en formato JSON
            $savedMessage = Message::create([
                'fb_message_id' => $response['messages'][0]['id'],
                'contact_id' => $contact->id,
                'value' => '', // No hay mensaje de texto en este caso
                'is_message_by_contact' => 0,
                'sent_by_user_id' => $user->id,
                'status' => 1,
                'header_location' => $headerLocationJson, // Guardar la ubicación como JSON
                'buttons' => [], // Si no hay botones, puedes mantener este campo vacío
                'created_at' => now(),
                'updated_at' => now(),
                'components' => '' // Asigna un tipo según el contenido, si es necesario
            ]);

            $user->ultimo_mensaje_id = $savedMessage->id;
            $user->ultimo_mensaje_contact_id = $contact->id;
            $user->save();

            event(new MessageSent($savedMessage));

            return ApiResponse::response('Success', 'Location sent and saved successfully', $savedMessage);
        } catch (Exception $e) {
            Log::error("Error in sendLocation: " . $e->getMessage());
            return ApiResponse::response(status: 'error', message: 'Error: ' . $e->getMessage(), code: 500);
        }
    }

    public function sendDocument(Request $request)
    {
        $user = auth()->user();
        Log::info("Usuario que envía el mensaje: {$user->rol}");
        $userRole = $user->rol;
        try {
            $phone = $request->input('phone');
            $document = $request->file('file'); // El archivo de documento que se sube

            $user = User::find($user->id);
            $user->ultimo_mensaje = '📄 Documento enviado';
            $user->save();


            // Verificar si se ha enviado un archivo de documento
            if (!$document) {
                return ApiResponse::response('error', 'No document file provided', [], 400);
            }

            // Guardar el archivo temporalmente en el servidor
            $tempFileName = uniqid() . '.' . $document->getClientOriginalExtension();
            $tempFilePath = public_path('documentsWhatsapp/' . $tempFileName);
            $document->move(public_path('documentsWhatsapp'), $tempFileName);

            // Verificar que el archivo se ha movido correctamente
            if (!file_exists($tempFilePath)) {
                Log::error("El archivo no se ha guardado correctamente: {$tempFilePath}");
                return ApiResponse::response("ERROR", "Error al guardar el archivo.", [], 500);
            }

            // Subir el archivo a los servidores de WhatsApp y obtener el `media_id`
            // $mediaId = $this->uploadMediaToWhatsApp($tempFilePath);

            // // Verificar si la carga del archivo fue exitosa
            // if (!$mediaId) {
            //     Log::error("Error al subir el documento a WhatsApp");
            //     return ApiResponse::response("ERROR", "Error al subir el documento a WhatsApp.", [], 500);
            // }

            // Buscar el contacto por teléfono
            $contact = Contact::where('phone', $phone)->first();

            if (!$contact) {
                return ApiResponse::response('error', 'Contact not found for the provided phone number', [], 404);
            }

            if ($userRole == 'ADMIN') {
                $contact->is_chat_with_admin = true;
                $contact->last_admin_interaction = Date::now();
                $contact->save();
            }

            $formatPhone = $this->formatPhoneNumber($phone);
            // Enviar el mensaje de documento usando el media_id
            $urlDocument = env('APP_URL') . '/documentsWhatsapp/' . $tempFileName;
            $response = $this->sendWhatsAppDocumentMessage($formatPhone, $urlDocument);

            // Guardar el mensaje en la base de datos
            $savedMessage = Message::create([
                'fb_message_id' => $response['messages'][0]['id'],
                'contact_id' => $contact->id,
                'value' => '', // No hay mensaje de texto en este caso
                'buttons' => "[]",
                'components' => "[]",
                'is_message_by_contact' => 0,
                'sent_by_user_id' => $user->id,
                'status' => 1,
                'header_document' => $tempFileName, // Guardar el media_id del documento
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $user->ultimo_mensaje_id = $savedMessage->id;
            $user->ultimo_mensaje_contact_id = $contact->id;
            $user->save();

            event(new MessageSent($savedMessage));

            return ApiResponse::response('Success', 'Document sent and saved successfully', $savedMessage);
        } catch (Exception $e) {
            Log::error("Error in sendDocument: " . $e->getMessage());
            return ApiResponse::response('error', 'Error: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Formatear el número de teléfono para coincidir con el formato de la base de datos.
     *
     * @param string $phone Número de teléfono recibido con el formato +52
     * @return string Número de teléfono formateado
     */
    private function formatPhoneNumber($phone)
    {
        // Verificar si el número comienza con 521 (México)
        if (substr($phone, 0, 3) === '521') {
            // Reemplaza 521 por +52
            return '+52' . substr($phone, 3);
        }
        return $phone; // Si no tiene el prefijo 521, devuelve el número original
    }

    public function sendTemplateMessage(Request $request)
    {
        try {
            // Log the incoming request

            // Check if $request is an array and access it accordingly
            $phone = $request['phone'];
            $templateName = $request['templateName'];
            $languageCode = $request['languageCode'];
            $components = $request['components']; // Optional field if it might not be present

            $hasVariables = true;

            // Log the extracted data

            // Call sendTemplate to send the template message
            $response = $this->sendTemplate($phone, $templateName, $components, $languageCode, $hasVariables);

            // Return response with success
            return ApiResponse::response('Success', 'OK', $response);
        } catch (Exception $e) {
            // Log and return error in case of exception
            Log::error("Error in sendTemplateMessage: " . $e->getMessage());
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }
    }
    public function sendTemplateMessageToContact(Request $request)
    {
        // Definir reglas de validación
        $rules = [
            'phone' => 'required|string|max:15',
            'template' => 'required|array',
            'template.name' => 'required|string|max:255',
            'template.language' => 'required|string|max:10',
            'template.components' => 'required|array',
            'template.components.*.type' => 'required|string',
            'template.components.*.text' => 'nullable|string',
            'template.components.*.buttons' => 'nullable|array',
            'template.components.*.buttons.*.type' => 'nullable|string',
            'template.components.*.buttons.*.reply.id' => 'nullable|string',
            'template.components.*.buttons.*.reply.title' => 'nullable|string|max:50',
            'imagen' => 'nullable|string',
            'document' => 'nullable|string' // Validación para documento base64
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return ApiResponse::response(status: 'error', message: 'Validation error', data: $validator->errors(), code: 400);
        }

        try {
            // Extraer los datos correctamente
            $phone = $request->input('phone');
            $template = $request->input('template');
            $templateName = $template['name'];
            $languageCode = $template['language'];
            $components = $template['components'];
            $hasVariables = $template['hasVariables'];
            $imageBase64 = $request->input('imagen');
            $documentBase64 = $request->input('document');

            $contact = Contact::where('phone', $phone)->first();

            // Formateo de los componentes según el formato esperado por WhatsApp
            $formattedComponents = [];

            foreach ($components as $component) {
                if (strtolower($component['type']) === 'header' && isset($component['parameters'])) {
                    // Manejo del HEADER con imagen o documento
                    if (!empty($imageBase64)) {
                        Log::info("------------------------img");
                        // Si hay imagen, procesarla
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
                        Log::info("------------------------dco");
                        // Si hay documento, procesarlo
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
                    // Manejo del BODY con texto
                    $formattedBodyParams = [];
                    \Log::debug('component', [$component]);
                    foreach ($component['parameters'] as $param) {
                        $text = $param['text'];
                        $placeholder = $param['placeholder'];
                        if ($text === 'Telefono') {
                            $text = $phone;
                        }
                        if ($text === 'Nombre') {
                            $text = $contact->name;
                        }
                        if (isset($placeholder) && is_string($placeholder)) {
                            $formattedBodyParams[] = [
                                'type' => 'text',
                                'parameter_name' => $placeholder,
                                'text' => $text
                            ];
                        } else {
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
                    // Manejo del botón COPY_CODE
                    $formattedComponents[] = [
                        'type' => 'button',
                        'sub_type' => 'copy_code',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'COUPON_CODE',
                                'coupon_code' => $component['parameters'][0]['coupon_code'] ?? '1616' // Código por defecto o recibido
                            ]
                        ]
                    ];
                }
                if (strtolower($component['type']) === 'flow') {

                    $formattedComponents[] = $component;
                    $hasVariables = true;
                }
            }

            // Enviar el mensaje usando la función sendTemplate
            $response = $this->sendTemplate($phone, $templateName, $formattedComponents, $languageCode, $hasVariables);

            Message::create([
                'fb_message_id' => $response['messages'][0]['id'],
                'contact_id' => $contact->id,
                'value' => 'Se envio la plantilla ' . $templateName,
                'is_message_by_contact' => 0,
                'status' => 1,
                'buttons' => '[]',
                'created_at' => now(),
                'updated_at' => now(),
                'components' => json_encode($formattedComponents)
            ]);

            RespuestaEncuesta::create(
                [
                    'id_contacto' => $contact->id,
                    'id_campaing' => NULL,
                    'fb_message_id_encuesta' => $response['messages'][0]['id'],
                    'respuesta_encuesta' => NULL,
                    'created_at' => now(),
                ]
            );

            return ApiResponse::response('Success', 'OK', $response);
        } catch (Exception $e) {
            Log::error("Error in sendTemplateMessage: " . $e->getMessage());
            return ApiResponse::response(
                status: 'error',
                message: 'Message: ' . $e->getMessage(),
                code: 500
            );
        }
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
        return $serverUrl . '/imagenes/' . $imageName;
    }
}

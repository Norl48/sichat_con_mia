<?php

namespace App\Traits;

use App\Events\MessageSent;
use App\Models\Contact;
use App\Models\WaTemplate;
use App\Services\Whatsapp\WhatsAppCredentials;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

trait WhatsAppTrait
{
    static public $facebookAPI = 'https://graph.facebook.com/v20.0/';

    private function getToken()
    {
        return WhatsAppCredentials::accessToken();
    }

    private function getPhoneID()
    {
        return WhatsAppCredentials::phoneId();
    }

    public function sendWhatsAppMessage($phone, $message)
    {

        // Formatea el número de teléfono antes de usarlo
        $formattedPhone = $this->formatPhone($phone);

        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
        $accessToken = $this->getToken();


        $dataToSend = [
            'messaging_product' => 'whatsapp',
            "recipient_type" => "individual",
            'to' => $formattedPhone, // Usa el número formateado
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


            if (isset($content['error'])) {
                Log::error("Error al enviar el mensaje: " . $content['error']['message']);
                return $content;
            }

            return $content['messages'][0]['id'];

        } catch (\Exception $e) {
            Log::error("Error en sendWhatsAppMessage: " . $e->getMessage());
            return [
                'error' => [
                    'message' => $e->getMessage()
                ]
            ];
        }
    }
    public function sendWhatsAppAudioMessage($phone, $name)
    {
        // Log::info('Enviando audio a través de WhatsApp con media_id: ' . $mediaId);

        // URL para obtener la URL del archivo multimedia
        //  $url = "https://graph.facebook.com/v20.0/{$mediaId}?phone_number_id=" . $this->getPhoneID();
        $accessToken = $this->getToken();

        // Hacer la primera solicitud para obtener la URL del archivo
        /*  $response = Http::withHeaders([
              'Authorization' => 'Bearer ' . $accessToken,
          ])->get($url);
          if ($response->status() == 200) {
              $mediaData = json_decode($response->body(), true);
              $mediaUrl = $mediaData['url'];

              Log::info('res url', [$mediaUrl]);

              // Formatear el número de teléfono antes de usarlo
              $formattedPhone = $this->formatPhone($phone);

              $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
              $accessToken = $this->getToken();*/

        $link = env('APP_URL') . "/audiosWhatsapp/" . $name;
        Log::info("link", [$link]);

        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
        $dataToSend = [
            'messaging_product' => 'whatsapp',
            "recipient_type" => "individual",
            'to' => $phone, // Usa el número formateado
            'type' => 'audio',
            'audio' => [
                'link' => $link, // Usar el media_id en lugar del enlace
            ],
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ])->post($url, $dataToSend);

            $statusCode = $response->status();
            $content = $response->json();

            // Log::info("Respuesta de WhatsApp: " . json_encode($content, JSON_PRETTY_PRINT));

            if (isset($content['error'])) {
                Log::error("Error al enviar el mensaje: " . $content['error']['message']);
                return $content;
            }

            return $content['messages'][0]['id']; // Devuelve el ID del mensaje de WhatsApp
        } catch (\Exception $e) {
            Log::error("Error en sendWhatsAppAudioMessage: " . $e->getMessage());
            return [
                'error' => [
                    'message' => $e->getMessage()
                ]
            ];
        }
    }
    public function sendWhatsAppImageMessage($phone, $urlMedia, $caption = null)
    {

        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
        $accessToken = $this->getToken();
        if ($caption) {
            $image = [
                'link' => $urlMedia,
                'caption' => $caption,
            ];
        } else {
            $image = [
                'link' => $urlMedia,
            ];

        }
        $dataToSend = [
            'messaging_product' => 'whatsapp',
            "recipient_type" => "individual",
            'to' => $phone,
            'type' => 'image',
            'image' => $image,
        ];

        \Log::debug(json_encode($dataToSend));

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ])->post($url, $dataToSend);

            $statusCode = $response->status();
            $content = $response->json();

            Log::info("Respuesta de WhatsApp: " . json_encode($content, JSON_PRETTY_PRINT));

            if (isset($content['error'])) {
                Log::error("Error al enviar el mensaje: " . $content['error']['message']);
                return $content;
            }

            return $content;
        } catch (\Exception $e) {
            Log::error("Error en sendWhatsAppImageMessage: " . $e->getMessage());
            return [
                'error' => [
                    'message' => $e->getMessage()
                ]
            ];
        }
    }
    public function sendWhatsAppLocationMessage($phone, $latitude, $longitude, $name = '', $address = '')
    {
        Log::info("Enviando ubicación a través de WhatsApp");

        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
        $accessToken = $this->getToken();

        $dataToSend = [
            'messaging_product' => 'whatsapp',
            "recipient_type" => "individual",
            'to' => $phone, // Número de teléfono formateado
            'type' => 'location',
            'location' => [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'name' => $name, // Nombre del lugar (opcional)
                'address' => $address // Dirección del lugar (opcional)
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
                Log::error("Error al enviar el mensaje: " . $content['error']['message']);
                return $content;
            }

            return $content;

        } catch (\Exception $e) {
            Log::error("Error en sendWhatsAppLocationMessage: " . $e->getMessage());
            return [
                'error' => [
                    'message' => $e->getMessage()
                ]
            ];
        }
    }
    public function sendWhatsAppDocumentMessage($phone, $urlDocument)
    {
        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
        $accessToken = $this->getToken();

        $dataToSend = [
            'messaging_product' => 'whatsapp',
            "recipient_type" => "individual",
            'to' => $phone,
            'type' => 'document',
            'document' => [
                'link' => $urlDocument,
                'filename' => 'Documento adjunto'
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
                Log::error("Error al enviar el documento: " . $content['error']['message']);
                return $content;
            }

            return $content;
        } catch (\Exception $e) {
            Log::error("Error en sendWhatsAppDocumentMessage: " . $e->getMessage());
            return [
                'error' => [
                    'message' => $e->getMessage()
                ]
            ];
        }
    }

    public function uploadMediaToWhatsApp($filePath)
    {
        try {
            Log::info("----------------filePath");
            Log::info($filePath);
            $url = self::$facebookAPI . $this->getPhoneID() . '/media';
            $accessToken = $this->getToken();

            // Abrir el archivo para lectura
            $file = fopen($filePath, 'r');

            // Enviar la solicitud para subir el archivo
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
            ])->attach('file', $file, basename($filePath))
                ->post($url, [
                    'messaging_product' => 'whatsapp', // Parámetro requerido

                ]);

            Log::info('res', [$response]);

            // Cerrar el archivo después de la solicitud
            fclose($file);

            // Verificar si la solicitud fue exitosa
            if ($response->successful()) {
                $content = $response->json();
                Log::debug('Media upload response: ' . json_encode($content));

                // Verificar si la respuesta contiene el media_id
                if (isset($content['id'])) {
                    return $content['id']; // Retorna el media_id
                } else {
                    Log::error('Media upload failed: No media ID in response.');
                    return null;
                }
            } else {
                $content = $response->json();
                Log::error("Error uploading media: " . json_encode($content));
                return null;
            }

        } catch (\Exception $e) {
            Log::error("Error uploading media: " . $e->getMessage());
            return null;
        }
    }

    public static function uploadViaUploadSession($filePath)
    {
        try {
            $token = WhatsAppCredentials::accessToken();
            $appId = WhatsAppCredentials::appId();

            $fileName = basename($filePath);
            $fileSize = filesize($filePath);
            $mimeType = mime_content_type($filePath);

            // Paso 1: iniciar sesión de subida
            $initResponse = Http::post("https://graph.facebook.com/v23.0/{$appId}/uploads", [
                'file_name' => $fileName,
                'file_length' => $fileSize,
                'file_type' => $mimeType,
                'access_token' => $token,
            ]);

            if (!$initResponse->successful()) {
                \Log::error('Falló la sesión de subida:', $initResponse->json());
                return null;
            }

            $uploadSessionId = $initResponse->json('id'); // Será algo como "upload:123456"

            // Paso 2: subir el archivo completo
            $handleResponse = Http::withHeaders([
                'Authorization' => 'OAuth ' . $token,
                'file_offset' => 0,
            ])->withBody(
                    file_get_contents($filePath),
                    $mimeType
                )->post("https://graph.facebook.com/v23.0/{$uploadSessionId}");

            if (!$handleResponse->successful()) {
                \Log::error('Falló al subir el archivo en sesión:', $handleResponse->json());
                return null;
            }

            return $handleResponse->json('h'); // El handle que necesitas para header_handle
        } catch (\Exception $e) {
            \Log::error('Error en uploadViaUploadSession: ' . $e->getMessage());
            return null;
        }
    }

    public function sendTemplate($phone, $templateName, $components, $languageCode, $hasVariables)
    {
        // URL de la API de WhatsApp
        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';
        $accessToken = $this->getToken();

        $filteredComponents = [];
        // Verificar si components es un array
        if (is_array($components)) {
            // Filtrar componentes dinámicamente

            foreach ($components as $component) {
                // Validar que el componente tenga un tipo definido
                if (!isset($component['type'])) {
                    Log::error('Component type is missing', ['component' => $component]);
                    continue;
                }

                $type = strtolower($component['type']);

                if ($type === 'header' && isset($component['parameters']) && is_array($component['parameters'])) {
                    // Procesar imágenes en el HEADER
                    if (isset($component['parameters'][0]['image']['link'])) {
                        $filteredComponents[] = [
                            'type' => 'header',
                            'parameters' => [
                                [
                                    'type' => 'image',
                                    'image' => [
                                        'link' => $component['parameters'][0]['image']['link']
                                    ]
                                ]
                            ]
                        ];
                    }
                    if (isset($component['parameters'][0]['document']['link'])) {
                        $filteredComponents[] = [
                            'type' => 'header',
                            'parameters' => [
                                [
                                    'type' => 'document',
                                    'document' => [
                                        'link' => $component['parameters'][0]['document']['link']
                                    ]
                                ]
                            ]
                        ];
                    }
                }

                if ($type === 'body' && isset($component['parameters']) && is_array($component['parameters'])) {
                    // Procesar el BODY
                    $filteredBodyParams = [];
                    foreach ($component['parameters'] as $param) {
                        $contacto = Contact::where('phone', $phone)->first();
                        if ($param['text'] == 'Nombre')
                            $param['text'] = $contacto->name;
                        if ($param['text'] == 'Telefono')
                            $param['text'] = $contacto->phone;
                        if (isset($param['text']) && isset($param['parameter_name'])) {
                            $filteredBodyParams[] = [
                                'type' => 'text',
                                'parameter_name' => $param['parameter_name'],
                                'text' => $param['text'],

                            ];
                        } else {
                            $filteredBodyParams[] = [
                                'type' => 'text',
                                'text' => $param['text'],
                            ];
                        }
                    }
                    $filteredComponents[] = [
                        'type' => 'body',
                        'parameters' => $filteredBodyParams
                    ];
                }

                if ($type === 'button' && isset($component['sub_type']) && strtolower($component['sub_type']) === 'copy_code') {
                    // Procesar botones de tipo COPY_CODE
                    if (isset($component['parameters'][0]['coupon_code'])) {
                        $filteredComponents[] = [
                            'type' => 'button',
                            'sub_type' => 'copy_code',
                            'index' => $component['index'],
                            'parameters' => [
                                [
                                    'type' => 'COUPON_CODE',
                                    'coupon_code' => $component['parameters'][0]['coupon_code']
                                ]
                            ]
                        ];
                    }
                }
                if ($type === 'flow') {
                    $filteredComponents[] = [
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
                    ];
                }
            }
        }

        // Preparar los datos para enviar a la API de WhatsApp
        $dataToSend = [
            'messaging_product' => 'whatsapp',
            'to' => $this->formatPhone($phone),
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => [
                    'code' => $languageCode
                ],
                'components' => $filteredComponents
            ]
        ];

        \Log::debug(json_encode($dataToSend));


        try {
            // Enviar la solicitud POST a la API de WhatsApp
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ])->post($url, $dataToSend);

            $statusCode = $response->status();
            $content = $response->json();

            Log::info("Respuesta de WhatsApp: " . json_encode($content, JSON_PRETTY_PRINT));

            if (isset($content['error'])) {
                Log::error("Error al enviar el mensaje: " . $content['error']['message']);
                return $content;
            }

            return $content;

        } catch (\Exception $e) {
            Log::error("Error en sendTemplate: " . $e->getMessage());
            return [
                'error' => [
                    'message' => $e->getMessage()
                ]
            ];
        }
    }


    private function componentToVariablesList($template)
    {
        $jsonData = json_decode($template->components, true);

        $variables = [];
        foreach ($jsonData as $item) {

            if ($item['type'] == "HEADER" && $item['format'] == "TEXT") {
                preg_match_all('/{{(\d+)}}/', $item['text'], $matches);
                if (!empty($matches[1])) {
                    foreach ($matches[1] as $id) {
                        $exampleValue = "";
                        try {
                            $exampleValue = $item['example']['header_text'][$id - 1];
                        } catch (\Throwable $th) {
                        }
                        $variables['header'][] = ['id' => $id, 'exampleValue' => $exampleValue];
                    }
                }
            } else if ($item['type'] == "HEADER" && $item['format'] == "DOCUMENT") {
                $variables['document'] = true;
            } else if ($item['type'] == "HEADER" && $item['format'] == "IMAGE") {
                $variables['image'] = true;
            } else if ($item['type'] == "HEADER" && $item['format'] == "VIDEO") {
                $variables['video'] = true;
            } else if ($item['type'] == "BODY") {
                preg_match_all('/{{(\d+)}}/', $item['text'], $matches);
                if (!empty($matches[1])) {
                    foreach ($matches[1] as $id) {
                        $exampleValue = "";
                        try {
                            $exampleValue = $item['example']['body_text'][0][$id - 1];
                        } catch (\Throwable $th) {
                        }
                        $variables['body'][] = ['id' => $id, 'exampleValue' => $exampleValue];
                    }
                }
            } else if ($item['type'] == "BUTTONS") {
                foreach ($item['buttons'] as $keyBtn => $button) {
                    if ($button['type'] == "URL") {
                        preg_match_all('/{{(\d+)}}/', $button['url'], $matches);

                        if (!empty($matches[1])) {

                            foreach ($matches[1] as $id) {
                                $exampleValue = "";
                                try {
                                    $exampleValue = $button['url'];
                                    $exampleValue = str_replace("{{1}}", "", $exampleValue);
                                } catch (\Throwable $th) {
                                }
                                $variables['buttons'][$id - 1][] = ['id' => $id, 'exampleValue' => $exampleValue, 'type' => $button['type'], 'text' => $button['text']];
                            }
                        }
                    }
                    if ($button['type'] == "COPY_CODE") {
                        $exampleValue = $button['example'][0];
                        $variables['buttons'][$keyBtn][] = ['id' => $keyBtn, 'exampleValue' => $exampleValue, 'type' => $button['type'], 'text' => $button['text']];
                    }

                }

            }
        }
        return $variables;
    }


    private function formatPhone($phone)
    {
        // Verifica si el número comienza con 521 (típico en México)
        if (substr($phone, 0, 3) === '521') {
            // Reemplaza 521 por +52
            return '52' . substr($phone, 3);
        }
        return $phone; // Si no tiene el prefijo, devuelve el número original
    }

}

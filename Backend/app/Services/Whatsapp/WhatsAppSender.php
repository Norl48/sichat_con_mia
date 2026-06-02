<?php
declare(strict_types=1);

namespace App\Services\Whatsapp;

use App\Services\Whatsapp\Exceptions\WhatsAppSendException;
use App\Traits\WhatsAppTrait;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Servicio delgado de envío a WhatsApp Cloud API.
 *
 * Reusa el código validado en producción componiendo App\Traits\WhatsAppTrait:
 * de ahí provienen las credenciales (getToken/getPhoneID), el formateo de
 * teléfono (formatPhone) y el envío HTTP de texto e imagen, sin reescribirlos.
 *
 * Para los tipos que el trait no expone como método reutilizable
 * (video, audio por URL, documento con caption/filename, botones, lista y
 * location_request) se replica el mismo payload ya probado en
 * WhatsappController::sendWhatsAppVideoMessage y HelpersChatController; no se
 * inventa estructura nueva salvo location_request, para el cual no existía
 * código previo (formato interactive location_request_message de Meta).
 *
 * Cada método devuelve ['message_id' => 'wamid....', 'raw' => $respuestaMeta].
 * Si Meta devuelve error o no hay message id, lanza WhatsAppSendException.
 */
class WhatsAppSender
{
    use WhatsAppTrait;

    /**
     * Credenciales por-numero (Prompt 10, multi-numero). Cuando se setean con
     * usingCredentials() sobreescriben las del .env para el resto de la vida
     * de esta instancia; con null se vuelve al comportamiento legacy (.env).
     * Estas dos sobreescriben los metodos privados homonimos de WhatsAppTrait
     * (en PHP el metodo de la clase gana sobre el del trait), por lo que todos
     * los metodos del trait que llaman $this->getToken()/getPhoneID() usan
     * automaticamente el numero correcto.
     */
    private ?string $overrideToken = null;
    private ?string $overridePhoneId = null;

    /**
     * Base por defecto de la Graph API (espejo de WhatsAppTrait::$facebookAPI).
     * usingCredentials() reescribe self::$facebookAPI con la version del numero
     * y la restaura aqui cuando no hay override, de modo que TODOS los tipos de
     * mensaje (texto/imagen via trait y el resto via dispatch()) usan la
     * api_version correcta sin tocar el trait legacy.
     */
    private const DEFAULT_API_BASE = 'https://graph.facebook.com/v20.0/';

    /**
     * Fija las credenciales del BotPhoneNumber con el que se debe enviar.
     * Pasar null/'' en token y phoneId restaura el fallback al .env; un
     * apiVersion vacio restaura la version por defecto.
     */
    public function usingCredentials(?string $token, ?string $phoneId, ?string $apiVersion = null): self
    {
        $this->overrideToken = ($token !== null && $token !== '') ? $token : null;
        $this->overridePhoneId = ($phoneId !== null && $phoneId !== '') ? $phoneId : null;

        if ($apiVersion !== null && $apiVersion !== '') {
            $version = str_starts_with($apiVersion, 'v') ? $apiVersion : 'v' . $apiVersion;
            self::$facebookAPI = "https://graph.facebook.com/{$version}/";
        } else {
            self::$facebookAPI = self::DEFAULT_API_BASE;
        }

        return $this;
    }

    private function getToken()
    {
        return $this->overrideToken ?? WhatsAppCredentials::accessToken();
    }

    private function getPhoneID()
    {
        return $this->overridePhoneId ?? WhatsAppCredentials::phoneId();
    }

    public function sendText(string $toPhone, string $text): array
    {
        // sendWhatsAppMessage ya aplica formatPhone() internamente.
        return $this->normalize($this->sendWhatsAppMessage($toPhone, $text));
    }

    public function sendImage(string $toPhone, string $url, ?string $caption = null): array
    {
        return $this->normalize(
            $this->sendWhatsAppImageMessage($this->formatPhone($toPhone), $url, $caption)
        );
    }

    public function sendVideo(string $toPhone, string $url, ?string $caption = null): array
    {
        return $this->dispatch([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->formatPhone($toPhone),
            'type' => 'video',
            'video' => [
                'link' => $url,
                'caption' => (string) ($caption ?? ''),
            ],
        ]);
    }

    public function sendAudio(string $toPhone, string $url): array
    {
        return $this->dispatch([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->formatPhone($toPhone),
            'type' => 'audio',
            'audio' => [
                'link' => $url,
            ],
        ]);
    }

    public function sendDocument(string $toPhone, string $url, ?string $caption = null, ?string $filename = null): array
    {
        $document = [
            'link' => $url,
            'filename' => ($filename !== null && $filename !== '')
                ? $filename
                : $this->filenameFromUrl($url),
        ];
        if ($caption !== null && $caption !== '') {
            $document['caption'] = $caption;
        }

        return $this->dispatch([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->formatPhone($toPhone),
            'type' => 'document',
            'document' => $document,
        ]);
    }

    /**
     * @param array<int, array{id: string, title: string}> $buttons
     */
    public function sendInteractiveButtons(string $toPhone, string $bodyText, array $buttons, ?string $header = null, ?string $footer = null): array
    {
        if (count($buttons) > 3) {
            Log::warning('WhatsAppSender: WhatsApp permite máximo 3 botones, se truncan los excedentes.', [
                'recibidos' => count($buttons),
            ]);
            $buttons = array_slice($buttons, 0, 3);
        }

        $replyButtons = [];
        foreach ($buttons as $button) {
            $title = (string) ($button['title'] ?? '');
            if (mb_strlen($title) > 20) {
                Log::warning('WhatsAppSender: título de botón excede 20 caracteres, se trunca.', [
                    'title' => $title,
                ]);
                $title = mb_substr($title, 0, 20);
            }
            $replyButtons[] = [
                'type' => 'reply',
                'reply' => [
                    'id' => (string) ($button['id'] ?? ''),
                    'title' => $title,
                ],
            ];
        }

        $interactive = [
            'type' => 'button',
            'body' => ['text' => $bodyText],
            'action' => ['buttons' => $replyButtons],
        ];
        if ($header !== null && $header !== '') {
            $interactive['header'] = ['type' => 'text', 'text' => $header];
        }
        if ($footer !== null && $footer !== '') {
            $interactive['footer'] = ['text' => $footer];
        }

        return $this->dispatch([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->formatPhone($toPhone),
            'type' => 'interactive',
            'interactive' => $interactive,
        ]);
    }

    /**
     * @param array<int, array{title?: string, rows: array<int, array{id: string, title: string, description?: string}>}> $sections
     */
    public function sendInteractiveList(string $toPhone, string $bodyText, array $sections, ?string $buttonText = null, ?string $header = null, ?string $footer = null): array
    {
        if (count($sections) > 10) {
            Log::warning('WhatsAppSender: WhatsApp permite máximo 10 secciones en una lista, se truncan.', [
                'recibidas' => count($sections),
            ]);
            $sections = array_slice($sections, 0, 10);
        }

        $totalRows = 0;
        $normalizedSections = [];
        foreach ($sections as $section) {
            $rows = [];
            foreach (($section['rows'] ?? []) as $row) {
                if ($totalRows >= 10) {
                    Log::warning('WhatsAppSender: WhatsApp permite máximo 10 filas totales en una lista, se truncan.');
                    break 2;
                }
                $rowTitle = (string) ($row['title'] ?? '');
                if (mb_strlen($rowTitle) > 24) {
                    Log::warning('WhatsAppSender: título de fila excede 24 caracteres, se trunca.', ['title' => $rowTitle]);
                    $rowTitle = mb_substr($rowTitle, 0, 24);
                }
                $normalizedRow = [
                    'id' => (string) ($row['id'] ?? ''),
                    'title' => $rowTitle,
                ];
                if (isset($row['description']) && $row['description'] !== null && $row['description'] !== '') {
                    $description = (string) $row['description'];
                    if (mb_strlen($description) > 72) {
                        Log::warning('WhatsAppSender: descripción de fila excede 72 caracteres, se trunca.', ['description' => $description]);
                        $description = mb_substr($description, 0, 72);
                    }
                    $normalizedRow['description'] = $description;
                }
                $rows[] = $normalizedRow;
                $totalRows++;
            }

            $normalizedSection = ['rows' => $rows];
            if (isset($section['title']) && $section['title'] !== null && $section['title'] !== '') {
                $normalizedSection['title'] = (string) $section['title'];
            }
            $normalizedSections[] = $normalizedSection;
        }

        $button = ($buttonText !== null && $buttonText !== '') ? $buttonText : 'Seleccionar';
        if (mb_strlen($button) > 20) {
            $button = mb_substr($button, 0, 20);
        }

        $interactive = [
            'type' => 'list',
            'body' => ['text' => $bodyText],
            'action' => [
                'button' => $button,
                'sections' => $normalizedSections,
            ],
        ];
        if ($header !== null && $header !== '') {
            $interactive['header'] = ['type' => 'text', 'text' => $header];
        }
        if ($footer !== null && $footer !== '') {
            $interactive['footer'] = ['text' => $footer];
        }

        return $this->dispatch([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->formatPhone($toPhone),
            'type' => 'interactive',
            'interactive' => $interactive,
        ]);
    }

    public function sendLocationRequest(string $toPhone, string $text): array
    {
        return $this->dispatch([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->formatPhone($toPhone),
            'type' => 'interactive',
            'interactive' => [
                'type' => 'location_request_message',
                'body' => ['text' => $text],
                'action' => ['name' => 'send_location'],
            ],
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $components
     */
    public function sendTemplate(string $toPhone, string $templateName, string $languageCode, array $components = []): array
    {
        $template = [
            'name' => $templateName,
            'language' => [
                'code' => $languageCode,
            ],
        ];

        if (!empty($components)) {
            $template['components'] = $components;
        }

        return $this->dispatch([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->formatPhone($toPhone),
            'type' => 'template',
            'template' => $template,
        ]);
    }

    /**
     * Mismo patrón HTTP que WhatsAppTrait: POST a /{phoneId}/messages con Bearer.
     * Devuelve la respuesta normalizada o lanza WhatsAppSendException.
     */
    private function dispatch(array $payload): array
    {
        $url = self::$facebookAPI . $this->getPhoneID() . '/messages';

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->getToken(),
                'Content-Type' => 'application/json',
            ])->post($url, $payload);

            $content = $response->json();
        } catch (\Throwable $e) {
            Log::error('Error en WhatsAppSender::dispatch: ' . $e->getMessage());
            $content = ['error' => ['message' => $e->getMessage()]];
        }

        return $this->normalize($content);
    }

    /**
     * Interpreta el valor devuelto por el trait o por dispatch().
     *
     * - string: el trait devuelve directamente el wamid en caso de éxito.
     * - array con 'messages': respuesta completa de Meta.
     * - array con 'error': Meta rechazó el envío.
     *
     * @param mixed $response
     */
    private function normalize($response): array
    {
        if (is_string($response)) {
            return [
                'message_id' => $response,
                'raw' => ['messages' => [['id' => $response]]],
            ];
        }

        if (is_array($response)) {
            if (isset($response['error'])) {
                $error = $response['error'];
                $message = is_array($error)
                    ? (string) ($error['message'] ?? json_encode($error))
                    : (string) $error;
                throw new WhatsAppSendException('WhatsApp API error: ' . $message);
            }

            $messageId = $response['messages'][0]['id'] ?? null;
            if (!is_string($messageId) || $messageId === '') {
                throw new WhatsAppSendException(
                    'WhatsApp API: respuesta sin message id: ' . json_encode($response)
                );
            }

            return ['message_id' => $messageId, 'raw' => $response];
        }

        throw new WhatsAppSendException('WhatsApp API: respuesta no reconocida.');
    }

    private function filenameFromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $base = is_string($path) ? basename($path) : '';

        return $base !== '' ? $base : 'Documento adjunto';
    }
}

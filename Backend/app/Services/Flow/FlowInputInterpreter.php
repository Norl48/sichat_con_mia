<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Services\Ai\WhisperClient;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Whatsapp\WhatsAppCredentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FlowInputInterpreter
{
    /**
     * Convierte un mensaje crudo del webhook de WhatsApp Cloud API en un UserInput neutral.
     *
     * @param array<string, mixed> $rawMessage estructura $value['messages'][0]
     * @param string|null $accessToken token del numero que recibio el mensaje
     *        (multi-numero): las URL de media de Meta solo se resuelven con el
     *        token de ese numero. Null -> cae al numero Principal / .env.
     * @param string|null $phoneId phone_number_id del numero que recibio.
     */
    public function fromWhatsapp(array $rawMessage, ?string $accessToken = null, ?string $phoneId = null): UserInput
    {
        $type = $rawMessage['type'] ?? 'unknown';

        switch ($type) {
            case 'text':
                return new UserInput(
                    kind: UserInput::KIND_TEXT,
                    text: (string) ($rawMessage['text']['body'] ?? ''),
                    raw: $rawMessage,
                );

            case 'interactive':
                $interactiveType = $rawMessage['interactive']['type'] ?? null;
                if ($interactiveType === 'button_reply') {
                    return new UserInput(
                        kind: UserInput::KIND_BUTTON,
                        text: (string) ($rawMessage['interactive']['button_reply']['title'] ?? ''),
                        selectionId: (string) ($rawMessage['interactive']['button_reply']['id'] ?? ''),
                        raw: $rawMessage,
                    );
                }
                if ($interactiveType === 'list_reply') {
                    return new UserInput(
                        kind: UserInput::KIND_LIST_SELECTION,
                        text: (string) ($rawMessage['interactive']['list_reply']['title'] ?? ''),
                        selectionId: (string) ($rawMessage['interactive']['list_reply']['id'] ?? ''),
                        raw: $rawMessage,
                    );
                }
                return new UserInput(kind: UserInput::KIND_UNKNOWN, raw: $rawMessage);

            case 'location':
                $loc = $rawMessage['location'] ?? [];
                return new UserInput(
                    kind: UserInput::KIND_LOCATION,
                    location: [
                        'latitude' => (float) ($loc['latitude'] ?? 0),
                        'longitude' => (float) ($loc['longitude'] ?? 0),
                        'name' => $loc['name'] ?? null,
                        'address' => $loc['address'] ?? null,
                    ],
                    raw: $rawMessage,
                );

            case 'image':
                $imageMediaUrl = $this->resolveMediaUrl($rawMessage['image']['id'] ?? null, $accessToken, $phoneId);
                $imageBase64 = $this->downloadAsBase64($imageMediaUrl, $accessToken);
                return new UserInput(
                    kind: UserInput::KIND_IMAGE,
                    mediaUrl: $imageMediaUrl,
                    mediaBase64: $imageBase64,
                    raw: $rawMessage,
                );

            case 'video':
                return new UserInput(
                    kind: UserInput::KIND_VIDEO,
                    mediaUrl: $this->resolveMediaUrl($rawMessage['video']['id'] ?? null, $accessToken, $phoneId),
                    raw: $rawMessage,
                );

            case 'audio':
                $audioMediaUrl = $this->resolveMediaUrl($rawMessage['audio']['id'] ?? null, $accessToken, $phoneId);
                $transcription = $this->transcribeAudio($audioMediaUrl, $accessToken);
                return new UserInput(
                    kind: UserInput::KIND_AUDIO,
                    text: $transcription,
                    mediaUrl: $audioMediaUrl,
                    raw: $rawMessage,
                );

            case 'document':
                return new UserInput(
                    kind: UserInput::KIND_DOCUMENT,
                    mediaUrl: $this->resolveMediaUrl($rawMessage['document']['id'] ?? null, $accessToken, $phoneId),
                    raw: $rawMessage,
                );

            default:
                return new UserInput(kind: UserInput::KIND_UNKNOWN, raw: $rawMessage);
        }
    }

    /**
     * Placeholder para el canal WebChat. La implementación real se construye en Prompt 9.
     *
     * @param array<string, mixed> $rawMessage
     */
    public function fromWebchat(array $rawMessage): UserInput
    {
        $type = $rawMessage['type'] ?? 'unknown';

        switch ($type) {
            case 'text':
                return new UserInput(
                    kind: UserInput::KIND_TEXT,
                    text: (string) ($rawMessage['text']['body'] ?? ''),
                    raw: $rawMessage,
                );

            case 'interactive':
                $interactiveType = $rawMessage['interactive']['type'] ?? null;
                if ($interactiveType === 'button_reply') {
                    return new UserInput(
                        kind: UserInput::KIND_BUTTON,
                        text: (string) ($rawMessage['interactive']['button_reply']['title'] ?? ''),
                        selectionId: (string) ($rawMessage['interactive']['button_reply']['id'] ?? ''),
                        raw: $rawMessage,
                    );
                }
                if ($interactiveType === 'list_reply') {
                    return new UserInput(
                        kind: UserInput::KIND_LIST_SELECTION,
                        text: (string) ($rawMessage['interactive']['list_reply']['title'] ?? ''),
                        selectionId: (string) ($rawMessage['interactive']['list_reply']['id'] ?? ''),
                        raw: $rawMessage,
                    );
                }
                return new UserInput(kind: UserInput::KIND_UNKNOWN, raw: $rawMessage);

            case 'location':
                $loc = $rawMessage['location'] ?? [];
                return new UserInput(
                    kind: UserInput::KIND_LOCATION,
                    location: [
                        'latitude' => (float) ($loc['latitude'] ?? 0),
                        'longitude' => (float) ($loc['longitude'] ?? 0),
                        'name' => $loc['name'] ?? null,
                        'address' => $loc['address'] ?? null,
                    ],
                    raw: $rawMessage,
                );

            case 'image':
                return new UserInput(
                    kind: UserInput::KIND_IMAGE,
                    mediaUrl: $rawMessage['image']['url'] ?? null,
                    raw: $rawMessage,
                );

            case 'video':
                return new UserInput(
                    kind: UserInput::KIND_VIDEO,
                    mediaUrl: $rawMessage['video']['url'] ?? null,
                    raw: $rawMessage,
                );

            case 'audio':
                return new UserInput(
                    kind: UserInput::KIND_AUDIO,
                    mediaUrl: $rawMessage['audio']['url'] ?? null,
                    raw: $rawMessage,
                );

            case 'document':
                return new UserInput(
                    kind: UserInput::KIND_DOCUMENT,
                    mediaUrl: $rawMessage['document']['url'] ?? null,
                    raw: $rawMessage,
                );

            default:
                return new UserInput(kind: UserInput::KIND_UNKNOWN, raw: $rawMessage);
        }
    }

    /**
     * Descarga el contenido de una URL de Meta y lo devuelve como data URL base64.
     * Devuelve null si la descarga falla.
     */
    private function downloadAsBase64(?string $mediaUrl, ?string $accessToken): ?string
    {
        if ($mediaUrl === null) {
            return null;
        }
        try {
            $token = ($accessToken !== null && $accessToken !== '')
                ? $accessToken
                : WhatsAppCredentials::accessToken();
            $response = Http::withHeaders(['Authorization' => 'Bearer ' . $token])
                ->timeout(30)
                ->get($mediaUrl);
            if (!$response->successful()) {
                Log::warning('FlowInputInterpreter: descarga de imagen fallida', ['status' => $response->status()]);
                return null;
            }
            $mime = $response->header('Content-Type') ?: 'image/jpeg';
            $base64 = base64_encode($response->body());
            return 'data:' . $mime . ';base64,' . $base64;
        } catch (\Throwable $e) {
            Log::warning('FlowInputInterpreter: downloadAsBase64 fallido', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Descarga y transcribe el audio con Whisper. Devuelve null si Whisper no
     * esta configurado o si la transcripcion falla (falla silenciosa — el
     * handler recibe KIND_AUDIO con text=null y puede responder adecuadamente).
     */
    private function transcribeAudio(?string $audioUrl, ?string $accessToken): ?string
    {
        if ($audioUrl === null) {
            return null;
        }
        try {
            $client = WhisperClient::fromConfig();
            if ($client === null) {
                return null;
            }
            $token = ($accessToken !== null && $accessToken !== '')
                ? $accessToken
                : WhatsAppCredentials::accessToken();
            $text = $client->transcribeFromMetaUrl($audioUrl, $token);
            Log::debug('FlowInputInterpreter: audio transcrito', ['chars' => strlen($text)]);
            return $text !== '' ? $text : null;
        } catch (\Throwable $e) {
            Log::warning('FlowInputInterpreter: transcripcion fallida', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Resuelve un media_id de WhatsApp a la URL temporal firmada de la Graph API.
     *
     * Multi-numero: usa el token/phone_id del numero que recibio el mensaje si
     * se proveen; si no, cae al numero Principal via WhatsAppCredentials (que a
     * su vez cae al .env). Una URL de media de Meta solo es resoluble con el
     * token del numero al que llego: con el token equivocado da 401.
     */
    private function resolveMediaUrl(?string $mediaId, ?string $accessToken = null, ?string $phoneId = null): ?string
    {
        if ($mediaId === null || $mediaId === '') {
            return null;
        }
        try {
            $token = ($accessToken !== null && $accessToken !== '')
                ? $accessToken
                : WhatsAppCredentials::accessToken();
            $resolvedPhoneId = ($phoneId !== null && $phoneId !== '')
                ? $phoneId
                : WhatsAppCredentials::phoneId();

            $url = 'https://graph.facebook.com/v20.0/' . $mediaId
                . '?phone_number_id=' . $resolvedPhoneId;
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ])->get($url);
            if ($response->status() === 200) {
                $data = $response->json();
                return $data['url'] ?? null;
            }
            Log::warning('FlowInputInterpreter::resolveMediaUrl non-200', ['media_id' => $mediaId, 'status' => $response->status()]);
        } catch (\Throwable $e) {
            Log::error('FlowInputInterpreter::resolveMediaUrl failed', ['media_id' => $mediaId, 'error' => $e->getMessage()]);
        }
        return null;
    }
}

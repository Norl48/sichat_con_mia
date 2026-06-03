<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Descripcion de imagenes via OpenAI GPT-4o-mini (vision).
 *
 * Uso tipico (imagen de WhatsApp):
 *   1. Meta provee una URL temporal firmada que requiere bearer token.
 *   2. Se descarga la imagen y se convierte a base64.
 *   3. Se envia a GPT-4o-mini con un prompt de soporte tecnico.
 *   4. La descripcion resultante se inyecta como texto al agente DeepSeek.
 */
final class VisionClient
{
    private const ENDPOINT = 'https://api.openai.com/v1/chat/completions';
    private const MODEL = 'gpt-4o-mini';

    public function __construct(
        private readonly string $apiKey,
    ) {}

    public static function fromConfig(): ?self
    {
        $key = AiSetting::openai()->getApiKey()
            ?? config('knowledge.embeddings.openai.api_key', '');

        if (empty($key)) {
            return null;
        }

        return new self($key);
    }

    /**
     * Descarga la imagen desde la URL temporal de Meta y la describe.
     *
     * @throws RuntimeException si la descarga o la llamada a vision falla.
     */
    public function describeFromMetaUrl(string $imageUrl, string $bearerToken): string
    {
        $download = Http::withHeaders(['Authorization' => 'Bearer ' . $bearerToken])
            ->timeout(30)
            ->get($imageUrl);

        if (!$download->successful()) {
            throw new RuntimeException('Descarga de imagen fallida: HTTP ' . $download->status());
        }

        $mimeType = $download->header('Content-Type') ?: 'image/jpeg';
        $dataUrl = 'data:' . $mimeType . ';base64,' . base64_encode($download->body());

        $response = Http::withHeaders(['Authorization' => 'Bearer ' . $this->apiKey])
            ->timeout(30)
            ->post(self::ENDPOINT, [
                'model' => self::MODEL,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            [
                                'type' => 'image_url',
                                'image_url' => ['url' => $dataUrl, 'detail' => 'low'],
                            ],
                            [
                                'type' => 'text',
                                'text' => 'Eres un asistente de soporte tecnico para el ERP Microsip. '
                                    . 'Describe con precision lo que ves en la imagen: mensajes de error, '
                                    . 'codigos de error, pantallas del sistema, formularios, configuraciones '
                                    . 'o cualquier detalle util para dar soporte. '
                                    . 'Responde en espanol. Se breve y especifico.',
                            ],
                        ],
                    ],
                ],
                'max_tokens' => 400,
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('Vision error ' . $response->status() . ': ' . $response->body());
        }

        return trim($response->json('choices.0.message.content', ''));
    }
}

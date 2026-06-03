<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Transcripcion de audio via OpenAI Whisper.
 *
 * Uso tipico (audio de WhatsApp):
 *   1. Meta provee una URL temporal firmada.
 *   2. Se descarga el audio con el bearer token del numero receptor.
 *   3. Se envia a Whisper como multipart y se retorna el texto.
 *
 * El modelo whisper-1 acepta .ogg (Opus), el formato que usa WhatsApp.
 */
final class WhisperClient
{
    private const ENDPOINT = 'https://api.openai.com/v1/audio/transcriptions';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'whisper-1',
    ) {}

    /**
     * Devuelve null si no hay API key configurada (OpenAI no activado).
     */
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
     * Descarga el audio desde la URL temporal de Meta (requiere bearer token
     * del numero receptor) y lo transcribe con Whisper.
     *
     * @throws RuntimeException si la descarga o la transcripcion falla.
     */
    public function transcribeFromMetaUrl(string $audioUrl, string $bearerToken): string
    {
        $download = Http::withHeaders(['Authorization' => 'Bearer ' . $bearerToken])
            ->timeout(30)
            ->get($audioUrl);

        if (!$download->successful()) {
            throw new RuntimeException('Descarga de audio fallida: HTTP ' . $download->status());
        }

        $response = Http::withHeaders(['Authorization' => 'Bearer ' . $this->apiKey])
            ->timeout(60)
            ->attach('file', $download->body(), 'audio.ogg', ['Content-Type' => 'audio/ogg'])
            ->post(self::ENDPOINT, [
                'model' => $this->model,
                'language' => 'es',
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('Whisper error ' . $response->status() . ': ' . $response->body());
        }

        return trim($response->json('text', ''));
    }
}

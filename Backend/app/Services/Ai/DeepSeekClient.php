<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Services\Ai\Exceptions\DeepSeekInvalidResponseException;
use App\Services\Ai\Exceptions\DeepSeekUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DeepSeekClient
{
    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private string $defaultModel,
        private int $timeout,
    ) {}

    public static function fromConfig(): self
    {
        $settings = null;
        try {
            $settings = \App\Models\AiSetting::where('provider', 'deepseek')->first();
        } catch (\Throwable) {
            $settings = null;
        }

        $apiKey = $settings?->getApiKey() ?: config('deepseek.api_key');
        if (empty($apiKey)) {
            throw new DeepSeekUnavailableException('DEEPSEEK_API_KEY no configurada (ni en BD ni en .env)');
        }

        return new self(
            apiKey: $apiKey,
            baseUrl: rtrim((string) config('deepseek.base_url'), '/'),
            defaultModel: (string) ($settings?->default_model ?: config('deepseek.default_model')),
            timeout: (int) config('deepseek.timeout', 60),
        );
    }

    /**
     * @param array<int, array{role: string, content: string}> $messages
     * @param array<string, mixed> $options
     * @return array{content: string, usage: array<string, mixed>, latency_ms: int, raw: array<string, mixed>}
     */
    public function chat(array $messages, array $options = []): array
    {
        $start = microtime(true);
        $payload = [
            'model' => $options['model'] ?? $this->defaultModel,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? 0.5,
        ];

        if (!empty($options['response_format'])) {
            $payload['response_format'] = $options['response_format'];
        }
        if (!empty($options['max_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_tokens'];
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout($this->timeout)
                ->retry((int) config('deepseek.max_retries', 2), 1000, function ($exception) {
                    return $exception instanceof ConnectionException
                        || ($exception instanceof RequestException && $exception->response?->status() >= 500);
                }, throw: false)
                ->post($this->baseUrl . '/chat/completions', $payload);

            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            if ($response->failed()) {
                $body = mb_substr((string) $response->body(), 0, 500);
                Log::error('DeepSeek request failed', ['status' => $response->status(), 'body' => $body]);

                throw new DeepSeekUnavailableException("DeepSeek respondio error {$response->status()}: {$body}");
            }

            $data = $response->json();
            $content = $data['choices'][0]['message']['content'] ?? null;

            if (!is_string($content) || $content === '') {
                throw new DeepSeekInvalidResponseException('Respuesta sin content de DeepSeek');
            }

            return [
                'content' => $content,
                'usage' => $data['usage'] ?? [],
                'latency_ms' => $latencyMs,
                'raw' => $data,
            ];
        } catch (DeepSeekUnavailableException|DeepSeekInvalidResponseException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new DeepSeekUnavailableException('DeepSeek error: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Chat con function-calling (formato OpenAI/DeepSeek). A diferencia de
     * chat(), un mensaje valido puede NO traer content si el modelo pidio
     * herramientas (tool_calls); solo es invalido si no trae ni content ni
     * tool_calls. El caller (loop del agente) decide ejecutar y reintentar.
     *
     * @param array<int, array<string, mixed>> $messages transcript con roles system/user/assistant/tool
     * @param array<int, array<string, mixed>> $tools definiciones [{type:function, function:{...}}]
     * @param array<string, mixed> $options
     * @return array{content: ?string, tool_calls: array<int, array<string, mixed>>, message: array<string, mixed>, finish_reason: ?string, usage: array<string, mixed>, latency_ms: int, raw: array<string, mixed>}
     */
    public function chatWithTools(array $messages, array $tools = [], array $options = []): array
    {
        $start = microtime(true);
        $payload = [
            'model' => $options['model'] ?? $this->defaultModel,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? 0.5,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = $options['tool_choice'] ?? 'auto';
        }
        if (!empty($options['max_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_tokens'];
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout($this->timeout)
                ->retry((int) config('deepseek.max_retries', 2), 1000, function ($exception) {
                    return $exception instanceof ConnectionException
                        || ($exception instanceof RequestException && $exception->response?->status() >= 500);
                }, throw: false)
                ->post($this->baseUrl . '/chat/completions', $payload);

            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            if ($response->failed()) {
                $body = mb_substr((string) $response->body(), 0, 500);
                Log::error('DeepSeek tools request failed', ['status' => $response->status(), 'body' => $body]);

                throw new DeepSeekUnavailableException("DeepSeek respondio error {$response->status()}: {$body}");
            }

            $data = $response->json();
            $choice = $data['choices'][0] ?? [];
            $message = $choice['message'] ?? null;

            if (!is_array($message)) {
                throw new DeepSeekInvalidResponseException('Respuesta sin message de DeepSeek');
            }

            $content = is_string($message['content'] ?? null) ? $message['content'] : null;
            $toolCalls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [];

            if (($content === null || $content === '') && $toolCalls === []) {
                throw new DeepSeekInvalidResponseException('Respuesta sin content ni tool_calls de DeepSeek');
            }

            return [
                'content' => $content,
                'tool_calls' => $toolCalls,
                'message' => $message,
                'finish_reason' => $choice['finish_reason'] ?? null,
                'usage' => $data['usage'] ?? [],
                'latency_ms' => $latencyMs,
                'raw' => $data,
            ];
        } catch (DeepSeekUnavailableException|DeepSeekInvalidResponseException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new DeepSeekUnavailableException('DeepSeek error: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param array<int, array{role: string, content: string}> $messages
     * @param array<string, mixed> $options
     * @return array{data: array<string, mixed>, usage: array<string, mixed>, latency_ms: int, raw_content: string}
     */
    public function chatJson(array $messages, array $options = []): array
    {
        $options['response_format'] = ['type' => 'json_object'];
        $result = $this->chat($messages, $options);

        try {
            $parsed = json_decode($result['content'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($parsed)) {
                throw new DeepSeekInvalidResponseException('DeepSeek devolvio JSON que no es objeto');
            }

            return [
                'data' => $parsed,
                'usage' => $result['usage'],
                'latency_ms' => $result['latency_ms'],
                'raw_content' => $result['content'],
            ];
        } catch (\JsonException $exception) {
            throw new DeepSeekInvalidResponseException(
                'DeepSeek devolvio JSON invalido: ' . $exception->getMessage()
                . ' / preview: ' . mb_substr($result['content'], 0, 200),
            );
        }
    }
}

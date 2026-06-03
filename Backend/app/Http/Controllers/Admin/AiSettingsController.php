<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiGenerationLog;
use App\Models\AiSetting;
use App\Models\Knowledge\KnowledgeChunk;
use App\Services\Ai\DeepSeekClient;
use App\Services\Ai\Exceptions\DeepSeekUnavailableException;
use App\Services\Knowledge\Embeddings\OpenAiEmbeddingClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = AiSetting::deepseek();

        return response()->json([
            'data' => [
                'provider' => $settings->provider,
                'default_model' => $settings->default_model,
                'is_enabled' => $settings->is_enabled,
                'key_set' => $settings->hasApiKey(),
                'env_key_set' => !empty(config('deepseek.api_key')),
                'last_tested_at' => $settings->last_tested_at?->toIso8601String(),
                'last_test_status' => $settings->last_test_status,
                'last_test_message' => $settings->last_test_message,
                'available_models' => [
                    ['value' => 'deepseek-chat', 'title' => 'DeepSeek Chat (recomendado)'],
                    ['value' => 'deepseek-reasoner', 'title' => 'DeepSeek Reasoner (mas lento, mejor para tareas complejas)'],
                ],
                'usage_this_month' => $this->buildUsageStats(),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'api_key' => 'nullable|string|max:255',
            'default_model' => 'required|string|in:deepseek-chat,deepseek-reasoner',
            'is_enabled' => 'required|boolean',
        ]);

        $settings = AiSetting::deepseek();
        $settings->default_model = $validated['default_model'];
        $settings->is_enabled = $validated['is_enabled'];

        if (
            array_key_exists('api_key', $validated)
            && $validated['api_key'] !== null
            && $validated['api_key'] !== ''
        ) {
            $settings->setApiKey($validated['api_key']);
        }

        $settings->save();

        return response()->json([
            'message' => 'Configuracion guardada',
            'data' => [
                'key_set' => $settings->hasApiKey(),
                'default_model' => $settings->default_model,
                'is_enabled' => $settings->is_enabled,
            ],
        ]);
    }

    public function test(): JsonResponse
    {
        $settings = AiSetting::deepseek();

        try {
            $client = DeepSeekClient::fromConfig();
            $start = microtime(true);
            $result = $client->chat([
                ['role' => 'user', 'content' => 'Di solo "ok" y nada mas.'],
            ], ['max_tokens' => 10, 'temperature' => 0]);
            $latency = (int) round((microtime(true) - $start) * 1000);

            $settings->update([
                'last_tested_at' => now(),
                'last_test_status' => 'success',
                'last_test_message' => "OK ({$latency}ms, " . ($result['usage']['total_tokens'] ?? '?') . " tokens)",
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Conexion exitosa con DeepSeek',
                'latency_ms' => $latency,
                'tokens_used' => $result['usage']['total_tokens'] ?? null,
                'response_preview' => mb_substr($result['content'] ?? '', 0, 100),
            ]);
        } catch (DeepSeekUnavailableException $exception) {
            $settings->update([
                'last_tested_at' => now(),
                'last_test_status' => 'failed',
                'last_test_message' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Error: ' . $exception->getMessage(),
            ], 503);
        } catch (\Throwable $exception) {
            $settings->update([
                'last_tested_at' => now(),
                'last_test_status' => 'failed',
                'last_test_message' => mb_substr($exception->getMessage(), 0, 200),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Error inesperado: ' . $exception->getMessage(),
            ], 500);
        }
    }

    public function showOpenAi(): JsonResponse
    {
        $settings = AiSetting::openai();

        return response()->json([
            'data' => [
                'key_set' => $settings->hasApiKey(),
                'env_key_set' => !empty(config('knowledge.embeddings.openai.api_key')),
                'embed_model' => config('knowledge.embeddings.openai.model', 'text-embedding-3-small'),
                'last_tested_at' => $settings->last_tested_at?->toIso8601String(),
                'last_test_status' => $settings->last_test_status,
                'last_test_message' => $settings->last_test_message,
                'knowledge_stats' => $this->buildKnowledgeStats(),
            ],
        ]);
    }

    public function updateOpenAi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'api_key' => 'nullable|string|max:255',
        ]);

        $settings = AiSetting::openai();

        if (!empty($validated['api_key'])) {
            $settings->setApiKey($validated['api_key']);
            $settings->save();
        }

        return response()->json([
            'message' => 'Configuracion OpenAI guardada',
            'data' => ['key_set' => $settings->hasApiKey()],
        ]);
    }

    public function testOpenAi(): JsonResponse
    {
        $settings = AiSetting::openai();

        try {
            $apiKey = $settings->getApiKey() ?? config('knowledge.embeddings.openai.api_key');
            if (empty($apiKey)) {
                return response()->json(['status' => 'error', 'message' => 'No hay API key configurada'], 422);
            }

            $model = config('knowledge.embeddings.openai.model', 'text-embedding-3-small');
            $client = new OpenAiEmbeddingClient($apiKey, $model);
            $start = microtime(true);
            $vectors = $client->embed(['test']);
            $latency = (int) round((microtime(true) - $start) * 1000);

            $dim = count($vectors[0] ?? []);

            $settings->update([
                'last_tested_at' => now(),
                'last_test_status' => 'success',
                'last_test_message' => "OK ({$latency}ms, vector dim={$dim})",
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Conexion exitosa con OpenAI Embeddings',
                'latency_ms' => $latency,
                'vector_dim' => $dim,
            ]);
        } catch (\Throwable $e) {
            $settings->update([
                'last_tested_at' => now(),
                'last_test_status' => 'failed',
                'last_test_message' => mb_substr($e->getMessage(), 0, 200),
            ]);

            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 503);
        }
    }

    private function buildKnowledgeStats(): array
    {
        $total = KnowledgeChunk::count();
        $byModule = KnowledgeChunk::selectRaw('module, count(*) as n')
            ->groupBy('module')
            ->orderByDesc('n')
            ->get()
            ->map(fn ($r) => ['module' => $r->module ?? 'General', 'chunks' => (int) $r->n])
            ->values()
            ->all();

        $totalTokens = KnowledgeChunk::sum('tokens');
        // text-embedding-3-small: $0.02 / 1M tokens
        $costUsd = round(($totalTokens / 1_000_000) * 0.02, 4);

        return [
            'total_chunks' => $total,
            'total_tokens' => (int) $totalTokens,
            'cost_estimate_usd' => $costUsd,
            'by_module' => $byModule,
        ];
    }

    private function buildUsageStats(): array
    {
        $start = now()->startOfMonth();
        $logs = AiGenerationLog::where('created_at', '>=', $start)->get();

        $byStatus = $logs->groupBy('status')->map->count();
        $tokensTotal = (int) $logs->sum('total_tokens');
        $tokensPrompt = (int) $logs->sum('prompt_tokens');
        $tokensCompletion = (int) $logs->sum('completion_tokens');
        $costEstimateUsd = round(
            ($tokensPrompt / 1000000) * 0.27 + ($tokensCompletion / 1000000) * 1.10,
            4
        );

        return [
            'total_calls' => $logs->count(),
            'success' => $byStatus[AiGenerationLog::STATUS_SUCCESS] ?? 0,
            'failed' => ($byStatus[AiGenerationLog::STATUS_FAILED] ?? 0)
                + ($byStatus[AiGenerationLog::STATUS_INVALID_RESPONSE] ?? 0),
            'tokens_total' => $tokensTotal,
            'tokens_prompt' => $tokensPrompt,
            'tokens_completion' => $tokensCompletion,
            'cost_estimate_usd' => $costEstimateUsd,
            'period' => $start->format('Y-m'),
        ];
    }
}

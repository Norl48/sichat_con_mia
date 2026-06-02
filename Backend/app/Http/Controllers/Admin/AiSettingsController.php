<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiGenerationLog;
use App\Models\AiSetting;
use App\Services\Ai\DeepSeekClient;
use App\Services\Ai\Exceptions\DeepSeekUnavailableException;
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

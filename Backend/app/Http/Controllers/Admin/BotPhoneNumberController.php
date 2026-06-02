<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BotPhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

/**
 * CRUD de numeros de WhatsApp Business (Prompt 10).
 *
 * El access token nunca se devuelve al frontend (solo has_token); se guarda
 * cifrado via BotPhoneNumber::setAccessToken(). Solo un numero puede ser
 * is_primary a la vez.
 */
class BotPhoneNumberController extends Controller
{
    public function index(): JsonResponse
    {
        $numbers = BotPhoneNumber::orderBy('is_primary', 'desc')
            ->orderBy('label')
            ->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'label' => $n->label,
                'display_number' => $n->display_number,
                'phone_number_id' => $n->phone_number_id,
                'whatsapp_business_account_id' => $n->whatsapp_business_account_id,
                'app_id' => $n->app_id,
                'api_version' => $n->api_version,
                'is_active' => $n->is_active,
                'is_primary' => $n->is_primary,
                // El admin ya ve estas credenciales en la pestania Webhook
                // (mismo rol/pantalla): se exponen aqui para poder editarlas
                // precargadas. La UI las enmascara con un boton de ojo.
                'access_token' => $n->getAccessToken(),
                'verify_token' => $n->verify_token,
                'has_token' => !empty($n->access_token_encrypted),
                'has_verify_token' => !empty($n->verify_token),
                'last_message_at' => $n->last_message_at?->toIso8601String(),
                'messages_count' => $n->messages_count,
                'flows_count' => $n->flows()->count(),
            ]);

        return response()->json(['data' => $numbers]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateData($request, null);

        $number = DB::transaction(function () use ($validated) {
            if (!empty($validated['is_primary'])) {
                BotPhoneNumber::where('is_primary', true)->update(['is_primary' => false]);
            }

            $number = new BotPhoneNumber($validated);
            $number->setAccessToken($validated['access_token']);
            $number->save();

            return $number;
        });

        return response()->json(['data' => $number->fresh()], 201);
    }

    public function update(Request $request, BotPhoneNumber $botPhoneNumber): JsonResponse
    {
        $validated = $this->validateData($request, $botPhoneNumber);

        DB::transaction(function () use ($validated, $botPhoneNumber) {
            if (!empty($validated['is_primary'])) {
                BotPhoneNumber::where('is_primary', true)
                    ->where('id', '!=', $botPhoneNumber->id)
                    ->update(['is_primary' => false]);
            }

            $botPhoneNumber->fill($validated);
            if (!empty($validated['access_token'])) {
                $botPhoneNumber->setAccessToken($validated['access_token']);
            }
            $botPhoneNumber->save();
        });

        return response()->json(['data' => $botPhoneNumber->fresh()]);
    }

    public function destroy(BotPhoneNumber $botPhoneNumber): JsonResponse
    {
        if ($botPhoneNumber->flows()->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar: hay flujos asociados a este numero. Reasigna o elimina los flujos primero.',
            ], 422);
        }

        if ($botPhoneNumber->is_primary) {
            $next = BotPhoneNumber::where('id', '!=', $botPhoneNumber->id)
                ->where('is_active', true)
                ->first();
            if ($next) {
                $next->update(['is_primary' => true]);
            }
        }

        $botPhoneNumber->delete();

        return response()->json(['message' => 'Numero eliminado']);
    }

    /**
     * Valida que el token funciona con un GET a la Graph API del numero.
     */
    public function test(BotPhoneNumber $botPhoneNumber): JsonResponse
    {
        $token = $botPhoneNumber->getAccessToken();
        if (empty($token)) {
            return response()->json(['status' => 'error', 'message' => 'Sin token configurado'], 400);
        }

        $url = "https://graph.facebook.com/{$botPhoneNumber->api_version}/{$botPhoneNumber->phone_number_id}";

        try {
            $response = Http::withToken($token)->timeout(15)->get($url);
            if ($response->successful()) {
                $data = $response->json();

                return response()->json([
                    'status' => 'success',
                    'message' => 'Conexion exitosa con Meta',
                    'meta_data' => [
                        'display_phone_number' => $data['display_phone_number'] ?? null,
                        'verified_name' => $data['verified_name'] ?? null,
                        'quality_rating' => $data['quality_rating'] ?? null,
                    ],
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Error de Meta: ' . $response->status() . ' - ' . mb_substr($response->body(), 0, 200),
            ], 400);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Excepcion: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateData(Request $request, ?BotPhoneNumber $current): array
    {
        $isUpdate = $current !== null;

        $validated = $request->validate([
            'label' => 'required|string|max:60',
            'display_number' => 'required|string|max:30',
            'phone_number_id' => [
                'required', 'string', 'max:50',
                Rule::unique('bot_phone_numbers', 'phone_number_id')
                    ->ignore($current?->id),
            ],
            'whatsapp_business_account_id' => 'nullable|string|max:50',
            'app_id' => 'nullable|string|max:50',
            'access_token' => $isUpdate ? 'nullable|string' : 'required|string',
            'verify_token' => 'nullable|string|max:100',
            'api_version' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'is_primary' => 'boolean',
        ]);

        // La columna api_version es NOT NULL con default; nunca persistir null.
        if (empty($validated['api_version'])) {
            unset($validated['api_version']);
        }

        return $validated;
    }
}

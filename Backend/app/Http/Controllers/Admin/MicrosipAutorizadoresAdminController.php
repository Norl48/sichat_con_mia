<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BotPhoneNumber;
use App\Models\Microsip\MicrosipAuthorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

class MicrosipAutorizadoresAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = MicrosipAuthorizer::with(['botPhoneNumber:id,label,display_number', 'groups:id,nombre'])
            ->latest('id');

        if ($q = trim((string) $request->query('q', ''))) {
            $query->buscar($q);
        }

        $page = $query->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'nombre'              => ['required', 'string', 'max:255'],
            'telefono_whatsapp'   => ['required', 'string', 'max:25'],
            'usuario_microsip'    => ['required', 'string', 'max:100'],
            'password_microsip'   => ['required', 'string', 'min:1', 'max:255'],
            'activo'              => ['boolean'],
            'notas'               => ['nullable', 'string', 'max:1000'],
            'plantilla_whatsapp'  => ['nullable', 'string', 'max:100'],
            'bot_phone_number_id' => ['nullable', 'integer', 'exists:bot_phone_numbers,id'],
        ]);

        $autorizador = MicrosipAuthorizer::create([
            'nombre'                      => $request->nombre,
            'telefono_whatsapp'           => $request->telefono_whatsapp,
            'usuario_microsip'            => $request->usuario_microsip,
            'password_microsip_encrypted' => Crypt::encryptString($request->password_microsip),
            'activo'                      => $request->boolean('activo', true),
            'notas'                       => $request->notas,
            'plantilla_whatsapp'          => $request->plantilla_whatsapp ?: null,
            'bot_phone_number_id'         => $request->filled('bot_phone_number_id') ? (int) $request->bot_phone_number_id : null,
        ]);

        $autorizador->load(['botPhoneNumber:id,label,display_number', 'groups:id,nombre']);

        return response()->json(['data' => $autorizador], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $autorizador = MicrosipAuthorizer::findOrFail($id);

        $request->validate([
            'nombre'             => ['required', 'string', 'max:255'],
            'telefono_whatsapp'  => ['required', 'string', 'max:25'],
            'usuario_microsip'   => ['required', 'string', 'max:100'],
            'password_microsip'  => ['nullable', 'string', 'max:255'],
            'activo'             => ['boolean'],
            'notas'              => ['nullable', 'string', 'max:1000'],
            'plantilla_whatsapp' => ['nullable', 'string', 'max:100'],
            'bot_phone_number_id' => ['nullable', 'integer', 'exists:bot_phone_numbers,id'],
        ]);

        $data = [
            'nombre'             => $request->nombre,
            'telefono_whatsapp'  => $request->telefono_whatsapp,
            'usuario_microsip'   => $request->usuario_microsip,
            'activo'             => $request->boolean('activo', true),
            'notas'              => $request->notas,
            'plantilla_whatsapp' => $request->plantilla_whatsapp ?: null,
            'bot_phone_number_id' => $request->filled('bot_phone_number_id') ? (int) $request->bot_phone_number_id : null,
        ];

        if (!empty($request->password_microsip)) {
            $data['password_microsip_encrypted'] = Crypt::encryptString($request->password_microsip);
        }

        $autorizador->update($data);
        $autorizador->load(['botPhoneNumber:id,label,display_number', 'groups:id,nombre']);

        return response()->json(['data' => $autorizador]);
    }

    public function toggle(int $id): JsonResponse
    {
        $autorizador = MicrosipAuthorizer::findOrFail($id);
        $autorizador->update(['activo' => !$autorizador->activo]);

        return response()->json(['data' => $autorizador]);
    }

    public function destroy(int $id): JsonResponse
    {
        $autorizador = MicrosipAuthorizer::findOrFail($id);

        if ($autorizador->tieneSolicitudes()) {
            return response()->json([
                'message' => 'No se puede eliminar: el autorizador tiene solicitudes asociadas.',
            ], 422);
        }

        // Impedir eliminar si es el último autorizador de algún grupo
        foreach ($autorizador->groups as $grupo) {
            if ($grupo->authorizers()->where('activo', true)->where('id', '!=', $id)->count() === 0) {
                return response()->json([
                    'message' => "No se puede eliminar: es el único autorizador activo del grupo \"{$grupo->nombre}\".",
                ], 422);
            }
        }

        $autorizador->groups()->detach();
        $autorizador->delete();

        return response()->json(['message' => 'Autorizador eliminado.']);
    }

    /** GET /admin/microsip-bot-phones — lista de números disponibles para el selector. */
    public function botPhones(): JsonResponse
    {
        $phones = BotPhoneNumber::where('is_active', true)
            ->select('id', 'label', 'display_number', 'is_primary')
            ->orderByDesc('is_primary')
            ->orderBy('label')
            ->get();

        return response()->json(['data' => $phones]);
    }
}

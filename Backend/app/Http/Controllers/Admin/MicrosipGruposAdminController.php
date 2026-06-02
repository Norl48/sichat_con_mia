<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Microsip\MicrosipAuthorizer;
use App\Models\Microsip\MicrosipEquipmentGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MicrosipGruposAdminController extends Controller
{
    // -------------------------------------------------------------------------
    // GET /admin/microsip-grupos
    // -------------------------------------------------------------------------

    public function index(Request $request): JsonResponse
    {
        $query = MicrosipEquipmentGroup::with(['authorizers:id,nombre,activo'])
            ->withCount('equipment')
            ->latest('id');

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where('nombre', 'like', "%{$q}%");
        }

        $page = $query->paginate((int) $request->query('per_page', 50));

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /admin/microsip-grupos
    // -------------------------------------------------------------------------

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre'         => ['required', 'string', 'max:100'],
            'descripcion'    => ['nullable', 'string', 'max:500'],
            'activo'         => ['boolean'],
            'authorizer_ids' => ['required', 'array', 'min:1'],
            'authorizer_ids.*' => ['integer', 'exists:microsip_authorizers,id'],
        ], [
            'authorizer_ids.required' => 'El grupo debe tener al menos un autorizador.',
            'authorizer_ids.min'      => 'El grupo debe tener al menos un autorizador.',
        ]);

        $grupo = MicrosipEquipmentGroup::create([
            'nombre'      => $data['nombre'],
            'descripcion' => $data['descripcion'] ?? null,
            'activo'      => $data['activo'] ?? true,
        ]);

        $grupo->authorizers()->sync($data['authorizer_ids']);

        $grupo->load('authorizers:id,nombre,activo');
        $grupo->loadCount('equipment');

        return response()->json(['data' => $grupo], 201);
    }

    // -------------------------------------------------------------------------
    // PUT /admin/microsip-grupos/{id}
    // -------------------------------------------------------------------------

    public function update(Request $request, int $id): JsonResponse
    {
        $grupo = MicrosipEquipmentGroup::findOrFail($id);

        $data = $request->validate([
            'nombre'         => ['required', 'string', 'max:100'],
            'descripcion'    => ['nullable', 'string', 'max:500'],
            'activo'         => ['boolean'],
            'authorizer_ids' => ['required', 'array', 'min:1'],
            'authorizer_ids.*' => ['integer', 'exists:microsip_authorizers,id'],
        ], [
            'authorizer_ids.required' => 'El grupo debe tener al menos un autorizador.',
            'authorizer_ids.min'      => 'El grupo debe tener al menos un autorizador.',
        ]);

        $grupo->update([
            'nombre'      => $data['nombre'],
            'descripcion' => $data['descripcion'] ?? null,
            'activo'      => $data['activo'] ?? $grupo->activo,
        ]);

        $grupo->authorizers()->sync($data['authorizer_ids']);

        $grupo->load('authorizers:id,nombre,activo');
        $grupo->loadCount('equipment');

        return response()->json(['data' => $grupo]);
    }

    // -------------------------------------------------------------------------
    // PATCH /admin/microsip-grupos/{id}/toggle
    // -------------------------------------------------------------------------

    public function toggle(int $id): JsonResponse
    {
        $grupo = MicrosipEquipmentGroup::findOrFail($id);
        $grupo->update(['activo' => !$grupo->activo]);

        return response()->json(['data' => $grupo]);
    }

    // -------------------------------------------------------------------------
    // DELETE /admin/microsip-grupos/{id}
    // -------------------------------------------------------------------------

    public function destroy(int $id): JsonResponse
    {
        $grupo = MicrosipEquipmentGroup::findOrFail($id);

        if ($grupo->tieneEquipos()) {
            return response()->json([
                'message' => 'No se puede eliminar: el grupo tiene equipos asignados. Mueve o elimina los equipos primero.',
            ], 422);
        }

        $grupo->authorizers()->detach();
        $grupo->delete();

        return response()->json(['message' => 'Grupo eliminado.']);
    }

    // -------------------------------------------------------------------------
    // GET /admin/microsip-grupos/autorizadores-disponibles
    // Devuelve todos los autorizadores activos para el selector del formulario.
    // -------------------------------------------------------------------------

    public function autorizadoresDisponibles(): JsonResponse
    {
        $autorizadores = MicrosipAuthorizer::activos()
            ->select('id', 'nombre', 'telefono_whatsapp')
            ->orderBy('nombre')
            ->get();

        return response()->json(['data' => $autorizadores]);
    }
}

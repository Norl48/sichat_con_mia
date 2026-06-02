<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Microsip\MicrosipEquipment;
use App\Models\Microsip\MicrosipEquipmentGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MicrosipEquiposAdminController extends Controller
{
    // -------------------------------------------------------------------------
    // GET /admin/microsip-equipos
    // -------------------------------------------------------------------------

    public function index(Request $request): JsonResponse
    {
        $query = MicrosipEquipment::with('group:id,nombre')
            ->latest('id');

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($q) {
                $sub->where('nombre', 'like', "%{$q}%")
                    ->orWhere('hostname', 'like', "%{$q}%");
            });
        }

        if ($groupId = $request->query('group_id')) {
            $query->where('group_id', (int) $groupId);
        }

        $page = $query->paginate((int) $request->query('per_page', 50));

        // Incluir lista de grupos para el selector del formulario
        $grupos = MicrosipEquipmentGroup::activos()
            ->select('id', 'nombre')
            ->orderBy('nombre')
            ->get();

        return response()->json([
            'data'   => $page->items(),
            'grupos' => $grupos,
            'meta'   => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /admin/microsip-equipos
    // -------------------------------------------------------------------------

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre'   => ['required', 'string', 'max:150'],
            'hostname' => ['required', 'string', 'max:150', 'unique:microsip_equipment,hostname'],
            'group_id' => ['required', 'integer', 'exists:microsip_equipment_groups,id'],
            'activo'   => ['boolean'],
            'notas'    => ['nullable', 'string', 'max:500'],
        ], [
            'hostname.unique'   => 'Ya existe un equipo con ese hostname.',
            'group_id.required' => 'El equipo debe pertenecer a un grupo.',
            'group_id.exists'   => 'El grupo seleccionado no existe.',
        ]);

        $equipo = MicrosipEquipment::create([
            'nombre'   => $data['nombre'],
            'hostname' => $data['hostname'],
            'group_id' => $data['group_id'],
            'activo'   => $data['activo'] ?? true,
            'notas'    => $data['notas'] ?? null,
        ]);

        $equipo->load('group:id,nombre');

        return response()->json(['data' => $equipo], 201);
    }

    // -------------------------------------------------------------------------
    // PUT /admin/microsip-equipos/{id}
    // -------------------------------------------------------------------------

    public function update(Request $request, int $id): JsonResponse
    {
        $equipo = MicrosipEquipment::findOrFail($id);

        $data = $request->validate([
            'nombre'   => ['required', 'string', 'max:150'],
            'hostname' => ['required', 'string', 'max:150', Rule::unique('microsip_equipment', 'hostname')->ignore($id)],
            'group_id' => ['required', 'integer', 'exists:microsip_equipment_groups,id'],
            'activo'   => ['boolean'],
            'notas'    => ['nullable', 'string', 'max:500'],
        ], [
            'hostname.unique'   => 'Ya existe otro equipo con ese hostname.',
            'group_id.required' => 'El equipo debe pertenecer a un grupo.',
        ]);

        $equipo->update([
            'nombre'   => $data['nombre'],
            'hostname' => $data['hostname'],
            'group_id' => $data['group_id'],
            'activo'   => $data['activo'] ?? $equipo->activo,
            'notas'    => $data['notas'] ?? null,
        ]);

        $equipo->load('group:id,nombre');

        return response()->json(['data' => $equipo]);
    }

    // -------------------------------------------------------------------------
    // PATCH /admin/microsip-equipos/{id}/toggle
    // -------------------------------------------------------------------------

    public function toggle(int $id): JsonResponse
    {
        $equipo = MicrosipEquipment::findOrFail($id);
        $equipo->update(['activo' => !$equipo->activo]);

        return response()->json(['data' => $equipo]);
    }

    // -------------------------------------------------------------------------
    // DELETE /admin/microsip-equipos/{id}
    // -------------------------------------------------------------------------

    public function destroy(int $id): JsonResponse
    {
        $equipo = MicrosipEquipment::findOrFail($id);
        $equipo->delete();

        return response()->json(['message' => 'Equipo eliminado.']);
    }

    // -------------------------------------------------------------------------
    // PATCH /admin/microsip-equipos/{id}/desasignar
    // El admin fuerza la desasignación desde el panel (ej: si la máquina C# murió).
    // -------------------------------------------------------------------------

    public function desasignar(int $id): JsonResponse
    {
        $equipo = MicrosipEquipment::findOrFail($id);
        $equipo->update(['assigned' => false]);

        return response()->json(['data' => $equipo, 'message' => 'Equipo desasignado.']);
    }
}

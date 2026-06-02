<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Microsip\MicrosipAuthorizationRequest;
use App\Models\Microsip\MicrosipAuthorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MicrosipBitacoraAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = MicrosipAuthorizationRequest::query()
            ->with('authorizer:id,nombre')
            ->latest('fecha_solicitud');

        if ($desde = $request->query('desde')) {
            $query->whereDate('fecha_solicitud', '>=', $desde);
        }
        if ($hasta = $request->query('hasta')) {
            $query->whereDate('fecha_solicitud', '<=', $hasta);
        }
        if ($estatus = $request->query('estatus')) {
            $query->where('estatus', $estatus);
        }
        if ($equipo = trim((string) $request->query('equipo', ''))) {
            $query->where('equipo', 'like', "%{$equipo}%");
        }
        if ($usuario = trim((string) $request->query('usuario_windows', ''))) {
            $query->where('usuario_windows', 'like', "%{$usuario}%");
        }
        if ($authorizerId = $request->query('authorizer_id')) {
            $query->where('authorizer_id', $authorizerId);
        }

        $page = $query->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
            'autorizadores' => MicrosipAuthorizer::orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $solicitud = MicrosipAuthorizationRequest::with('authorizer:id,nombre,usuario_microsip')
            ->findOrFail($id);

        $screenshotUrl = null;
        if ($solicitud->screenshot_path) {
            $screenshotUrl = Storage::disk('public')->url($solicitud->screenshot_path);
        }

        return response()->json([
            'data'          => $solicitud,
            'screenshot_url' => $screenshotUrl,
        ]);
    }
}

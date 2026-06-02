<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Microsip\MicrosipAuthorizationRequest;
use App\Models\Microsip\MicrosipAuthorizer;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MicrosipAuthorizationBitacoraController extends Controller
{
    public function index(Request $request): View
    {
        $query = MicrosipAuthorizationRequest::query()
            ->with('authorizer')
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
        if ($authorizer_id = $request->query('authorizer_id')) {
            $query->where('authorizer_id', $authorizer_id);
        }

        $solicitudes  = $query->paginate(20)->withQueryString();
        $authorizers  = MicrosipAuthorizer::orderBy('nombre')->get(['id', 'nombre']);
        $estatuses    = MicrosipAuthorizationRequest::ESTATUSES;

        return view('microsip_auth.authorizations.index', compact(
            'solicitudes',
            'authorizers',
            'estatuses'
        ));
    }

    public function show(MicrosipAuthorizationRequest $authorization): View
    {
        $authorization->load('authorizer');

        return view('microsip_auth.authorizations.show', compact('authorization'));
    }
}

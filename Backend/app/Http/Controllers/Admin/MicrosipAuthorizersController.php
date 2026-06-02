<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMicrosipAuthorizerRequest;
use App\Http\Requests\UpdateMicrosipAuthorizerRequest;
use App\Models\Microsip\MicrosipAuthorizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class MicrosipAuthorizersController extends Controller
{
    public function index(Request $request): View
    {
        $query = MicrosipAuthorizer::query()->latest('id');

        if ($q = trim((string) $request->query('q', ''))) {
            $query->buscar($q);
        }

        $authorizers = $query->paginate(15)->withQueryString();

        return view('microsip_auth.authorizers.index', compact('authorizers'));
    }

    public function create(): View
    {
        return view('microsip_auth.authorizers.create');
    }

    public function store(StoreMicrosipAuthorizerRequest $request): RedirectResponse
    {
        MicrosipAuthorizer::create([
            'nombre'                      => $request->nombre,
            'telefono_whatsapp'           => $request->telefono_whatsapp,
            'usuario_microsip'            => $request->usuario_microsip,
            'password_microsip_encrypted' => Crypt::encryptString($request->password_microsip),
            'activo'                      => $request->boolean('activo', true),
            'notas'                       => $request->notas,
        ]);

        return redirect()
            ->route('microsip.authorizers.index')
            ->with('success', 'Autorizador creado correctamente.');
    }

    public function edit(MicrosipAuthorizer $authorizer): View
    {
        return view('microsip_auth.authorizers.edit', compact('authorizer'));
    }

    public function update(UpdateMicrosipAuthorizerRequest $request, MicrosipAuthorizer $authorizer): RedirectResponse
    {
        $data = [
            'nombre'            => $request->nombre,
            'telefono_whatsapp' => $request->telefono_whatsapp,
            'usuario_microsip'  => $request->usuario_microsip,
            'activo'            => $request->boolean('activo', true),
            'notas'             => $request->notas,
        ];

        // Solo cifrar y reemplazar si viene una contraseña nueva
        if (!empty($request->password_microsip)) {
            $data['password_microsip_encrypted'] = Crypt::encryptString($request->password_microsip);
        }

        $authorizer->update($data);

        return redirect()
            ->route('microsip.authorizers.index')
            ->with('success', 'Autorizador actualizado correctamente.');
    }

    public function toggleActivo(MicrosipAuthorizer $authorizer): RedirectResponse
    {
        $authorizer->update(['activo' => !$authorizer->activo]);

        $estado = $authorizer->activo ? 'activado' : 'desactivado';

        return back()->with('success', "Autorizador {$estado} correctamente.");
    }

    public function destroy(MicrosipAuthorizer $authorizer): RedirectResponse
    {
        if ($authorizer->tieneSolicitudes()) {
            return back()->with('error', 'No se puede eliminar: el autorizador tiene solicitudes asociadas.');
        }

        $authorizer->delete();

        return redirect()
            ->route('microsip.authorizers.index')
            ->with('success', 'Autorizador eliminado correctamente.');
    }
}

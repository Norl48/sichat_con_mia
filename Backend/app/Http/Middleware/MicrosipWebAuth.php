<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Helpers\JwtHandler;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class MicrosipWebAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');

        // Si viene el token del panel Vue en el query param _t, validarlo y
        // establecer la sesión web automáticamente — sin segundo login.
        $rawToken = $request->query('_t');
        \Log::debug('MicrosipWebAuth', [
            'url'         => $request->url(),
            'session_ok'  => $guard->check(),
            'has_t_param' => !empty($rawToken),
        ]);

        if (!$guard->check() && $token = $rawToken) {
            if ($this->loginConToken($token, $guard)) {
                $request->session()->regenerate();
                // Redirigir a la misma URL sin el token en la barra de dirección
                return redirect($request->url());
            }
        }

        if (!$guard->check()) {
            return redirect()->route('microsip.login');
        }

        /** @var \App\Models\User $user */
        $user = $guard->user();

        if (!$user->canAccessMicrosipAutorizaciones()) {
            abort(403, 'No tienes permiso para acceder al módulo de autorizaciones Microsip.');
        }

        return $next($request);
    }

    /**
     * Valida el JWT del panel Vue y autentica al usuario en el guard web.
     * Usa el mismo JwtHandler e isAdmin que el middleware IsAuth de la API.
     */
    private function loginConToken(string $token, StatefulGuard $guard): bool
    {
        $jwt = JwtHandler::decodeToken($token);

        \Log::debug('MicrosipWebAuth.loginConToken', [
            'token_len'  => strlen($token),
            'jwt_invalid' => isset($jwt->invalid),
            'jwt_expired' => isset($jwt->expired),
            'jwt_id'     => $jwt->id ?? null,
            'jwt_exp'    => $jwt->exp ?? null,
            'now'        => time(),
        ]);

        if (isset($jwt->invalid) || isset($jwt->expired)) {
            return false;
        }

        if (!isset($jwt->exp) || $jwt->exp <= time()) {
            return false;
        }

        $user = User::query()
            ->where('id', $jwt->id)
            ->where('remember_token', $token)
            ->first();

        \Log::debug('MicrosipWebAuth.loginConToken.user', [
            'found' => $user !== null,
            'user_id' => $user?->id,
        ]);

        if (!$user) {
            return false;
        }

        $guard->login($user, remember: true);

        return true;
    }
}

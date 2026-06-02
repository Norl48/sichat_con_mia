<?php

namespace App\Http\Middleware;

use Closure;
use stdClass;
use App\Models\User;
use App\Models\Usuarios;
use App\Models\AdminUser;
use Illuminate\Http\Request;
use App\Http\Helpers\JwtHandler;
use App\Http\Helpers\ApiResponse;
use Symfony\Component\HttpFoundation\Response;

class IsAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {

        $header = $request->header('API-KEY');

        if (!isset($header))//se revisa que contenga informacion
            return ApiResponse::response('NO API KEY', code: 401);

        $jwt = JwtHandler::decodeToken($header);//decodificamos el token

        if (isset($jwt->invalid))//se comprueba la validacion el token
            return ApiResponse::response('Tokenn invalido', code: 401);

        if (isset($jwt->expired))//se comprueba la expiracion
            return ApiResponse::response('La session ha expirado', code: 401);

        $jwt->token = $header;

        if (!isset($jwt->exp))
            return ApiResponse::response('Token invalido', code: 401);

        if ($jwt->exp <= time())//se comprueba la expiracion
            return ApiResponse::response('La session ha expirado', code: 401);

        // Comprobamos que el token sea el mismo que el de la
        // base de datos
        $result = false;

        $result = $this->validateUser($jwt);

        if ($result)
            return ApiResponse::response('Error con el token', code: 400);

        return $next($request);
    }
    public function validateUser(stdClass $jwt) : bool
    {
        //se pide a la base de datos el token relacionado al id proveniente del decode token
        $user = User::query()->where('id', $jwt->id)->first();

        if (!isset($user))
            return false;

        if ($jwt->token !== $user->token)
            return false;

        return true;
    }
}

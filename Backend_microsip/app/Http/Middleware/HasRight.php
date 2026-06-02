<?php

namespace App\Http\Middleware;

use App\Models\Permisos;
use App\Models\Permissions;
use App\Models\Roles;
use Closure;
use App\Models\Rol;
use Illuminate\Http\Request;
use App\Http\Helpers\JwtHandler;
use App\Http\Helpers\ApiResponse;
use App\Http\Helpers\PermissionHelper;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class HasRight
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$permissions): Response
{

    // $permissions = explode(',', $permissions[0]);


    $header = $request->header('API-KEY');
    if (!isset($header))
        return ApiResponse::response('NO AUTH', code: 401);

    $jwt = JwtHandler::decodeToken($header);

    if (!isset($jwt->rol_id))
        return ApiResponse::response('NO AUTH', code: 401);
    $rol = Roles::query()->where('id', $jwt->rol_id)->first();

    $allow = PermissionHelper::hasRight($rol, $permissions);

    if (!$allow) {
        $permiso = Permissions::find($permissions[0]);
        return ApiResponse::response(
            'No autorizado',
            "Necesitas el permiso ".$permiso->text_user,
            $permissions,
            code: 401
              //'No autorizado, requiere el permiso ' . $permiso->nombre . ' de la categoria ' . $permiso->text_user,
        );
    }

    return $next($request);
}


}

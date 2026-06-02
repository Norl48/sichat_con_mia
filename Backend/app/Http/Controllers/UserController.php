<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\Rol;
use App\Models\User;
use App\Models\Empleado;
use Illuminate\Http\Request;
use App\Models\RolHasPermission;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use App\Models\Empleado_datos_Adicionales;
//se maneja el crud de los admin y consultores

class UserController extends Controller
{
    /**
     * Admin principal del sistema: siempre debe existir, no se puede eliminar,
     * desactivar ni degradar. Solo se le puede cambiar la contrasena.
     */
    private const ADMIN_PROTEGIDO_ID = 1;

    private function esAdminProtegido($id): bool
    {
        return (int) $id === self::ADMIN_PROTEGIDO_ID;
    }

    public function post(Request $request)
    {
        try {
            $json = json_decode($request->getContent());

            if (empty($json)) {
                return ApiResponse::response('Invalid json', code: 400);
            }

            // Validación de los campos necesarios
            $validator = Validator::make((array) $json, [
                'name' => 'required|string|max:24',
                'pass' => 'required|string',
                'email' => 'required|string|unique:users,email',
                'descripcion' => 'nullable|string|max:72',
                'permiso' => 'nullable|string|in:TODO,NOMBRE,CELULAR,NADA',
                'estatus' => 'required|bool',
                'isAdmin' => 'required|bool'
            ]);


            if ($validator->fails()) {
                return ApiResponse::response('Error en los datos proporcionados', $validator->errors()->first(), code: 400);
            }


            $existingUser = User::where('name', $json->name)->first();

            if ($existingUser && (!isset($json->id) || $existingUser->id != $json->id)) {
                return ApiResponse::response(status: 'error', message: 'El nombre ya está en uso. Por favor, elige otro nombre.', code: 400);
            }
            $rol = 'CONSULTOR';
            if ($json->isAdmin) {
                $rol = 'ADMIN';
                $json->permiso = 'TODO';
            }

            $userData = [
                'name' => $json->name,
                'email' => $json->email,
                'password' => bcrypt($json->pass),
                'rol' => $rol,
                'descrilpcion' => isset($json->descripcion) ? $json->descripcion : null,
                'permiso' => isset($json->permiso) ? $json->permiso : null,
                'estatus' => $json->estatus,
            ];

            // Insertar en la base de datos
            $user = User::create($userData);

            if (!isset($user)) {
                return ApiResponse::response('Error en los datos proporcionados', code: 400);
            }

            return ApiResponse::response('Success', 'OK', $user);
        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }
    }
    public function put(Request $request)
    {
        try {
            $json = json_decode($request->getContent());

            if (empty($json)) {
                return ApiResponse::response('Invalid JSON', code: 400);
            }

            // Mensajes personalizados para errores de validación
            $messages = [
                'name.unique' => 'El nombre ya está en uso. Por favor, elige otro nombre.',
            ];

            // Validación de los campos necesarios
            $validator = Validator::make((array) $json, [
                'id' => 'required|integer|exists:users,id',
                'name' => 'required|string|max:24|unique:users,name,' . $json->id,
                'pass' => 'nullable|string', // La contraseña es opcional
                'email' => 'required|string|unique:users,email,' . $json->id,
                'descripcion' => 'nullable|string|max:72',
                'permiso' => 'nullable|string|in:TODO,NOMBRE,CELULAR,NADA',
                'estatus' => 'required|boolean',
                'isAdmin' => 'required|boolean',
                'vendedor_microsip_id' => 'nullable|integer|min:1',
            ], $messages);

            if ($validator->fails()) {
                return ApiResponse::response('Error en los datos proporcionados', $validator->errors()->first(), code: 400);
            }

            // Verificar si el usuario existe
            $user = User::find($json->id);
            if (!$user) {
                return ApiResponse::response('Usuario no encontrado', code: 404);
            }

            // Admin protegido (ID 1): solo se permite cambiar la contrasena.
            // El resto de campos (nombre, correo, rol, estatus, permiso) se
            // dejan intactos para que siempre siga presente como ADMIN activo.
            if ($this->esAdminProtegido($user->id)) {
                if (!empty($json->pass)) {
                    $user->password = bcrypt($json->pass);
                    $user->save();
                }
                return ApiResponse::response('Success', 'Solo se actualizo la contrasena del administrador.', $user);
            }

            // Asignar los datos a actualizar
            $user->name = $json->name;
            $user->email = $json->email;
            if (!empty($json->pass)) {
                $user->password = bcrypt($json->pass); // Actualizar si se proporciona nueva contraseña
            }
            $user->rol = $json->isAdmin ? 'ADMIN' : 'CONSULTOR';
            $user->descripcion = $json->descripcion;
            $user->permiso = $json->permiso;
            $user->estatus = $json->estatus;
            $user->vendedor_microsip_id = isset($json->vendedor_microsip_id) && is_numeric($json->vendedor_microsip_id)
                ? (int) $json->vendedor_microsip_id
                : null;

            // Guardar cambios
            $user->save();

            return ApiResponse::response('Usuario actualizado correctamente', 'OK', $user);
        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }
    }
    public function getByConsul($id)
    {
        try {
            $user = User::findOrFail($id);
            $userdata = (object) [
                'name' => $user->name,
                'email' => $user->email,
            ];
            return ApiResponse::response(data: $userdata, message: 'OK');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {

            return ApiResponse::response('error', 'No se encontró la informacion del consultor', [], 404);

        } catch (Exception $e) {
            \Log::debug(json_encode($e->getMessage()));
            return ApiResponse::response('error', $e->getMessage(), [], 500);
        }
    }
    public function editarUsuario(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|Unique:users,name,' . $id,
                'email' => 'required|email|unique:users,email,' . $id,
                'pass' => 'nullable|string|max:100',
                'passConfirm' => 'nullable|string|max:100'
            ]);

            if ($validator->fails()) {
                return ApiResponse::response('Error', $validator->errors()->first(), $validator->errors(), 400);
            }

            $user = User::findOrFail($id);

            // Admin protegido (ID 1): solo contrasena; no se cambia nombre/correo.
            $esAdminProtegido = $this->esAdminProtegido($user->id);
            if (!$esAdminProtegido) {
                $user->name = $request->name;
                $user->email = $request->email;
            }
            if (!empty($request->pass)) {
                if ($request->pass != $request->passConfirm) {
                    return ApiResponse::response('error', 'La confirmacion de la constraseña no es igual a la contraseña', [], 400);
                } else {
                    $user->password = bcrypt($request->pass);
                }
            }
            $user->save();
            return ApiResponse::response(data: $user, message: 'Consultor modificado correctamente');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {

            return ApiResponse::response('error', 'No se encontró la informacion del consultor', [], 404);

        } catch (Exception $e) {
            \Log::debug(json_encode($e->getMessage()));
            return ApiResponse::response('error', $e->getMessage(), [], 500);
        }
    }
    public function delete($id_usuario)
    {
        try {

            // El parametro de ruta llega como string; comparar por valor entero.
            if ($this->esAdminProtegido($id_usuario)) {
                return ApiResponse::response('Error', 'El administrador principal no puede ser eliminado.', [], 400);
            }

            // Verificar si el usuario existe
            $user = User::find($id_usuario);

            if (!$user) {

                return ApiResponse::response(status: 'error', message: 'Usuario no encontrado', code: 404);
            }

            $user->estatus = 0;
            $user->save();

            return ApiResponse::response('Success', 'Usuario dado de baja correctamente', [], 200);
        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }
    }
    public function getConsultores()
    {
        try {
            // Obtener los usuarios junto con el nombre de su rol asociado
            $users = User::select('users.id', 'users.name', 'users.email', 'users.descripcion', 'users.permiso', 'users.estatus', 'users.rol')
                ->where('users.rol', 'CONSULTOR')
                ->get();
        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }

        return ApiResponse::response('Success', 'OK', $users);
    }
    public function getAdministradores()
    {
        try {
            // Obtener los usuarios junto con el nombre de su rol asociado
            $users = User::select('users.id', 'users.name', 'users.email', 'users.descripcion', 'users.permiso', 'users.estatus', 'users.rol')
                ->where('users.rol', 'ADMIN')
                ->get();
        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }

        return ApiResponse::response('Success', 'OK', $users);
    }
    public function toggleStatusUser(Request $request)
    {
        try {
            $json = json_decode($request->getContent());

            if (empty($json) || !isset($json->id)) {
                return ApiResponse::response(message: 'Invalid JSON', code: 400);
            }

            $user = User::find($json->id);
            if (!$user) {
                return ApiResponse::response(status: 'error', message: 'Usuario no encontrado', code: 404);
            }

            // El admin protegido (ID 1) no puede desactivarse: siempre activo.
            if ($this->esAdminProtegido($user->id)) {
                return ApiResponse::response('Error', 'El administrador principal no puede ser desactivado.', [], 400);
            }

            $user->estatus = !$user->estatus;
            $user->save();

            $message = $user->estatus ? 'Usuario activado correctamente' : 'Usuario desactivado correctamente';

            return ApiResponse::response('Success', $message, $user);
        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }
    }

}


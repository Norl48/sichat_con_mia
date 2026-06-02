<?php

namespace App\Http\Helpers;

use App\Models\RolesHasPermissions;
use Illuminate\Support\Facades\Log;


final class PermissionHelper
{
    // ADMIN
// ADMIN
    const ADMIN = 1;
    // Usuarios
    const GET_USUARIOS = 2;
    const CREATE_USUARIOS = 3;
    const UPDATE_USUARIOS = 4;
    const DELETE_USUARIOS = 5;
    const GET_ROLES = 6;
    const CREATE_ROLES = 7;
    const UPDATE_ROLES = 8;
    const DELETE_ROLES = 9;
    const GET_MAQUINAS = 10;
    const CREATE_MAQUINAS = 11;
    const UPDATE_MAQUINAS = 12;
    const DELETE_MAQUINAS = 13;
    const GET_OPERADORES = 14;
    const CREATE_OPERADORES = 15;
    const UPDATE_OPERADORES = 16;
    const DELETE_OPERADORES = 17;
    const GET_CLIENTES = 18;
    const CREATE_CLIENTES = 19;
    const UPDATE_CLIENTES = 20;
    const DELETE_CLIENTES = 21;
    const GET_PROCESOS = 22;
    const CREATE_PROCESOS = 23;
    const UPDATE_PROCESOS = 24;
    const DELETE_PROCESOS = 25;
    const GET_PROYECTOS = 26;
    const CREATE_PROYECTOS = 27;
    const UPDATE_PROYECTOS = 28;
    const DELETE_PROYECTOS = 29;
    const GET_PUESTOS = 30;
    const CREATE_PUESTOS = 31;
    const UPDATE_PUESTOS = 32;
    const DELETE_PUESTOS = 33;
    const VISTA_ADMIN = 34;
    const GET_PRODUCTOS = 35;
    const CREATE_PRODUCTOS = 36;
    const UPDATE_PRODUCTOS = 37;
    const DELETE_PRODUCTOS = 38;
    const PAUSE_PROYECTOS = 39;



    public static function hasRight(mixed $rol, array $rights = []): bool
{
    // Verifica si el rol no está definido o si no se proporcionaron derechos, en cuyo caso, devuelve falso
    if (!isset($rol) || empty($rights)) {
        return false;
    }

    // Obtiene todos los derechos asociados al rol desde la tabla de relación RolHasPermission
    $rights_role = RolesHasPermissions::query()->where('id_rol', $rol->id)->pluck('id_permiso')->toArray();
    // Verifica si el usuario tiene al menos uno de los permisos proporcionados o si es administrador
    foreach ($rights as $right) {
        if (in_array($right, $rights_role) || in_array(PermissionHelper::ADMIN, $rights_role)) {
            return true;
        }
    }

    // Si no tiene ninguno de los permisos requeridos, devuelve falso
    return false;
}




}

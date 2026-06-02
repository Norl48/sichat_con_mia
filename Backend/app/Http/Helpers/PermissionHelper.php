<?php

namespace App\Http\Helpers;

use App\Models\RolHasPermission;


final class PermissionHelper
{
   // ADMIN
// ADMIN
const ADMIN = 1;

// ENVIOS
const GET_ENVIOS = 2;
const POST_ENVIOS = 3;
const PUT_ENVIOS = 4;
const DELETE_CAJAS_ARTICULOS = 5;

// AGENCIAS
const GET_AGENCIAS = 6;
const POST_AGENCIAS = 7;
const PUT_AGENCIAS = 8;
const DELETE_AGENCIAS = 9;

// CLIENTES
const GET_CLIENTES = 10;
const POST_CLIENTES = 11;
const PUT_CLIENTES = 12;
const DELETE_CLIENTES = 13;

// ARTICULOS
const GET_ARTICULOS = 14;
const POST_ARTICULOS = 15;
const PUT_ARTICULOS = 16;
const DELETE_ARTICULOS = 17;

// MAQUINAS
const GET_MAQUINAS = 18;
const POST_MAQUINAS = 19;
const PUT_MAQUINAS = 20;
const DELETE_MAQUINAS = 21;

// PROYECTOS
const GET_PROYECTOS = 22;
const POST_PROYECTOS = 23;
const PUT_PROYECTOS = 24;
const DELETE_PROYECTOS = 25;

// MONEDAS
const GET_MONEDAS = 26;
const POST_MONEDAS = 27;
const PUT_MONEDAS = 28;
const DELETE_MONEDAS = 29;

// PUESTOS
const GET_PUESTOS = 30;
const POST_PUESTOS = 31;
const PUT_PUESTOS = 32;
const DELETE_PUESTOS = 33;

// UBICACIONES
const GET_UBICACIONES = 34;
const POST_UBICACIONES = 35;
const PUT_UBICACIONES = 36;
const DELETE_UBICACIONES = 37;

// DEPARTAMENTOS
const GET_DEPARTAMENTOS = 38;
const POST_DEPARTAMENTOS = 39;
const PUT_DEPARTAMENTOS = 40;
const DELETE_DEPARTAMENTOS = 41;

// CONTRATOS
const GET_CONTRATOS = 42;
const POST_CONTRATOS = 43;
const PUT_CONTRATOS = 44;
const DELETE_CONTRATOS = 45;

// JORNADAS
const GET_JORNADAS = 46;
const POST_JORNADAS = 47;
const PUT_JORNADAS = 48;
const DELETE_JORNADAS = 49;

// AGENTE_ADUANAL
const GET_AGENTE_ADUANAL = 50;
const POST_AGENTE_ADUANAL = 51;
const PUT_AGENTE_ADUANAL = 52;
const DELETE_AGENTE_ADUANAL = 53;

// ENVIOS FUNCIONALIDADES
const EMPAQUETAR = 54;
const APLICAR = 55;
//ARANCELES
const GET_ARANCELES = 56;
const POST_ARANCELES = 57;
const PUT_ARANCELES = 58;
const DELETE_ARANCELES = 59;
//EMPLEADOS
const GET_EMPLEADOS = 60;
const PUT_EMPLEADOS = 61;
const ALTA_BAJA_EMPLEADOS = 62;
const POST_EMPLEADOS = 63;
const SUPERVISOR = 69;//permite ver el contacto, descargar visa y pasaporte
const INFORMACION_CONFIDENCIAL = 0;//este permiso permite ver la nomina en la vista de empleados
//INCOTERMS
const GET_INCOTERMS = 64;
const POST_INCOTERMS = 65;
const PUT_INCOTERMS = 66;
const DELETE_INCOTERMS = 67;

    public static function hasRight(mixed $rol, int $right = -1): bool
    {
        // Verifica si el rol no está definido o si el derecho es -1, en cuyo caso, devuelve falso
        if (!isset($rol) || $right == -1)
            return false;

        // Obtiene todos los derechos asociados al rol desde la tabla de relación RolHasPermission
        $rights_role = RolHasPermission::query()->where('rol_id', $rol->id)->get();

        // Crea un array para almacenar los derechos
        $rights = [];

        // Itera sobre los derechos obtenidos y los agrega al array
        foreach ($rights_role as $right_to_get) {
            array_push($rights, $right_to_get->permiso_id);
        }

        // Verifica si el derecho solicitado está en la lista de derechos o si el usuario tiene el permiso de administrador
        if (!in_array($right, $rights) && !in_array(PermissionHelper::ADMIN, $rights))
            return false;

        // Devuelve verdadero si el usuario tiene el derecho solicitado o es un administrador
        return true;

    }


}

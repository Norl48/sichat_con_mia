<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupContact;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Log;

class GruposController extends Controller
{
    // Obtener todos los grupos
    public function index()
    {
        $grupos = Group::all();
        return ApiResponse::response('success', 'Grupos obtenidos exitosamente', $grupos, 200);
    }

    // Obtener un grupo por ID
    public function show($id)
    {
        $grupo = Group::find($id);

        if (!$grupo) {
            return ApiResponse::response('error', 'Grupo no encontrado', [], 404);
        }

        return ApiResponse::response('success', 'Grupo obtenido exitosamente', $grupo, 200);
    }

    // Crear un nuevo grupo
    public function store(Request $request)
    {
        // Validar los datos de entrada
        $validatedData = $request->validate([
            'name' => 'required|string|max:191',
        ]);


        // Crear el grupo
        $grupo = Group::create([
            'name' => $validatedData['name'],
        ]);

        return ApiResponse::response('success', 'Grupo creado exitosamente', $grupo, 201);
    }

    // Actualizar un grupo
    public function update(Request $request, $id)
    {
        // Validar los datos de entrada
        $validatedData = $request->validate([
            'name' => 'required|string|max:191',
        ]);

        // Obtener el grupo
        $grupo = Group::find($id);

        if (!$grupo) {
            return ApiResponse::response('error', 'Grupo no encontrado', [], 404);
        }

        // Actualizar el nombre del grupo
        $grupo->name = $validatedData['name'];
        $grupo->save();

        return ApiResponse::response('success', 'Grupo actualizado exitosamente', $grupo, 200);
    }

    // Eliminar un grupo (soft delete)
    public function destroy($id)
    {

        $grupo = Group::find($id);

        if (!$grupo) {
            return ApiResponse::response('error', 'Grupo no encontrado', [], 404);
        }
        if ($grupo->id == 1) {
            return ApiResponse::response('error', 'El grupo no puede ser eliminado', [], 400);
        }

       
        $contactGroup = GroupContact::where('group_id', $grupo->id)->exists();

        if ($contactGroup) {
            
            return ApiResponse::response('error', 'El grupo está en uso por uno o más contactos', [], 400);
        }

        
        $grupo->delete();

        return ApiResponse::response('success', 'Grupo eliminado exitosamente', [], 200);
    }

    public function obtenerContactosPorGrupo($id)
    {
        $grupo = Group::with('contacts')->find($id);

        if (!$grupo) {
            return ApiResponse::response('error', 'Grupo no encontrado', [], 404);
        }

        return ApiResponse::response('success', 'Contactos obtenidos exitosamente', $grupo->contacts, 200);
    }
}



<?php

namespace App\Imports;

use App\Models\Group;
use App\Models\Contact;
use App\Models\GroupContact;
use Maatwebsite\Excel\Concerns\ToModel;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ContactsImport implements ToModel, WithHeadingRow
{
    public $errors = [];

    public function model(array $row)
    {
        // Limpia el número de teléfono: elimina cualquier carácter que no sea un dígito
        if (!empty($row['telefono'])) {
            $row['telefono'] = preg_replace('/\D/', '', $row['telefono']);
        }

        $validator = Validator::make($row, [
            'nombre' => [
                'required',
                'string',
                'max:255',
            ],
            'telefono' => [
                'required',
                'string',
                'regex:/^[0-9]{10}$/', // Validación de 10 dígitos
                function ($attribute, $value, $fail) use ($row) {
                    // Comprobar si existe un contacto con el mismo nombre y teléfono
                    $existingContact = Contact::where('name', $row['nombre'])
                        ->where('phone', '521' . $value)
                        ->whereNull('deleted_at')
                        ->first();

                    if ($existingContact) {
                        // Si el contacto existe con el mismo nombre y teléfono, pasa la validación
                        return;
                    }

                    // Si existe un contacto con el mismo nombre pero diferente teléfono, falla
                    $duplicateName = Contact::where('name', $row['nombre'])
                        ->whereNull('deleted_at')
                        ->first();

                    if ($duplicateName) {
                        $fail('El nombre ya está en uso con un número de teléfono diferente.');
                    }
                },
            ],
        ], [
            'nombre.required' => 'El nombre es obligatorio.',
            'telefono.regex' => 'El teléfono debe tener 10 dígitos.',
        ]);

        // Si la validación falla, registrar los errores y omitir la fila
        if ($validator->fails()) {
            $this->errors[] = [
                'row' => $row,
                'errors' => $validator->errors()->all(),
            ];
            return null;
        }

        // Verificar si el contacto ya existe
        $existingContact = Contact::where('phone', '521' . $row['telefono'])->whereNull('deleted_at')->first();

        if ($existingContact) {
            // Si existe, eliminarlo de todos los grupos actuales
            GroupContact::where('contact_id', $existingContact->id)->delete();

            // Si se proporciona un nuevo grupo, añadirlo al nuevo grupo
            if (!empty($row['grupo'])) {
                $group = Group::firstOrCreate(['name' => $row['grupo']]);

                GroupContact::create([
                    'contact_id' => $existingContact->id,
                    'group_id' => $group->id,
                ]);
            }

            // Retornar el contacto existente actualizado
            return $existingContact;
        }

        // Si el grupo está presente, crear el grupo y asociarlo al contacto
        if (!empty($row['grupo'])) {
            $group = Group::firstOrCreate(['name' => $row['grupo']]);

            $contact = Contact::create([
                'name' => $row['nombre'],
                'phone' => '521' . $row['telefono'],
                'created_at' => now(),
            ]);

            GroupContact::create([
                'contact_id' => $contact->id,
                'group_id' => $group->id,
            ]);

            return $contact;
        }

        return Contact::create([
            'name' => $row['nombre'],
            'phone' => '521' . $row['telefono'],
            'created_at' => now(),
        ]);
    }


    public function getErrors()
    {
        return $this->errors;
    }
}

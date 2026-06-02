<?php
declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMicrosipAuthorizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre'              => ['required', 'string', 'max:255'],
            'telefono_whatsapp'   => ['required', 'string', 'max:25'],
            'usuario_microsip'    => ['required', 'string', 'max:100'],
            'password_microsip'   => ['required', 'string', 'min:1', 'max:255'],
            'activo'              => ['boolean'],
            'notas'               => ['nullable', 'string', 'max:1000'],
            'bot_phone_number_id' => ['nullable', 'integer', 'exists:bot_phone_numbers,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required'            => 'El nombre es obligatorio.',
            'telefono_whatsapp.required' => 'El teléfono WhatsApp es obligatorio.',
            'usuario_microsip.required'  => 'El usuario Microsip es obligatorio.',
            'password_microsip.required' => 'La contraseña Microsip es obligatoria.',
        ];
    }
}

<?php
declare(strict_types=1);

namespace App\Http\Requests\Admin\SurveyTemplate;

use Illuminate\Foundation\Http\FormRequest;

class StoreSurveyTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slug'                     => 'nullable|string|max:80|regex:/^[a-z0-9_\-]+$/',
            'name'                     => 'required|string|max:160',
            'description'              => 'nullable|string|max:500',
            'template_name'            => 'required|string|max:160',
            'language_code'            => 'nullable|string|max:16',
            'with_image'               => 'nullable|boolean',
            'image_filename'           => 'nullable|string|max:255',
            'questions_schema'         => 'required|array|min:1',
            'questions_schema.*.key'   => 'required|string|max:60',
            'questions_schema.*.text'  => 'required|string|max:500',
            'questions_schema.*.type'  => 'required|string|in:radio,check,rating,text,number',
            'questions_schema.*.options'   => 'nullable|array',
            'questions_schema.*.options.*' => 'string|max:200',
            'questions_schema.*.is_nps'    => 'nullable|boolean',
            'is_active'                => 'nullable|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'slug.regex'                    => 'El slug solo puede contener letras minúsculas, números, guiones y guiones bajos.',
            'questions_schema.required'     => 'La plantilla debe tener al menos una pregunta.',
            'questions_schema.*.key.required'  => 'Cada pregunta debe tener una clave (ej: screen_0__0).',
            'questions_schema.*.text.required' => 'Cada pregunta debe tener un texto.',
            'questions_schema.*.type.in'       => 'El tipo de pregunta debe ser: radio, check, rating, text o number.',
        ];
    }
}

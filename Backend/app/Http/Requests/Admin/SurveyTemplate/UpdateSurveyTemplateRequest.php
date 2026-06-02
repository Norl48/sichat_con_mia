<?php
declare(strict_types=1);

namespace App\Http\Requests\Admin\SurveyTemplate;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSurveyTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // En update todos los campos son opcionales (PATCH semantico),
        // pero si vienen, deben pasar las mismas reglas.
        return [
            'slug'                     => 'sometimes|nullable|string|max:80|regex:/^[a-z0-9_\-]+$/',
            'name'                     => 'sometimes|required|string|max:160',
            'description'              => 'sometimes|nullable|string|max:500',
            'template_name'            => 'sometimes|required|string|max:160',
            'language_code'            => 'sometimes|nullable|string|max:16',
            'with_image'               => 'sometimes|nullable|boolean',
            'image_filename'           => 'sometimes|nullable|string|max:255',
            'questions_schema'         => 'sometimes|required|array|min:1',
            'questions_schema.*.key'   => 'required_with:questions_schema|string|max:60',
            'questions_schema.*.text'  => 'required_with:questions_schema|string|max:500',
            'questions_schema.*.type'  => 'required_with:questions_schema|string|in:radio,check,rating,text,number',
            'questions_schema.*.options'   => 'nullable|array',
            'questions_schema.*.options.*' => 'string|max:200',
            'questions_schema.*.is_nps'    => 'nullable|boolean',
            'is_active'                => 'sometimes|nullable|boolean',
        ];
    }
}

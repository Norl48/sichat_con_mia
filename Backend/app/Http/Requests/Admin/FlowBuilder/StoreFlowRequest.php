<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\FlowBuilder;

use Illuminate\Foundation\Http\FormRequest;

class StoreFlowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:2000',
            'purpose' => 'nullable|string|in:general,sales,support,survey',
            'settings' => 'nullable|array',
        ];
    }
}

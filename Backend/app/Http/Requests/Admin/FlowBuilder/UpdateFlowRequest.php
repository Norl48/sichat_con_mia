<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\FlowBuilder;

use App\Models\Flow\FlowNode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFlowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|string|max:120',
            'description' => 'nullable|string|max:2000',
            'is_active' => 'sometimes|boolean',
            'purpose' => 'nullable|string|in:general,sales,support,survey',
            // Asignar el numero es libre (varios flujos apagados pueden
            // tenerlo). El candado "un solo flujo ACTIVO por numero" se
            // valida al activar en FlowBuilderController (update/toggleActive).
            'bot_phone_id' => 'nullable|integer|exists:bot_phone_numbers,id',
            'settings' => 'nullable|array',

            'nodes' => 'sometimes|array',
            'nodes.*.id' => 'nullable|integer',
            'nodes.*.client_id' => 'nullable|string|max:60',
            'nodes.*.type' => ['required_with:nodes', 'string', 'max:60', Rule::in(FlowNode::getAllTypes())],
            'nodes.*.label' => 'nullable|string|max:200',
            'nodes.*.payload' => 'nullable',
            'nodes.*.position_x' => 'nullable|integer',
            'nodes.*.position_y' => 'nullable|integer',
            'nodes.*.media_url' => 'nullable|string|max:500',

            'edges' => 'sometimes|array',
            'edges.*.source_node_id' => 'required_with:edges',
            'edges.*.target_node_id' => 'required_with:edges',
            'edges.*.source_handle' => 'nullable|string|max:60',
            'edges.*.condition_label' => 'nullable|string|max:200',
            'edges.*.order' => 'nullable|integer',
        ];
    }
}

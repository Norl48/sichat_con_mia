<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\FlowBuilder;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FlowEdgeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'flow_id' => $this->flow_id,
            'source_node_id' => $this->source_node_id,
            'target_node_id' => $this->target_node_id,
            'source_handle' => $this->source_handle,
            'condition_label' => $this->condition_label,
            'order' => $this->order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

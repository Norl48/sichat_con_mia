<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\FlowBuilder;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FlowNodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'flow_id' => $this->flow_id,
            'type' => $this->type,
            'label' => $this->label,
            'payload' => $this->payload,
            'position_x' => $this->position_x,
            'position_y' => $this->position_y,
            'media_url' => $this->media_url,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

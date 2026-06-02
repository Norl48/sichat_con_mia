<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\FlowBuilder;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FlowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_active' => (bool) $this->is_active,
            'purpose' => $this->purpose,
            'bot_phone_id' => $this->bot_phone_id,
            'settings' => $this->settings,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'nodes' => FlowNodeResource::collection($this->whenLoaded('nodes')),
            'edges' => FlowEdgeResource::collection($this->whenLoaded('edges')),
            'triggers' => FlowTriggerResource::collection($this->whenLoaded('triggers')),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\FlowBuilder;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FlowListResource extends JsonResource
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
            'nodes_count' => $this->nodes_count ?? 0,
            'edges_count' => $this->edges_count ?? 0,
            'triggers_count' => $this->triggers_count ?? 0,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

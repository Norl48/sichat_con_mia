<?php

namespace App\Models\Flow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlowEdge extends Model
{
    protected $fillable = [
        'flow_id',
        'source_node_id',
        'target_node_id',
        'source_handle',
        'condition_label',
        'order',
    ];

    protected $casts = [
        'order' => 'integer',
    ];

    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(FlowNode::class, 'source_node_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(FlowNode::class, 'target_node_id');
    }
}

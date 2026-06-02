<?php

namespace App\Models\Flow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlowExecutionStep extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'flow_execution_id',
        'node_id',
        'node_type',
        'action',
        'data',
        'created_at',
    ];

    protected $casts = [
        'data' => 'array',
        'created_at' => 'datetime',
    ];

    public const ACTION_ENTER = 'enter';
    public const ACTION_SENT = 'sent';
    public const ACTION_AWAITING_INPUT = 'awaiting_input';
    public const ACTION_RECEIVED = 'received';
    public const ACTION_EXIT = 'exit';
    public const ACTION_CONDITION_BRANCH = 'condition_branch';
    public const ACTION_ERROR = 'error';

    public function execution(): BelongsTo
    {
        return $this->belongsTo(FlowExecution::class, 'flow_execution_id');
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(FlowNode::class, 'node_id');
    }
}

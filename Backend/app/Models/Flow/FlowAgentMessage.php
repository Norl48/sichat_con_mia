<?php

namespace App\Models\Flow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlowAgentMessage extends Model
{
    protected $fillable = [
        'flow_execution_id',
        'role',
        'content',
        'tool_name',
        'tool_call_id',
        'tool_calls',
        'tokens',
        'summarized_at',
    ];

    protected $casts = [
        'tool_calls' => 'array',
        'tokens' => 'integer',
        'summarized_at' => 'datetime',
    ];

    public const ROLE_SYSTEM = 'system';
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';
    public const ROLE_TOOL = 'tool';

    public function execution(): BelongsTo
    {
        return $this->belongsTo(FlowExecution::class, 'flow_execution_id');
    }
}

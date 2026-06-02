<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiGenerationLog extends Model
{
    protected $table = 'ai_generation_log';

    protected $fillable = [
        'operation',
        'flow_id',
        'flow_execution_id',
        'user_id',
        'model',
        'system_prompt',
        'user_prompt',
        'response',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'latency_ms',
        'status',
        'error_message',
    ];

    public const OP_GENERATE_FLOW = 'generate_flow';
    public const OP_ITERATE_FLOW = 'iterate_flow';
    public const OP_AI_MESSAGE = 'ai_message';
    public const OP_AI_COLLECT = 'ai_collect';
    public const OP_AI_CLASSIFY = 'ai_classify';

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_INVALID_RESPONSE = 'invalid_response';
}

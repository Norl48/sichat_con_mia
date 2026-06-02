<?php

namespace App\Models\Flow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlowTrigger extends Model
{
    protected $fillable = [
        'flow_id',
        'trigger_type',
        'trigger_data',
        'priority',
        'is_active',
        'bot_phone_id',
    ];

    protected $casts = [
        'trigger_data' => 'array',
        'is_active' => 'boolean',
        'priority' => 'integer',
    ];

    public const TYPE_KEYWORD = 'keyword';
    public const TYPE_FIRST_CONTACT = 'first_contact';
    public const TYPE_MANUAL = 'manual';
    public const TYPE_AFTER_FLOW = 'after_flow';
    public const TYPE_WEBHOOK = 'webhook';

    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class);
    }
}

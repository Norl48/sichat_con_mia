<?php

namespace App\Models\Flow;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FlowExecution extends Model
{
    protected $fillable = [
        'flow_id',
        'contact_id',
        'current_node_id',
        'status',
        'is_simulation',
        'channel',
        'bot_phone_id',
        'context',
        'cart',
        'last_input_at',
        'paused_until',
        'error_message',
    ];

    protected $casts = [
        'is_simulation' => 'boolean',
        'context' => 'array',
        'cart' => 'array',
        'last_input_at' => 'datetime',
        'paused_until' => 'datetime',
    ];

    public const STATUS_ACTIVE = 'active';
    public const STATUS_AWAITING_INPUT = 'awaiting_input';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_FAILED = 'failed';
    public const STATUS_HANDOFF = 'handoff';

    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function botPhoneNumber(): BelongsTo
    {
        return $this->belongsTo(\App\Models\BotPhoneNumber::class, 'bot_phone_id');
    }

    public function currentNode(): BelongsTo
    {
        return $this->belongsTo(FlowNode::class, 'current_node_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(FlowExecutionStep::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [
            self::STATUS_ACTIVE,
            self::STATUS_AWAITING_INPUT,
            self::STATUS_PAUSED,
        ]);
    }

    public function scopeForContact(Builder $query, int $contactId): Builder
    {
        return $query->where('contact_id', $contactId);
    }
}

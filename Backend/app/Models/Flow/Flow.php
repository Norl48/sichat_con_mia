<?php

namespace App\Models\Flow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Flow extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_active',
        'purpose',
        'bot_phone_id',
        'settings',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
    ];

    public const PURPOSE_GENERAL = 'general';
    public const PURPOSE_SALES = 'sales';
    public const PURPOSE_SUPPORT = 'support';
    public const PURPOSE_SURVEY = 'survey';

    public function botPhoneNumber(): BelongsTo
    {
        return $this->belongsTo(\App\Models\BotPhoneNumber::class, 'bot_phone_id');
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(FlowNode::class);
    }

    public function edges(): HasMany
    {
        return $this->hasMany(FlowEdge::class);
    }

    public function triggers(): HasMany
    {
        return $this->hasMany(FlowTrigger::class);
    }

    public function executions(): HasMany
    {
        return $this->hasMany(FlowExecution::class);
    }

    public function startNode()
    {
        return $this->nodes()->where('type', FlowNode::TYPE_START)->first();
    }
}

<?php
declare(strict_types=1);

namespace App\Models;

use App\Models\Flow\FlowExecution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    protected $fillable = [
        'provider',
        'external_reference',
        'preference_id',
        'init_point',
        'amount',
        'currency',
        'status',
        'contact_id',
        'flow_execution_id',
        'flow_node_id',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
        'amount' => 'decimal:2',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_CHARGED_BACK = 'charged_back';
    public const STATUS_EXPIRED = 'expired';

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function flowExecution(): BelongsTo
    {
        return $this->belongsTo(FlowExecution::class);
    }
}

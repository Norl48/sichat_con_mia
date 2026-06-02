<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartOrder extends Model
{
    protected $fillable = [
        'contact_id',
        'created_by_user_id',
        'con_pago',
        'items',
        'total',
        'envio',
        'currency',
        'status',
        'microsip_documento_id',
        'payment_attempt_id',
        'meta',
    ];

    protected $casts = [
        'con_pago' => 'boolean',
        'items' => 'array',
        'meta' => 'array',
        'total' => 'decimal:2',
        'envio' => 'decimal:2',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_PAYING = 'paying';
    public const STATUS_PAID = 'paid';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}

<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebChatVisitor extends Model
{
    protected $table = 'webchat_visitors';

    protected $fillable = [
        'visitor_uuid',
        'contact_id',
        'origin',
        'referer_url',
        'ip_address',
        'user_agent',
        'country_code',
        'language',
        'metadata',
        'first_seen_at',
        'last_seen_at',
        'identified_at',
        'identified_email',
        'identified_name',
    ];

    protected $casts = [
        'metadata' => 'array',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'identified_at' => 'datetime',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public static function isValidUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid) === 1;
    }

    public function touchSeen(?string $referer = null, ?string $origin = null): void
    {
        $this->last_seen_at = now();

        if ($referer !== null && $referer !== $this->referer_url) {
            $this->referer_url = $referer;
        }
        if ($origin !== null && $origin !== $this->origin) {
            $this->origin = $origin;
        }

        $this->save();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotContactMicrosipCliente extends Model
{
    protected $table = 'bot_contact_microsip_clientes';

    protected $fillable = [
        'contact_id',
        'cliente_id',
        'linked_method',
        'linked_by_user_id',
        'match_metadata',
        'linked_at',
    ];

    protected $casts = [
        'match_metadata' => 'array',
        'linked_at' => 'datetime',
    ];

    public const METHOD_PHONE_MATCH = 'phone_match';
    public const METHOD_RFC_CONFIRM = 'rfc_confirm';
    public const METHOD_AGENT_SET = 'agent_set';

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function linkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by_user_id');
    }
}

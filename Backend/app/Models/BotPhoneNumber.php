<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/**
 * Numero de WhatsApp Business conectado a Sichat.
 *
 * Reemplaza al .env como fuente de datos del numero: un solo Meta Business
 * puede tener varios numeros (Ventas, Soporte, Cobranza) con flujos distintos.
 * El access token se guarda cifrado con Laravel Crypt; nunca se expone.
 */
class BotPhoneNumber extends Model
{
    protected $table = 'bot_phone_numbers';

    protected $fillable = [
        'label', 'display_number', 'phone_number_id',
        'whatsapp_business_account_id', 'app_id',
        'access_token_encrypted', 'verify_token', 'api_version',
        'is_active', 'is_primary', 'settings',
        'last_message_at', 'messages_count',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_primary' => 'boolean',
        'settings' => 'array',
        'last_message_at' => 'datetime',
    ];

    protected $hidden = ['access_token_encrypted'];

    public function flows(): HasMany
    {
        return $this->hasMany(\App\Models\Flow\Flow::class, 'bot_phone_id');
    }

    public function setAccessToken(string $plain): void
    {
        $this->access_token_encrypted = Crypt::encryptString($plain);
    }

    public function getAccessToken(): ?string
    {
        if (empty($this->access_token_encrypted)) {
            return null;
        }
        try {
            return Crypt::decryptString($this->access_token_encrypted);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Lookup por phone_number_id (lo que viene en el payload del webhook de Meta).
     */
    public static function findByPhoneNumberId(string $phoneNumberId): ?self
    {
        return self::where('phone_number_id', $phoneNumberId)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Numero principal: el marcado is_primary, o el primero activo si ninguno
     * esta marcado. Sirve de fallback cuando no se puede resolver por payload.
     */
    public static function primary(): ?self
    {
        return self::where('is_active', true)
            ->where('is_primary', true)
            ->first()
            ?? self::where('is_active', true)->orderBy('id')->first();
    }
}

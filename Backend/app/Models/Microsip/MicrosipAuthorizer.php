<?php
declare(strict_types=1);

namespace App\Models\Microsip;

use App\Models\BotPhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MicrosipAuthorizer extends Model
{
    protected $table = 'microsip_authorizers';

    protected $fillable = [
        'nombre',
        'telefono_whatsapp',
        'usuario_microsip',
        'password_microsip_encrypted',
        'activo',
        'notas',
        'plantilla_whatsapp',
        'bot_phone_number_id',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    protected $hidden = [
        'password_microsip_encrypted',
    ];

    /**
     * Normaliza el telefono al guardarlo: elimina +, espacios, guiones y
     * parentesis, y convierte numeros mexicanos 521XXXXXXXXXX → 52XXXXXXXXXX.
     * Se aplica tanto en create como en update sin necesidad de recordarlo
     * en cada controlador.
     *
     * Ejemplos:
     *   +52 1 625 123 4567  →  526251234567
     *   5216251234567       →  526251234567
     *   526251234567        →  526251234567
     */
    protected function telefonoWhatsapp(): Attribute
    {
        return Attribute::make(
            set: fn(string $value) => self::normalizarTelefono($value),
        );
    }

    /**
     * Normaliza un numero de telefono a formato internacional sin formato.
     * Metodo publico para que otros componentes puedan reutilizar la misma
     * logica sin duplicarla (ej. comparaciones en el webhook).
     */
    public static function normalizarTelefono(string $value): string
    {
        // Quitar +, espacios, guiones y parentesis
        $phone = (string) preg_replace('/[\s\+\-\(\)]/', '', $value);

        // 521XXXXXXXXXX (13 dígitos) → 52XXXXXXXXXX (12 dígitos)
        // Mismo comportamiento que formatPhone() en WhatsAppTrait para números de Meta.
        if (str_starts_with($phone, '521') && strlen($phone) === 13) {
            $phone = '52' . substr($phone, 3);
        }

        // Número local de 10 dígitos (sin código de país) → agregar 52
        // Así lo maneja el resto de la plataforma: el admin captura sin lada internacional
        // y el sistema lo completa a formato E.164 para WhatsApp Cloud API.
        if (strlen($phone) === 10) {
            $phone = '52' . $phone;
        }

        return $phone;
    }

    public function botPhoneNumber(): BelongsTo
    {
        return $this->belongsTo(BotPhoneNumber::class, 'bot_phone_number_id');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(
            MicrosipEquipmentGroup::class,
            'microsip_authorizer_groups',
            'authorizer_id',
            'group_id'
        );
    }

    /**
     * Devuelve el BotPhoneNumber asignado al autorizador.
     * Si no tiene uno, devuelve el número principal del sistema.
     */
    public function resolverBotPhone(): ?BotPhoneNumber
    {
        return $this->botPhoneNumber ?? BotPhoneNumber::primary();
    }

    public function authorizationRequests(): HasMany
    {
        return $this->hasMany(MicrosipAuthorizationRequest::class, 'authorizer_id');
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function scopeBuscar(Builder $query, string $q): Builder
    {
        return $query->where(function ($sub) use ($q) {
            $sub->where('nombre', 'like', "%{$q}%")
                ->orWhere('usuario_microsip', 'like', "%{$q}%")
                ->orWhere('telefono_whatsapp', 'like', "%{$q}%");
        });
    }

    public function tieneSolicitudes(): bool
    {
        return $this->authorizationRequests()->exists();
    }
}

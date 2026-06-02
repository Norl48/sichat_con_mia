<?php
declare(strict_types=1);

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MicrosipAuthorizationRequest extends Model
{
    protected $table = 'microsip_authorization_requests';

    protected $fillable = [
        'solicitud_uuid',
        'usuario_windows',
        'equipo',
        'comentario',
        'screenshot_path',
        'estatus',
        'authorizer_id',
        'autorizado_por',
        'fecha_solicitud',
        'fecha_respuesta',
        'mensaje_respuesta',
        'ip_origen',
        'user_agent',
        'ip_respuesta',
        'user_agent_respuesta',
    ];

    protected $casts = [
        'fecha_solicitud' => 'datetime',
        'fecha_respuesta' => 'datetime',
    ];

    public const ESTATUS_PENDIENTE  = 'PENDIENTE';
    public const ESTATUS_AUTORIZADO = 'AUTORIZADO';
    public const ESTATUS_RECHAZADO  = 'RECHAZADO';
    public const ESTATUS_EXPIRADO   = 'EXPIRADO';
    public const ESTATUS_ERROR      = 'ERROR';

    public const ESTATUSES = [
        self::ESTATUS_PENDIENTE,
        self::ESTATUS_AUTORIZADO,
        self::ESTATUS_RECHAZADO,
        self::ESTATUS_EXPIRADO,
        self::ESTATUS_ERROR,
    ];

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(MicrosipAuthorizer::class, 'authorizer_id');
    }

    public function scopePendientes(Builder $query): Builder
    {
        return $query->where('estatus', self::ESTATUS_PENDIENTE);
    }

    public function esPendiente(): bool
    {
        return $this->estatus === self::ESTATUS_PENDIENTE;
    }

    public function esAutorizado(): bool
    {
        return $this->estatus === self::ESTATUS_AUTORIZADO;
    }

    /**
     * Indica si la solicitud puede recibir una respuesta (autorizar/rechazar).
     * Solo las solicitudes PENDIENTE aceptan respuesta; cualquier otro estatus
     * significa que ya fue atendida o expirada.
     * Este metodo es el punto de extension: en el futuro podria verificar
     * tambien ventana de tiempo o condiciones adicionales.
     */
    public function puedeResponder(): bool
    {
        return $this->estatus === self::ESTATUS_PENDIENTE;
    }
}

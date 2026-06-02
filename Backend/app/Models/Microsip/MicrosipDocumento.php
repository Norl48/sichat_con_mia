<?php
declare(strict_types=1);

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Bitacora de documentos enviados a Microsip via el connector (pedido,
 * remision, factura, venta mostrador): enviados, con error o pendientes.
 * Alimenta el modulo admin y el job de reintento.
 */
class MicrosipDocumento extends Model
{
    protected $table = 'microsip_documentos';

    protected $fillable = [
        'tipo',
        'estatus',
        'serie',
        'folio',
        'documento_id',
        'cliente_id',
        'contact_id',
        'flow_execution_id',
        'payload',
        'respuesta',
        'error_codigo',
        'error_mensaje',
        'intentos',
        'ultimo_intento_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'respuesta' => 'array',
        'intentos' => 'integer',
        'ultimo_intento_at' => 'datetime',
    ];

    public const TIPO_PEDIDO = 'pedido';
    public const TIPO_REMISION = 'remision';
    public const TIPO_FACTURA = 'factura';
    public const TIPO_VENTA_MOSTRADOR = 'venta_mostrador';

    public const ESTATUS_PENDIENTE = 'pendiente'; // transitorio: connector caido, lo reintenta el job
    public const ESTATUS_ENVIADO = 'enviado';
    public const ESTATUS_ERROR = 'error';         // Microsip lo rechazo (validacion/logica)

    public function scopeReintentables(Builder $query): Builder
    {
        return $query->whereIn('estatus', [self::ESTATUS_PENDIENTE, self::ESTATUS_ERROR]);
    }
}

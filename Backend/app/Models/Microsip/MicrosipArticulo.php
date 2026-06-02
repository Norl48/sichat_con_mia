<?php

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class MicrosipArticulo extends Model
{
    protected $table = 'microsip_articulos';

    protected $fillable = [
        'articulo_id',
        'linea_articulo_id',
        'nombre',
        'unidad_venta',
        'estatus',
        'notas_ventas',
        'imprimir_notas_ventas',
        'es_precio_variable',
        'es_almacenable',
        'es_juego',
        'seguimiento',
        'fecha_hora_ult_modif',
        'synced_at',
    ];

    protected $casts = [
        'imprimir_notas_ventas' => 'boolean',
        'es_precio_variable' => 'boolean',
        'es_almacenable' => 'boolean',
        'es_juego' => 'boolean',
        'fecha_hora_ult_modif' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public const ESTATUS_ACTIVO = 'A';
    public const ESTATUS_VIGENCIA = 'V';
    public const ESTATUS_CANCELADO = 'C';
    public const ESTATUS_SUSPENDIDO = 'S';
    public const ESTATUS_BAJA = 'B';

    public const SEGUIMIENTO_NINGUNO = 'N';
    public const SEGUIMIENTO_LOTE = 'L';
    public const SEGUIMIENTO_SERIE = 'S';

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('estatus', self::ESTATUS_ACTIVO);
    }

    public function scopeBuscarFulltext(Builder $query, string $term): Builder
    {
        if (DB::getDriverName() === 'mysql' && trim($term) !== '') {
            return $query->whereRaw('MATCH(nombre) AGAINST (? IN NATURAL LANGUAGE MODE)', [$term]);
        }
        return $query->where('nombre', 'like', '%' . $term . '%');
    }

    public function scopePorLinea(Builder $query, int $lineaId): Builder
    {
        return $query->where('linea_articulo_id', $lineaId);
    }

    public function linea(): BelongsTo
    {
        return $this->belongsTo(MicrosipLineaArticulo::class, 'linea_articulo_id', 'linea_articulo_id');
    }

    public function claves(): HasMany
    {
        return $this->hasMany(MicrosipClaveArticulo::class, 'articulo_id', 'articulo_id');
    }

    public function precioLista(): HasOne
    {
        return $this->hasOne(MicrosipPrecioLista::class, 'articulo_id', 'articulo_id');
    }
}

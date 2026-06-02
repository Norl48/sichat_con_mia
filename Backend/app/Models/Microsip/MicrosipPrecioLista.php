<?php

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MicrosipPrecioLista extends Model
{
    protected $table = 'microsip_precios_lista';

    protected $fillable = [
        'articulo_id',
        'precio_empresa_id',
        'precio',
        'moneda_id',
        'fecha_hora_ult_modif',
        'synced_at',
    ];

    protected $casts = [
        'precio' => 'decimal:6',
        'fecha_hora_ult_modif' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(MicrosipArticulo::class, 'articulo_id', 'articulo_id');
    }

    public function precioEmpresa(): BelongsTo
    {
        return $this->belongsTo(MicrosipPrecioEmpresa::class, 'precio_empresa_id', 'precio_empresa_id');
    }
}

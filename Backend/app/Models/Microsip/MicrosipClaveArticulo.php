<?php

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MicrosipClaveArticulo extends Model
{
    protected $table = 'microsip_claves_articulos';

    protected $fillable = [
        'clave_articulo_id',
        'clave_articulo',
        'articulo_id',
        'rol_clave_art_id',
        'contenido_empaque',
        'synced_at',
    ];

    protected $casts = [
        'contenido_empaque' => 'decimal:6',
        'synced_at' => 'datetime',
    ];

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(MicrosipArticulo::class, 'articulo_id', 'articulo_id');
    }
}

<?php

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MicrosipLineaArticulo extends Model
{
    protected $table = 'microsip_lineas_articulos';

    protected $fillable = [
        'linea_articulo_id',
        'grupo_linea_id',
        'nombre',
        'es_predet',
        'oculto',
        'fecha_hora_ult_modif',
        'synced_at',
    ];

    protected $casts = [
        'es_predet' => 'boolean',
        'oculto' => 'boolean',
        'fecha_hora_ult_modif' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('oculto', false);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(MicrosipGrupoLinea::class, 'grupo_linea_id', 'grupo_linea_id');
    }

    public function articulos(): HasMany
    {
        return $this->hasMany(MicrosipArticulo::class, 'linea_articulo_id', 'linea_articulo_id');
    }
}

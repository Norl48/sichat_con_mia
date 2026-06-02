<?php

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MicrosipGrupoLinea extends Model
{
    protected $table = 'microsip_grupos_lineas';

    protected $fillable = [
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

    public function lineas(): HasMany
    {
        return $this->hasMany(MicrosipLineaArticulo::class, 'grupo_linea_id', 'grupo_linea_id');
    }
}

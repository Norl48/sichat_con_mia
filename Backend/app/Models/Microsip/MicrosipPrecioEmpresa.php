<?php

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Model;

class MicrosipPrecioEmpresa extends Model
{
    protected $table = 'microsip_precios_empresa';

    protected $fillable = [
        'precio_empresa_id',
        'nombre',
        'id_interno',
        'posicion',
        'synced_at',
    ];

    protected $casts = [
        'posicion' => 'integer',
        'synced_at' => 'datetime',
    ];

    public const INTERNO_PRECIO_LISTA = 'L';
    public const INTERNO_PRECIO_MINIMO = 'M';
}

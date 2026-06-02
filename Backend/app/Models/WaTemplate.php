<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WaTemplate extends Model
{
    use SoftDeletes;

    protected $table = 'wa_templates';

    protected $primaryKey = 'id';


    public $incrementing = true;


    public $timestamps = true;


    protected $fillable = [
        'name',
        'status',
        'category',
        'language',
        'components',
        'template_id',
        'estatus',
    ];


    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];
}

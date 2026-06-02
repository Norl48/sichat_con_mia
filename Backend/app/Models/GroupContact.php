<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class GroupContact extends Pivot
{
    protected $table = 'groups_contacts';

    // Columnas que pueden ser rellenadas masivamente
    protected $fillable = [
        'contact_id',
        'group_id',
    ];

    // Desactivar timestamps si no los tienes en esta tabla
    public $timestamps = false;
}

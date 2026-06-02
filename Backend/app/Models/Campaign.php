<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    protected $table = 'wa_campaings'; 

    protected $fillable = [
        'name',
        'send_to',
        'sended_to',
        'delivered_to',
        'read_by',
        'total_contacts',
        'timestamp_for_delivery',
        'variables',
        'variables_match',
        'media_link',
        'template_id',
        'group_id',
        'contact_id',
        'bot_type',
        'trigger',
        'used',
        'is_bot_active',
        'is_bot',
        'is_api',
        'is_active',
        'total_contacts'
    ];

    // Si deseas usar las columnas created_at y updated_at en formato TIMESTAMP, puedes habilitar las marcas de tiempo.
    public $timestamps = true;

    // Relación con otros modelos
    public function template()
    {
        return $this->belongsTo(WaTemplate::class);
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
    public function messages()
    {
        return $this->hasMany(Message::class);
    }
    // Otros métodos de la campaña
}

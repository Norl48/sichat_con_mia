<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    // Definir la tabla asociada a este modelo
    protected $table = 'messages';

    // Permitir la asignación masiva para estos campos
    protected $fillable = [
        'channel',
        'channel_message_id',
        'fb_message_id',
        'contact_id',
        'webchat_visitor_id',
        'header_text',
        'footer_text',
        'header_image',
        'header-location',
        'header_video',
        'header_location',
        'header_document',
        'buttons',
        'value',
        'error',
        'is_campign_messages',
        'is_message_by_contact',
        'sent_by_user_id',
        'bot_phone_id',
        'message_type',
        'status',
        'scchuduled_at',
        'components',
        'campaign_id',
        'header_audio',
        'bot_has_replied',
        'ai_bot_has_replied',
        'estatus_atencion_filter',
        'read',
        'context_fb_message_id'
    ];

    // Definir los campos que deben tratarse como fechas
    protected $dates = [
        'created_at',
        'updated_at',
        'scchuduled_at',
    ];

    /**
     * Relación con el modelo Contact (un mensaje pertenece a un contacto)
     */
    public function getHeaderLocationAttribute($value)
    {
        return json_decode($value, true);
    }

    public function setHeaderLocationAttribute($value)
    {
        $this->attributes['header_location'] = json_encode($value);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function webchatVisitor()
    {
        return $this->belongsTo(WebChatVisitor::class);
    }

    /**
     * Relación con el modelo Campaign (un mensaje puede estar asociado a una campaña)
     */
    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * Mutador para decodificar el campo 'buttons' que está almacenado como JSON
     */
    public function getButtonsAttribute($value)
    {
        return json_decode($value, true);
    }

    /**
     * Mutador para codificar el campo 'buttons' como JSON
     */
    public function setButtonsAttribute($value)
    {
        $this->attributes['buttons'] = json_encode($value);
    }

    /**
     * Método para verificar si el mensaje fue enviado con éxito
     */
    public function isSent()
    {
        return $this->status == 2;
    }

    /**
     * Método para verificar si el mensaje fue entregado
     */
    public function isDelivered()
    {
        return $this->status == 3;
    }

    /**
     * Método para verificar si el mensaje fue leído
     */
    public function isRead()
    {
        return $this->status == 4;
    }

    /**
     * Método para verificar si el mensaje falló
     */
    public function hasFailed()
    {
        return $this->status == 5;
    }

    public function contexto()
    {
        return $this->belongsTo(Message::class, 'context_fb_message_id', 'fb_message_id');
    }

    public function respuestas()
    {
        return $this->hasMany(Message::class, 'context_fb_message_id', 'fb_message_id');
    }

}

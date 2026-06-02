<?php
declare(strict_types=1);

namespace App\Services\Flow\Contracts;

use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use App\Services\Flow\DTOs\MessageEnvelope;

interface ChannelDriver
{
    /**
     * Identificador del canal: 'whatsapp', 'webchat', etc.
     */
    public function name(): string;

    /**
     * Entrega un mensaje al usuario final por este canal.
     * Devuelve el channel_message_id externo (si el canal lo provee) o un UUID generado.
     *
     * @param Contact $contact destinatario
     * @param MessageEnvelope $envelope contenido neutral del mensaje
     * @param FlowExecution|null $execution ejecucion que origina el envio;
     *        el driver de WhatsApp la usa para resolver el numero (bot_phone_id)
     *        con el que debe enviar. Otros canales la ignoran.
     * @return string channel_message_id
     */
    public function send(Contact $contact, MessageEnvelope $envelope, ?FlowExecution $execution = null): string;

    /**
     * Indica si este canal puede manejar el tipo de envelope dado.
     *
     * @param string $envelopeType uno de MessageEnvelope::TYPE_*
     */
    public function supports(string $envelopeType): bool;
}

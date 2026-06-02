<?php
declare(strict_types=1);

namespace App\Services\Flow\Drivers;

use App\Events\Chatlistchange;
use App\Events\MessageSent;
use App\Models\BotPhoneNumber;
use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use App\Models\Message;
use App\Services\Flow\Contracts\ChannelDriver;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Whatsapp\WhatsAppSender;
use InvalidArgumentException;

/**
 * Driver del canal WhatsApp.
 *
 * Estrategia de reuso: C — se extrajo App\Services\Whatsapp\WhatsAppSender,
 * que compone (use) el App\Traits\WhatsAppTrait ya validado en producción.
 * El trait aporta credenciales, formateo de teléfono y el envío HTTP de
 * texto/imagen sin reescribir nada; los tipos restantes replican el payload
 * ya probado en WhatsappController y HelpersChatController. Se eligió C
 * porque la lógica de video/botones/lista vivía atrapada en métodos privados
 * del controller o estáticos acoplados a reglas de negocio, no reutilizables
 * tal cual.
 *
 * Cada MessageEnvelope se traduce al método equivalente del WhatsAppSender y
 * el mensaje saliente se persiste en `messages` igual que un mensaje de un
 * agente humano (mismas columnas y valores por defecto que WhatsappController),
 * disparando MessageSent y Chatlistchange para que el frontend lo reciba en
 * tiempo real vía Pusher.
 */
class WhatsAppDriver implements ChannelDriver
{
    public function __construct(
        private WhatsAppSender $sender,
    ) {}

    public function name(): string
    {
        return 'whatsapp';
    }

    public function supports(string $envelopeType): bool
    {
        return in_array($envelopeType, [
            MessageEnvelope::TYPE_TEXT,
            MessageEnvelope::TYPE_IMAGE,
            MessageEnvelope::TYPE_VIDEO,
            MessageEnvelope::TYPE_AUDIO,
            MessageEnvelope::TYPE_DOCUMENT,
            MessageEnvelope::TYPE_LOCATION_REQUEST,
            MessageEnvelope::TYPE_BUTTONS,
            MessageEnvelope::TYPE_LIST,
            MessageEnvelope::TYPE_TEMPLATE,
        ], true);
    }

    public function send(Contact $contact, MessageEnvelope $envelope, ?FlowExecution $execution = null): string
    {
        $phone = $this->resolvePhone($contact);
        $botPhone = $this->resolveBotPhone($execution);

        // Siempre se fija (incluso a null) para que el sender sea determinista:
        // null -> fallback al .env (cero-downtime antes de migrar/configurar).
        $this->sender->usingCredentials(
            $botPhone?->getAccessToken(),
            $botPhone?->phone_number_id,
            $botPhone?->api_version,
        );

        $result = match ($envelope->type) {
            MessageEnvelope::TYPE_TEXT => $this->sender->sendText(
                $phone,
                (string) $envelope->text,
            ),
            MessageEnvelope::TYPE_IMAGE => $this->sender->sendImage(
                $phone,
                (string) $envelope->mediaUrl,
                $envelope->caption,
            ),
            MessageEnvelope::TYPE_VIDEO => $this->sender->sendVideo(
                $phone,
                (string) $envelope->mediaUrl,
                $envelope->caption,
            ),
            MessageEnvelope::TYPE_AUDIO => $this->sender->sendAudio(
                $phone,
                (string) $envelope->mediaUrl,
            ),
            MessageEnvelope::TYPE_DOCUMENT => $this->sender->sendDocument(
                $phone,
                (string) $envelope->mediaUrl,
                $envelope->caption,
                $envelope->metadata['filename'] ?? null,
            ),
            MessageEnvelope::TYPE_LOCATION_REQUEST => $this->sender->sendLocationRequest(
                $phone,
                (string) $envelope->text,
            ),
            MessageEnvelope::TYPE_BUTTONS => $this->sender->sendInteractiveButtons(
                $phone,
                (string) $envelope->text,
                $envelope->buttons,
                $envelope->header,
                $envelope->footer,
            ),
            MessageEnvelope::TYPE_LIST => $this->sender->sendInteractiveList(
                $phone,
                (string) $envelope->text,
                $envelope->listSections,
                $envelope->listButton,
                $envelope->header,
                $envelope->footer,
            ),
            MessageEnvelope::TYPE_TEMPLATE => $this->sender->sendTemplate(
                $phone,
                (string) ($envelope->metadata['template_name'] ?? ''),
                (string) ($envelope->metadata['language_code'] ?? ''),
                $envelope->metadata['components'] ?? [],
            ),
            default => throw new InvalidArgumentException(
                "Envelope type not supported by WhatsAppDriver: {$envelope->type}"
            ),
        };

        $this->persistOutgoingMessage($contact, $envelope, $result['message_id'], $botPhone);
        $this->touchBotPhone($botPhone);

        return $result['message_id'];
    }

    private function resolvePhone(Contact $contact): string
    {
        return (string) $contact->phone;
    }

    /**
     * Numero con el que se debe enviar: el asociado a la ejecucion; si la
     * ejecucion no lo trae (historicos o trigger global sin numero) cae al
     * principal. Puede devolver null si la tabla esta vacia (pre-migracion):
     * en ese caso el sender usa el .env.
     */
    private function resolveBotPhone(?FlowExecution $execution): ?BotPhoneNumber
    {
        if ($execution !== null && $execution->bot_phone_id !== null) {
            $botPhone = $execution->botPhoneNumber()->first();
            if ($botPhone !== null) {
                return $botPhone;
            }
        }

        return BotPhoneNumber::primary();
    }

    private function touchBotPhone(?BotPhoneNumber $botPhone): void
    {
        if ($botPhone === null) {
            return;
        }

        $botPhone->forceFill([
            'last_message_at' => now(),
            'messages_count' => $botPhone->messages_count + 1,
        ])->save();
    }

    /**
     * Inserta el mensaje saliente en `messages` siguiendo el mismo patrón que
     * WhatsappController usa para mensajes de un agente humano, y dispara los
     * mismos eventos de tiempo real.
     */
    private function persistOutgoingMessage(
        Contact $contact,
        MessageEnvelope $envelope,
        string $channelMessageId,
        ?BotPhoneNumber $botPhone,
    ): void {
        $message = Message::create($this->messageAttributes($contact, $envelope, $channelMessageId, $botPhone));

        event(new MessageSent($message));
        event(new Chatlistchange($contact->id));
    }

    /**
     * @return array<string, mixed>
     */
    private function messageAttributes(
        Contact $contact,
        MessageEnvelope $envelope,
        string $channelMessageId,
        ?BotPhoneNumber $botPhone,
    ): array {
        $attributes = [
            'channel' => 'whatsapp',
            'channel_message_id' => $channelMessageId,
            'fb_message_id' => $channelMessageId,
            'contact_id' => $contact->id,
            'bot_phone_id' => $botPhone?->id,
            'is_message_by_contact' => 0,
            'status' => 1,
            'header_text' => '',
            'footer_text' => '',
            'header_image' => '',
            'header_video' => '',
            'header_location' => '',
            'header_document' => '',
            'buttons' => '[]',
            'error' => '',
            'is_campign_messages' => 0,
            'components' => '',
            'message_type' => 1,
            'value' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        switch ($envelope->type) {
            case MessageEnvelope::TYPE_TEXT:
            case MessageEnvelope::TYPE_LOCATION_REQUEST:
                $attributes['value'] = (string) $envelope->text;
                break;

            case MessageEnvelope::TYPE_IMAGE:
                $attributes['message_type'] = 2;
                $attributes['value'] = (string) ($envelope->caption ?? '');
                $attributes['header_image'] = (string) $envelope->mediaUrl;
                break;

            case MessageEnvelope::TYPE_VIDEO:
                $attributes['message_type'] = 2;
                $attributes['value'] = (string) ($envelope->caption ?? '');
                $attributes['header_video'] = (string) $envelope->mediaUrl;
                break;

            case MessageEnvelope::TYPE_AUDIO:
                $attributes['message_type'] = 2;
                $attributes['header_audio'] = (string) $envelope->mediaUrl;
                break;

            case MessageEnvelope::TYPE_DOCUMENT:
                $attributes['message_type'] = 2;
                $attributes['value'] = (string) ($envelope->caption ?? '');
                $attributes['header_document'] = (string) $envelope->mediaUrl;
                break;

            case MessageEnvelope::TYPE_BUTTONS:
                $attributes['value'] = (string) $envelope->text;
                $attributes['components'] = json_encode($envelope->buttons);
                break;

            case MessageEnvelope::TYPE_LIST:
                $attributes['value'] = (string) $envelope->text;
                $attributes['components'] = json_encode($envelope->listSections);
                break;

            case MessageEnvelope::TYPE_TEMPLATE:
                $attributes['value'] = (string) ($envelope->metadata['display_text'] ?? 'Plantilla enviada');
                $attributes['components'] = json_encode($envelope->metadata['components'] ?? []);
                break;
        }

        if ($envelope->header !== null && $envelope->header !== '') {
            $attributes['header_text'] = $envelope->header;
        }
        if ($envelope->footer !== null && $envelope->footer !== '') {
            $attributes['footer_text'] = $envelope->footer;
        }

        return $attributes;
    }
}

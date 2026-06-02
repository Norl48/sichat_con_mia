<?php
declare(strict_types=1);

namespace App\Services\Flow\Drivers;

use App\Events\Chatlistchange;
use App\Events\MessageSent;
use App\Events\WebChatMessageSent;
use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use App\Models\Message;
use App\Models\WebChatVisitor;
use App\Services\Flow\Contracts\ChannelDriver;
use App\Services\Flow\DTOs\MessageEnvelope;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class WebChatDriver implements ChannelDriver
{
    public function name(): string
    {
        return 'webchat';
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
        ], true);
    }

    public function send(Contact $contact, MessageEnvelope $envelope, ?FlowExecution $execution = null): string
    {
        $visitor = WebChatVisitor::where('contact_id', $contact->id)->first();
        if ($visitor === null) {
            throw new RuntimeException("No hay webchat_visitor para contact_id={$contact->id}.");
        }

        $messageId = 'wc_' . Str::uuid();
        $message = Message::create($this->messageAttributes($contact, $visitor, $envelope, $messageId));

        $this->touchContactAfterOutgoingMessage($contact, $message);
        $this->broadcastToVisitor($visitor, $message, $envelope, $messageId);

        event(new MessageSent($message));
        event(new Chatlistchange($contact->id));

        return $messageId;
    }

    private function touchContactAfterOutgoingMessage(Contact $contact, Message $message): void
    {
        $contact->has_chat = true;
        $contact->last_reply_at = now();
        $contact->last_support_reply_at = now();
        $contact->is_last_message_by_contact = false;
        $contact->last_message = mb_substr((string) $message->value, 0, 40);
        $contact->save();
    }

    private function broadcastToVisitor(
        WebChatVisitor $visitor,
        Message $message,
        MessageEnvelope $envelope,
        string $messageId
    ): void {
        try {
            event(new WebChatMessageSent($visitor, [
                'id' => $messageId,
                'message_id' => $message->id,
                'type' => $envelope->type,
                'text' => $envelope->text,
                'media_url' => $envelope->mediaUrl,
                'caption' => $envelope->caption,
                'header' => $envelope->header,
                'footer' => $envelope->footer,
                'buttons' => $envelope->buttons,
                'list_sections' => $envelope->listSections,
                'list_button' => $envelope->listButton,
                'sent_at' => $message->created_at?->toIso8601String(),
                'from' => 'bot',
            ]));
        } catch (\Throwable $e) {
            Log::warning('WebChatDriver: Pusher dispatch failed', [
                'visitor_id' => $visitor->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function messageAttributes(
        Contact $contact,
        WebChatVisitor $visitor,
        MessageEnvelope $envelope,
        string $channelMessageId
    ): array {
        $attributes = [
            'channel' => 'webchat',
            'channel_message_id' => $channelMessageId,
            'fb_message_id' => null,
            'contact_id' => $contact->id,
            'webchat_visitor_id' => $visitor->id,
            'is_message_by_contact' => 0,
            'status' => 1,
            'header_text' => '',
            'footer_text' => '',
            'header_image' => '',
            'header_video' => '',
            'header_location' => '',
            'header_document' => '',
            'header_audio' => '',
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

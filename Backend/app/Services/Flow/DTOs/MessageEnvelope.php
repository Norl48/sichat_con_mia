<?php
declare(strict_types=1);

namespace App\Services\Flow\DTOs;

final class MessageEnvelope
{
    public const TYPE_TEXT = 'text';
    public const TYPE_IMAGE = 'image';
    public const TYPE_VIDEO = 'video';
    public const TYPE_AUDIO = 'audio';
    public const TYPE_DOCUMENT = 'document';
    public const TYPE_LOCATION_REQUEST = 'location_request';
    public const TYPE_BUTTONS = 'buttons';
    public const TYPE_LIST = 'list';
    public const TYPE_TEMPLATE = 'template';

    public function __construct(
        public readonly string $type,
        public readonly ?string $text = null,
        public readonly ?string $mediaUrl = null,
        public readonly ?string $caption = null,
        public readonly ?string $header = null,
        public readonly ?string $footer = null,
        public readonly array $buttons = [],
        public readonly array $listSections = [],
        public readonly ?string $listButton = null,
        public readonly array $metadata = [],
    ) {}

    public static function text(string $text): self
    {
        return new self(type: self::TYPE_TEXT, text: $text);
    }

    public static function image(string $url, ?string $caption = null): self
    {
        return new self(type: self::TYPE_IMAGE, mediaUrl: $url, caption: $caption);
    }

    public static function video(string $url, ?string $caption = null): self
    {
        return new self(type: self::TYPE_VIDEO, mediaUrl: $url, caption: $caption);
    }

    public static function audio(string $url): self
    {
        return new self(type: self::TYPE_AUDIO, mediaUrl: $url);
    }

    public static function document(string $url, ?string $caption = null): self
    {
        return new self(type: self::TYPE_DOCUMENT, mediaUrl: $url, caption: $caption);
    }

    public static function locationRequest(string $text): self
    {
        return new self(type: self::TYPE_LOCATION_REQUEST, text: $text);
    }

    /**
     * @param array<int, array{id: string, title: string}> $buttons
     */
    public static function buttons(string $text, array $buttons, ?string $header = null, ?string $footer = null): self
    {
        return new self(
            type: self::TYPE_BUTTONS,
            text: $text,
            header: $header,
            footer: $footer,
            buttons: $buttons,
        );
    }

    /**
     * @param array<int, array{title: string, rows: array<int, array{id: string, title: string, description?: string}>}> $sections
     */
    public static function list(string $text, array $sections, ?string $button = null, ?string $header = null, ?string $footer = null): self
    {
        return new self(
            type: self::TYPE_LIST,
            text: $text,
            header: $header,
            footer: $footer,
            listSections: $sections,
            listButton: $button,
        );
    }

    public static function template(string $name, string $languageCode, array $components = [], array $metadata = []): self
    {
        return new self(
            type: self::TYPE_TEMPLATE,
            metadata: [
                ...$metadata,
                'template_name' => $name,
                'language_code' => $languageCode,
                'components' => $components,
            ],
        );
    }
}

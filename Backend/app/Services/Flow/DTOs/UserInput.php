<?php
declare(strict_types=1);

namespace App\Services\Flow\DTOs;

final class UserInput
{
    public const KIND_TEXT = 'text';
    public const KIND_BUTTON = 'button';
    public const KIND_LIST_SELECTION = 'list_selection';
    public const KIND_LOCATION = 'location';
    public const KIND_IMAGE = 'image';
    public const KIND_VIDEO = 'video';
    public const KIND_AUDIO = 'audio';
    public const KIND_DOCUMENT = 'document';
    public const KIND_UNKNOWN = 'unknown';

    /**
     * @param array{latitude: float, longitude: float, name?: string|null, address?: string|null}|null $location
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $kind,
        public readonly ?string $text = null,
        public readonly ?string $selectionId = null,
        public readonly ?array $location = null,
        public readonly ?string $mediaUrl = null,
        public readonly ?string $mediaBase64 = null,
        public readonly array $raw = [],
    ) {}
}

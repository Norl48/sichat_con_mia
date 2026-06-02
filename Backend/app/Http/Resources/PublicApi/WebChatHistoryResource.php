<?php
declare(strict_types=1);

namespace App\Http\Resources\PublicApi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WebChatHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->channel_message_id ?? $this->id,
            'message_id' => $this->id,
            'type' => $this->resolveType(),
            'body' => $this->value,
            'media_url' => $this->resolveMediaUrl(),
            'buttons' => $this->resolveButtons(),
            'list_sections' => $this->resolveListSections(),
            'list_button' => $this->resolveListButton(),
            'from' => $this->is_message_by_contact ? 'visitor' : 'bot',
            'sent_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private function resolveType(): string
    {
        if ($this->header_image) {
            return 'image';
        }
        if ($this->header_video) {
            return 'video';
        }
        if ($this->header_audio) {
            return 'audio';
        }
        if ($this->header_document) {
            return 'document';
        }
        if ($this->header_location) {
            return 'location';
        }
        $components = $this->decodedComponents();
        if ($this->looksLikeListSections($components)) {
            return 'list';
        }
        if ($components !== []) {
            return 'buttons';
        }

        return 'text';
    }

    private function resolveMediaUrl(): ?string
    {
        return $this->header_image
            ?: $this->header_video
            ?: $this->header_audio
            ?: $this->header_document
            ?: null;
    }

    private function resolveButtons(): array
    {
        $components = $this->decodedComponents();

        return $this->looksLikeListSections($components) ? [] : $components;
    }

    private function resolveListSections(): array
    {
        $components = $this->decodedComponents();

        return $this->looksLikeListSections($components) ? $components : [];
    }

    private function resolveListButton(): ?string
    {
        return $this->looksLikeListSections($this->decodedComponents()) ? 'Ver opciones' : null;
    }

    private function decodedComponents(): array
    {
        if (!$this->components) {
            return [];
        }

        $decoded = json_decode((string) $this->components, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function looksLikeListSections(array $components): bool
    {
        if ($components === []) {
            return false;
        }

        foreach ($components as $section) {
            if (is_array($section) && array_key_exists('rows', $section)) {
                return true;
            }
        }

        return false;
    }
}

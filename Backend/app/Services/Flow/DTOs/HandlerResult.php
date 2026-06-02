<?php
declare(strict_types=1);

namespace App\Services\Flow\DTOs;

use DateTimeInterface;

final class HandlerResult
{
    public const ACTION_ADVANCE = 'advance';
    public const ACTION_WAIT_INPUT = 'wait_input';
    public const ACTION_PAUSE_UNTIL = 'pause_until';
    public const ACTION_COMPLETE = 'complete';
    public const ACTION_HANDOFF = 'handoff';
    public const ACTION_CANCEL = 'cancel';
    public const ACTION_JUMP = 'jump';

    /**
     * @param array<string, mixed> $contextPatch
     * @param array<string, mixed> $cartPatch
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public readonly string $action,
        public readonly ?int $nextNodeId = null,
        public readonly ?string $sourceHandle = null,
        public readonly ?DateTimeInterface $pauseUntil = null,
        public readonly array $contextPatch = [],
        public readonly array $cartPatch = [],
        public readonly array $metadata = [],
    ) {}

    public static function advance(?string $sourceHandle = null, array $contextPatch = []): self
    {
        return new self(
            action: self::ACTION_ADVANCE,
            sourceHandle: $sourceHandle,
            contextPatch: $contextPatch,
        );
    }

    public static function waitInput(array $contextPatch = []): self
    {
        return new self(
            action: self::ACTION_WAIT_INPUT,
            contextPatch: $contextPatch,
        );
    }

    public static function pauseUntil(DateTimeInterface $until, array $contextPatch = []): self
    {
        return new self(
            action: self::ACTION_PAUSE_UNTIL,
            pauseUntil: $until,
            contextPatch: $contextPatch,
        );
    }

    public static function complete(array $contextPatch = []): self
    {
        return new self(
            action: self::ACTION_COMPLETE,
            contextPatch: $contextPatch,
        );
    }

    public static function handoff(string $reason, array $contextPatch = []): self
    {
        return new self(
            action: self::ACTION_HANDOFF,
            contextPatch: $contextPatch,
            metadata: ['reason' => $reason],
        );
    }

    public static function cancel(string $reason, array $contextPatch = []): self
    {
        return new self(
            action: self::ACTION_CANCEL,
            contextPatch: $contextPatch,
            metadata: ['reason' => $reason],
        );
    }

    public static function jump(int $nodeId, array $contextPatch = []): self
    {
        return new self(
            action: self::ACTION_JUMP,
            nextNodeId: $nodeId,
            contextPatch: $contextPatch,
        );
    }
}

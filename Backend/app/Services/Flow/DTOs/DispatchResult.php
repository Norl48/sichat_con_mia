<?php

declare(strict_types=1);

namespace App\Services\Flow\DTOs;

/**
 * Resultado del dispatch de un mensaje entrante al motor FlowMaker.
 *
 * Reemplaza al bool que devolvia FlowDispatcher::handleIncomingMessage(): un
 * bool colapsaba "ningun trigger matcheo" con "el flujo reviento". Con esto el
 * caller distingue no_match (fallback legacy legitimo) de failed (error real
 * que hay que loguear/mostrar) sin perder el contrato de "lo tomo el flujo".
 */
class DispatchResult
{
    public const STATUS_STARTED = 'started';
    public const STATUS_CONTINUED = 'continued';
    public const STATUS_NO_MATCH = 'no_match';
    public const STATUS_FAILED = 'failed';

    public function __construct(
        public readonly string $status,
        public readonly ?int $executionId = null,
        public readonly ?string $errorMessage = null,
    ) {}

    public static function started(int $executionId): self
    {
        return new self(self::STATUS_STARTED, $executionId);
    }

    public static function continued(int $executionId): self
    {
        return new self(self::STATUS_CONTINUED, $executionId);
    }

    public static function noMatch(): self
    {
        return new self(self::STATUS_NO_MATCH);
    }

    public static function failed(string $errorMessage): self
    {
        return new self(self::STATUS_FAILED, null, $errorMessage);
    }

    /**
     * true si el flujo tomo el mensaje. Equivalente al bool legacy: los callers
     * que solo necesitaban "lo manejo el flujo o caigo al legacy" usan esto.
     */
    public function wasHandled(): bool
    {
        return in_array($this->status, [self::STATUS_STARTED, self::STATUS_CONTINUED], true);
    }
}

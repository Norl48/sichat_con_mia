<?php

declare(strict_types=1);

namespace App\Services\Microsip\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Error generico del puente Microsip (Backend_microsip).
 *
 * Se lanza cuando el puente responde pero algo no cuadra: envelope invalido,
 * dataset ausente, error 4xx, o data vacia donde se esperaba contenido.
 */
class MicrosipBridgeException extends RuntimeException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        private array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Contexto adicional del error (endpoint, params, excerpt de respuesta, etc.).
     *
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}

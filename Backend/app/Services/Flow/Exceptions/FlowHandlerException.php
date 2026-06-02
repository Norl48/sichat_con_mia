<?php
declare(strict_types=1);

namespace App\Services\Flow\Exceptions;

use Throwable;

class FlowHandlerException extends FlowException
{
    public function __construct(
        string $message,
        public readonly int $nodeId,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

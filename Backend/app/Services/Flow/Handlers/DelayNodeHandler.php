<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;

class DelayNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_DELAY;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($input !== null) {
            return HandlerResult::advance();
        }
        $payload = $node->payload ?? [];
        $seconds = (int) ($payload['seconds'] ?? 0);
        if ($seconds <= 0) {
            return HandlerResult::advance();
        }
        $until = now()->addSeconds($seconds);
        return HandlerResult::pauseUntil($until);
    }
}

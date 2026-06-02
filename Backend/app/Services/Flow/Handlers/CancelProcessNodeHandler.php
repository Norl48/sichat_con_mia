<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;

class CancelProcessNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_CANCEL_PROCESS;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $payload = $node->payload ?? [];
        $text = isset($payload['text']) ? $this->interpolate((string) $payload['text'], $execution) : '';
        if ($text !== '') {
            $envelope = MessageEnvelope::text($text);
            $messageId = $this->sendOrFail($execution, $node, $envelope);
            $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        }
        return HandlerResult::cancel($payload['reason'] ?? 'user_or_node_cancelled');
    }
}

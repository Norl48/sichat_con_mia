<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;

class MessageNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_MESSAGE;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $payload = $node->payload ?? [];
        $text = (string) ($payload['text'] ?? '');
        if ($text === '') {
            throw new FlowHandlerException('MessageNodeHandler: payload.text vacío', $node->id);
        }
        $envelope = MessageEnvelope::text($this->interpolate($text, $execution));
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        return HandlerResult::advance();
    }
}

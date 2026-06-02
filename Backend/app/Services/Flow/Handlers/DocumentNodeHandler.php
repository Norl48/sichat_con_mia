<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;

class DocumentNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_DOCUMENT;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $payload = $node->payload ?? [];
        $url = (string) ($payload['media_url'] ?? $node->media_url ?? '');
        if ($url === '') {
            throw new FlowHandlerException('DocumentNodeHandler: media_url vacío', $node->id);
        }
        $caption = isset($payload['caption']) ? $this->interpolate((string) $payload['caption'], $execution) : null;
        $envelope = MessageEnvelope::document($url, $caption);
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        return HandlerResult::advance();
    }
}

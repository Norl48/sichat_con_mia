<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;

class AudioNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_AUDIO;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $payload = $node->payload ?? [];
        $url = (string) ($payload['media_url'] ?? $node->media_url ?? '');
        if ($url === '') {
            throw new FlowHandlerException('AudioNodeHandler: media_url vacío', $node->id);
        }
        $envelope = MessageEnvelope::audio($url);
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        return HandlerResult::advance();
    }
}

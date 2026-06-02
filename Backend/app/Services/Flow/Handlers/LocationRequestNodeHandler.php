<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;

class LocationRequestNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_LOCATION_REQUEST;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($input !== null && $input->kind === UserInput::KIND_LOCATION) {
            $patch = ['last_location' => $input->location];
            return HandlerResult::advance(contextPatch: $patch);
        }

        $payload = $node->payload ?? [];
        $text = $this->interpolate((string) ($payload['text'] ?? 'Por favor comparte tu ubicación.'), $execution);
        $envelope = MessageEnvelope::locationRequest($text);
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        return HandlerResult::waitInput();
    }
}

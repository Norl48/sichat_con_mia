<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;

class WaitInputNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_WAIT_INPUT;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($input === null) {
            $payload = $node->payload ?? [];
            $prompt = isset($payload['text']) ? $this->interpolate((string) $payload['text'], $execution) : '';
            if ($prompt !== '') {
                $envelope = MessageEnvelope::text($prompt);
                $messageId = $this->sendOrFail($execution, $node, $envelope);
                $this->tracker->recordSent($execution, $node, $envelope, $messageId);
            }
            return HandlerResult::waitInput();
        }

        $payload = $node->payload ?? [];
        $patch = ['last_input' => $input->text];
        $variable = $payload['variable_name'] ?? null;
        if (is_string($variable) && $variable !== '') {
            $patch[$variable] = $input->text;
        }
        return HandlerResult::advance(contextPatch: $patch);
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;

class InteractiveListNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_INTERACTIVE_LIST;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($input !== null && $input->kind === UserInput::KIND_LIST_SELECTION) {
            return HandlerResult::advance(
                sourceHandle: $input->selectionId ?? null,
                contextPatch: [
                    'last_list_id' => $input->selectionId,
                    'last_list_title' => $input->text,
                ],
            );
        }

        $payload = $node->payload ?? [];
        $text = $this->interpolate((string) ($payload['text'] ?? ''), $execution);
        if ($text === '') {
            throw new FlowHandlerException('InteractiveListNodeHandler: payload.text vacío', $node->id);
        }
        $sections = $payload['sections'] ?? [];
        if (!is_array($sections) || $sections === []) {
            throw new FlowHandlerException('InteractiveListNodeHandler: payload.sections vacío', $node->id);
        }
        $button = isset($payload['button']) ? (string) $payload['button'] : null;
        $header = isset($payload['header']) ? $this->interpolate((string) $payload['header'], $execution) : null;
        $footer = isset($payload['footer']) ? $this->interpolate((string) $payload['footer'], $execution) : null;

        $envelope = MessageEnvelope::list($text, $sections, $button, $header, $footer);
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        return HandlerResult::waitInput();
    }
}

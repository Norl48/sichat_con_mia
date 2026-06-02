<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;

class InteractiveButtonsNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_INTERACTIVE_BUTTONS;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($input !== null && $input->kind === UserInput::KIND_BUTTON) {
            return HandlerResult::advance(
                sourceHandle: $input->selectionId ?? null,
                contextPatch: [
                    'last_button_id' => $input->selectionId,
                    'last_button_title' => $input->text,
                ],
            );
        }

        $payload = $node->payload ?? [];
        $text = $this->interpolate((string) ($payload['text'] ?? ''), $execution);
        if ($text === '') {
            throw new FlowHandlerException('InteractiveButtonsNodeHandler: payload.text vacío', $node->id);
        }
        $buttons = $payload['buttons'] ?? [];
        if (!is_array($buttons) || $buttons === []) {
            throw new FlowHandlerException('InteractiveButtonsNodeHandler: payload.buttons vacío', $node->id);
        }
        $header = isset($payload['header']) ? $this->interpolate((string) $payload['header'], $execution) : null;
        $footer = isset($payload['footer']) ? $this->interpolate((string) $payload['footer'], $execution) : null;

        $envelope = MessageEnvelope::buttons($text, $buttons, $header, $footer);
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        return HandlerResult::waitInput();
    }
}

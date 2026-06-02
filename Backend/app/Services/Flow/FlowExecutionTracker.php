<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowExecutionStep;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use Throwable;

class FlowExecutionTracker
{
    /**
     * Registra que la ejecución entró a un nodo.
     */
    public function recordEnter(FlowExecution $execution, FlowNode $node, array $data = []): FlowExecutionStep
    {
        return $this->insertStep(
            $execution,
            $node->id,
            $node->type,
            FlowExecutionStep::ACTION_ENTER,
            $data,
        );
    }

    /**
     * Registra que el nodo envió un mensaje al usuario.
     */
    public function recordSent(FlowExecution $execution, FlowNode $node, MessageEnvelope $envelope, string $channelMessageId): FlowExecutionStep
    {
        return $this->insertStep(
            $execution,
            $node->id,
            $node->type,
            FlowExecutionStep::ACTION_SENT,
            [
                'envelope' => [
                    'type' => $envelope->type,
                    'text' => $envelope->text,
                    'media_url' => $envelope->mediaUrl,
                    'caption' => $envelope->caption,
                    'header' => $envelope->header,
                    'footer' => $envelope->footer,
                    'buttons' => $envelope->buttons,
                    'list_sections' => $envelope->listSections,
                    'list_button' => $envelope->listButton,
                    'metadata' => $envelope->metadata,
                ],
                'envelope_type' => $envelope->type,
                'text' => $envelope->text,
                'media_url' => $envelope->mediaUrl,
                'caption' => $envelope->caption,
                'channel_message_id' => $channelMessageId,
            ],
        );
    }

    /**
     * Registra que el nodo está esperando input del usuario.
     */
    public function recordAwaitingInput(FlowExecution $execution, FlowNode $node): FlowExecutionStep
    {
        return $this->insertStep(
            $execution,
            $node->id,
            $node->type,
            FlowExecutionStep::ACTION_AWAITING_INPUT,
            [],
        );
    }

    /**
     * Registra el input recibido del usuario.
     */
    public function recordReceived(FlowExecution $execution, FlowNode $node, UserInput $input): FlowExecutionStep
    {
        return $this->insertStep(
            $execution,
            $node->id,
            $node->type,
            FlowExecutionStep::ACTION_RECEIVED,
            [
                'kind' => $input->kind,
                'text' => $input->text,
                'selection_id' => $input->selectionId,
                'location' => $input->location,
                'media_url' => $input->mediaUrl,
            ],
        );
    }

    /**
     * Registra que la ejecución salió del nodo (avance o fin).
     */
    public function recordExit(FlowExecution $execution, FlowNode $node, ?string $sourceHandle = null): FlowExecutionStep
    {
        return $this->insertStep(
            $execution,
            $node->id,
            $node->type,
            FlowExecutionStep::ACTION_EXIT,
            ['source_handle' => $sourceHandle],
        );
    }

    /**
     * Registra la rama tomada por un nodo condition.
     */
    public function recordConditionBranch(FlowExecution $execution, FlowNode $node, string $branchTaken, array $evaluatedContext): FlowExecutionStep
    {
        return $this->insertStep(
            $execution,
            $node->id,
            $node->type,
            FlowExecutionStep::ACTION_CONDITION_BRANCH,
            [
                'branch' => $branchTaken,
                'evaluated_context' => $evaluatedContext,
            ],
        );
    }

    /**
     * Registra un error ocurrido durante la ejecución del nodo.
     */
    public function recordError(FlowExecution $execution, ?FlowNode $node, Throwable $error): FlowExecutionStep
    {
        return $this->insertStep(
            $execution,
            $node?->id,
            $node?->type ?? 'unknown',
            FlowExecutionStep::ACTION_ERROR,
            [
                'message' => $error->getMessage(),
                'class' => get_class($error),
                'file' => $error->getFile(),
                'line' => $error->getLine(),
            ],
        );
    }

    private function insertStep(FlowExecution $execution, ?int $nodeId, string $nodeType, string $action, array $data): FlowExecutionStep
    {
        $step = new FlowExecutionStep();
        $step->flow_execution_id = $execution->id;
        $step->node_id = $nodeId;
        $step->node_type = $nodeType;
        $step->action = $action;
        $step->data = $data;
        $step->created_at = now();
        $step->save();
        return $step;
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Contact;
use App\Models\Flow\Flow;
use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;
use App\Services\Flow\Exceptions\InvalidFlowStructureException;
use Throwable;

class FlowExecutor
{
    private const MAX_ITERATIONS = 100;

    public function __construct(
        private FlowIntegrationService $integration,
        private FlowResolver $resolver,
        private FlowExecutionTracker $tracker,
    ) {}

    /**
     * Arranca un nuevo flow para el contacto en el canal indicado.
     */
    public function start(
        int $flowId,
        Contact $contact,
        string $channel,
        bool $allowInactive = false,
        array $initialContext = [],
        bool $isSimulation = false,
        ?int $botPhoneId = null,
    ): FlowExecution
    {
        $flow = Flow::findOrFail($flowId);
        if (!$allowInactive && !$flow->is_active) {
            throw new InvalidFlowStructureException("Flow {$flowId} no está activo");
        }
        $startNode = $flow->startNode();
        if ($startNode === null) {
            throw new InvalidFlowStructureException("Flow {$flowId} no tiene un nodo start");
        }

        $execution = new FlowExecution();
        $execution->flow_id = $flow->id;
        $execution->contact_id = $contact->id;
        $execution->current_node_id = $startNode->id;
        $execution->status = FlowExecution::STATUS_ACTIVE;
        $execution->is_simulation = $isSimulation;
        $execution->channel = $channel;
        $execution->bot_phone_id = $botPhoneId;
        $execution->context = $initialContext;
        $execution->cart = [];
        $execution->save();

        return $this->advanceFrom($execution, $startNode, null);
    }

    /**
     * Continúa una ejecución existente con un nuevo input del usuario.
     */
    public function continueWith(FlowExecution $execution, UserInput $input): FlowExecution
    {
        if (!in_array($execution->status, [FlowExecution::STATUS_ACTIVE, FlowExecution::STATUS_AWAITING_INPUT], true)) {
            throw new InvalidFlowStructureException("Ejecución {$execution->id} no está activa (status={$execution->status})");
        }
        if ($execution->current_node_id === null) {
            throw new InvalidFlowStructureException("Ejecución {$execution->id} no tiene current_node_id");
        }
        $currentNode = FlowNode::findOrFail($execution->current_node_id);
        $execution->last_input_at = now();
        $execution->status = FlowExecution::STATUS_ACTIVE;
        $execution->save();
        $this->tracker->recordReceived($execution, $currentNode, $input);

        return $this->advanceFrom($execution, $currentNode, $input);
    }

    /**
     * Loop principal: ejecuta nodos hasta encontrar uno que pause/espere/termine.
     */
    private function advanceFrom(FlowExecution $execution, FlowNode $node, ?UserInput $input): FlowExecution
    {
        $iterations = 0;
        $isResumingAwaitingNode = $input !== null;

        while (true) {
            if (++$iterations > self::MAX_ITERATIONS) {
                throw new InvalidFlowStructureException('possible infinite loop in flow ' . $execution->flow_id);
            }

            if (!$isResumingAwaitingNode) {
                $this->tracker->recordEnter($execution, $node);
            }
            $isResumingAwaitingNode = false;

            try {
                $result = $this->integration->dispatch($execution, $node, $input);
            } catch (FlowHandlerException $e) {
                $this->tracker->recordError($execution, $node, $e);
                $execution->status = FlowExecution::STATUS_FAILED;
                $execution->error_message = $e->getMessage();
                $execution->save();
                throw $e;
            } catch (Throwable $e) {
                $wrapped = new FlowHandlerException($e->getMessage(), $node->id, $e);
                $this->tracker->recordError($execution, $node, $wrapped);
                $execution->status = FlowExecution::STATUS_FAILED;
                $execution->error_message = $e->getMessage();
                $execution->save();
                throw $wrapped;
            }

            $execution->context = $this->mergePatch($execution->context, $result->contextPatch);
            $execution->cart = $this->mergePatch($execution->cart, $result->cartPatch);
            $execution->current_node_id = $node->id;
            $execution->save();

            switch ($result->action) {
                case HandlerResult::ACTION_ADVANCE:
                    $next = $this->resolver->resolveNext($execution, $node, $result);
                    $this->tracker->recordExit($execution, $node, $result->sourceHandle);
                    if ($next === null) {
                        $execution->status = FlowExecution::STATUS_COMPLETED;
                        $execution->current_node_id = null;
                        $execution->save();
                        return $execution;
                    }
                    $node = $next;
                    $input = null;
                    continue 2;

                case HandlerResult::ACTION_JUMP:
                    $this->tracker->recordExit($execution, $node, $result->sourceHandle);
                    $next = $result->nextNodeId !== null ? FlowNode::find($result->nextNodeId) : null;
                    if ($next === null) {
                        throw new InvalidFlowStructureException("jump a nodo inexistente: {$result->nextNodeId}");
                    }
                    $node = $next;
                    $input = null;
                    continue 2;

                case HandlerResult::ACTION_WAIT_INPUT:
                    $this->tracker->recordAwaitingInput($execution, $node);
                    $execution->status = FlowExecution::STATUS_AWAITING_INPUT;
                    $execution->save();
                    return $execution;

                case HandlerResult::ACTION_PAUSE_UNTIL:
                    $execution->status = FlowExecution::STATUS_PAUSED;
                    $execution->paused_until = $result->pauseUntil;
                    $execution->save();
                    return $execution;

                case HandlerResult::ACTION_COMPLETE:
                    $this->tracker->recordExit($execution, $node, $result->sourceHandle);
                    $execution->status = FlowExecution::STATUS_COMPLETED;
                    $execution->save();
                    return $execution;

                case HandlerResult::ACTION_HANDOFF:
                    $this->tracker->recordExit($execution, $node, $result->sourceHandle);
                    $execution->status = FlowExecution::STATUS_HANDOFF;
                    $execution->save();
                    return $execution;

                case HandlerResult::ACTION_CANCEL:
                    $this->tracker->recordExit($execution, $node, $result->sourceHandle);
                    $execution->status = FlowExecution::STATUS_CANCELLED;
                    $execution->save();
                    return $execution;

                default:
                    throw new InvalidFlowStructureException("acción de handler desconocida: {$result->action}");
            }
        }
    }

    /**
     * @param array<string, mixed>|null $current
     * @param array<string, mixed> $patch
     * @return array<string, mixed>
     */
    private function mergePatch(?array $current, array $patch): array
    {
        if (empty($patch)) {
            return $current ?? [];
        }
        return array_replace_recursive($current ?? [], $patch);
    }
}

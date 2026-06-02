<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\FlowExecutionTracker;
use App\Services\Flow\FlowResolver;

class ConditionNodeHandler extends BaseNodeHandler
{
    public function __construct(
        ChannelDriverRegistry $drivers,
        FlowExecutionTracker $tracker,
        private FlowResolver $resolver,
    ) {
        parent::__construct($drivers, $tracker);
    }

    public function type(): string
    {
        return FlowNode::TYPE_CONDITION;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $payload = $node->payload ?? [];
        $context = [
            'context' => $execution->context ?? [],
            'cart' => $execution->cart ?? [],
        ];
        $result = $this->resolver->evaluateCondition($payload, $context);
        $branch = $result ? 'yes' : 'no';
        $this->tracker->recordConditionBranch($execution, $node, $branch, $context);
        return HandlerResult::advance(sourceHandle: $branch);
    }
}

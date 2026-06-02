<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;

class EndNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_END;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        return HandlerResult::complete();
    }
}

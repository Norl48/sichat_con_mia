<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\Contracts\NodeHandler;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\NoHandlerForNodeTypeException;

class FlowIntegrationService
{
    /** @var array<string, NodeHandler> */
    private array $handlers = [];

    /**
     * Registra un handler para el tipo declarado por NodeHandler::type().
     */
    public function registerHandler(NodeHandler $handler): void
    {
        $this->handlers[$handler->type()] = $handler;
    }

    /**
     * Despacha la ejecución del nodo al handler registrado.
     */
    public function dispatch(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $handler = $this->handlers[$node->type] ?? null;
        if ($handler === null) {
            throw new NoHandlerForNodeTypeException("No handler registered for type: {$node->type}");
        }
        return $handler->handle($execution, $node, $input);
    }

    public function hasHandler(string $type): bool
    {
        return isset($this->handlers[$type]);
    }

    /**
     * @return list<string>
     */
    public function registeredTypes(): array
    {
        return array_keys($this->handlers);
    }
}

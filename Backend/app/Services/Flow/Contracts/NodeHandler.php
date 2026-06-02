<?php
declare(strict_types=1);

namespace App\Services\Flow\Contracts;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;

interface NodeHandler
{
    /**
     * Tipo de nodo que este handler atiende. Coincide con una constante FlowNode::TYPE_*.
     */
    public function type(): string;

    /**
     * Ejecuta el nodo dentro de una ejecución activa.
     *
     * @param FlowExecution $execution la ejecución actual
     * @param FlowNode $node nodo a procesar
     * @param UserInput|null $input último input recibido (null cuando se entra por primera vez)
     */
    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult;
}

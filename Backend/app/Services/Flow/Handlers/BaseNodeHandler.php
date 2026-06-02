<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\Contracts\ChannelDriver;
use App\Services\Flow\Contracts\NodeHandler;
use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\Exceptions\FlowHandlerException;
use App\Services\Flow\FlowExecutionTracker;
use Throwable;

abstract class BaseNodeHandler implements NodeHandler
{
    public function __construct(
        protected ChannelDriverRegistry $drivers,
        protected FlowExecutionTracker $tracker,
    ) {}

    protected function driverFor(string $channel): ChannelDriver
    {
        return $this->drivers->get($channel);
    }

    /**
     * Envía por el driver del canal de la ejecución y convierte cualquier
     * error del driver (rechazo de Meta, red) en FlowHandlerException con el
     * nodo que estaba corriendo, para que el motor lo registre y maneje.
     *
     * Nota: la firma incluye FlowExecution (no sólo Contact) porque el canal
     * y el contacto destino viven en la ejecución; el driver se resuelve por
     * $execution->channel.
     */
    protected function sendOrFail(FlowExecution $execution, FlowNode $node, MessageEnvelope $envelope): string
    {
        try {
            return $this->driverFor($execution->channel)->send($execution->contact, $envelope, $execution);
        } catch (FlowHandlerException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new FlowHandlerException($e->getMessage(), $node->id, $e);
        }
    }

    /**
     * Sustituye placeholders {{context.x}} y {{cart.y}} en una cadena.
     */
    protected function interpolate(string $template, FlowExecution $execution): string
    {
        $context = $execution->context ?? [];
        $cart = $execution->cart ?? [];

        return (string) preg_replace_callback(
            '/\{\{\s*(context|cart)\.([\w\.]+)\s*\}\}/',
            function (array $matches) use ($context, $cart): string {
                $source = $matches[1] === 'context' ? $context : $cart;
                $value = data_get($source, $matches[2], '');
                return is_scalar($value) ? (string) $value : '';
            },
            $template,
        );
    }
}

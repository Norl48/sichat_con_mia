<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;

/**
 * Identifica al cliente por el telefono con el que entra el contacto al bot.
 *
 * Si hay match unico en Microsip, lo usa. Si no hay match (o hay varios),
 * cae al cliente por defecto configurado en el propio nodo. Asi el precio y
 * el carrito siempre operan con un cliente valido.
 *
 * Salidas (source_handle): identificado | default | sin_cliente | microsip_error
 */
class IdentificarClienteHandler extends AbstractMicrosipHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_IDENTIFICAR_CLIENTE;
    }

    protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $payload = $node->payload ?? [];
        $telefono = $this->normalizePhone((string) ($execution->contact->phone ?? ''));

        $cliente = null;
        if ($telefono !== '') {
            $items = $this->connector->clientes(telefono: $telefono, pageSize: 5)['items'] ?? [];
            if (count($items) === 1) {
                $cliente = $items[0];
            }
        }

        if ($cliente !== null) {
            return HandlerResult::advance('identificado', [
                'cliente_id' => (int) ($cliente['clienteId'] ?? 0),
                'cliente_nombre' => $cliente['nombre'] ?? null,
                'cliente_clave' => $cliente['clave'] ?? null,
                // vendedorId vive en CLIENTES.VENDEDOR_ID; lo necesita Crear pedido.
                'cliente_vendedor_id' => $cliente['vendedorId'] ?? null,
                'cliente_origen' => 'match',
            ]);
        }

        $defaultId = $payload['cliente_default_id'] ?? null;
        if (is_numeric($defaultId)) {
            $vendedorDefault = $payload['cliente_default_vendedor_id'] ?? null;

            return HandlerResult::advance('default', [
                'cliente_id' => (int) $defaultId,
                'cliente_nombre' => null,
                'cliente_clave' => null,
                'cliente_vendedor_id' => is_numeric($vendedorDefault) ? (int) $vendedorDefault : null,
                'cliente_origen' => 'default',
            ]);
        }

        return HandlerResult::advance('sin_cliente', [
            'cliente_id' => null,
            'cliente_origen' => 'none',
        ]);
    }

    /**
     * Microsip guarda telefonos locales; el de WhatsApp suele traer lada de
     * pais. La busqueda es CONTAINING, asi que mandamos los ultimos 10 digitos.
     */
    private function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        return mb_strlen($digits) > 10 ? mb_substr($digits, -10) : $digits;
    }
}

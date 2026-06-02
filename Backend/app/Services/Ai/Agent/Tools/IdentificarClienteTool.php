<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;

/**
 * Identifica al cliente por el telefono con el que entra el contacto.
 * Mismo criterio que IdentificarClienteHandler: match unico por telefono.
 */
class IdentificarClienteTool extends AbstractMicrosipAgentTool
{
    public function name(): string
    {
        return 'identificar_cliente';
    }

    public function description(): string
    {
        return 'Identifica al cliente por su numero de WhatsApp para personalizar precios. '
            . 'Usala una vez al inicio antes de cotizar.';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => (object) [], 'required' => []];
    }

    public function execute(array $arguments, AgentContext $context): array
    {
        // El nodo ya resuelve el cliente al iniciar (match telefono -> default).
        // Si ya hay uno, se refleja para no devolver "no encontrado" en falso.
        $ctx = $context->context();
        $yaResuelto = (int) ($ctx['cliente_id'] ?? 0);
        if ($yaResuelto > 0) {
            return [
                'encontrado' => true,
                'cliente_id' => $yaResuelto,
                'nombre' => $ctx['cliente_nombre'] ?? null,
                'clave' => $ctx['cliente_clave'] ?? null,
                'vendedor_id' => $ctx['cliente_vendedor_id'] ?? null,
                'origen' => $ctx['cliente_origen'] ?? 'match',
            ];
        }

        $telefono = $this->normalizePhone((string) ($context->execution->contact->phone ?? ''));
        if ($telefono === '') {
            return ['encontrado' => false, 'motivo' => 'sin telefono'];
        }

        $items = $this->connector->clientes(telefono: $telefono, pageSize: 5)['items'] ?? [];
        if (count($items) !== 1) {
            return ['encontrado' => false, 'coincidencias' => count($items)];
        }

        $cliente = $items[0];
        $clienteId = (int) ($cliente['clienteId'] ?? 0);

        // Persistir en el contexto (mismas claves que IdentificarClienteHandler)
        // para que consultar_precio y crear_pedido operen con este cliente.
        $ctx = $context->execution->context ?? [];
        $ctx['cliente_id'] = $clienteId;
        $ctx['cliente_nombre'] = $cliente['nombre'] ?? null;
        $ctx['cliente_clave'] = $cliente['clave'] ?? null;
        $ctx['cliente_vendedor_id'] = $cliente['vendedorId'] ?? null;
        $ctx['cliente_origen'] = 'match';
        $context->execution->context = $ctx;

        return [
            'encontrado' => true,
            'cliente_id' => $clienteId,
            'nombre' => $cliente['nombre'] ?? null,
            'clave' => $cliente['clave'] ?? null,
            'vendedor_id' => $cliente['vendedorId'] ?? null,
        ];
    }
}

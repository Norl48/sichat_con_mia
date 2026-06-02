<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\Exceptions\FlowHandlerException;
use App\Services\Flow\FlowExecutionTracker;
use App\Services\Flow\Handlers\BaseNodeHandler;

class MicrosipMockHandler extends BaseNodeHandler
{
    public function __construct(
        ChannelDriverRegistry $drivers,
        FlowExecutionTracker $tracker,
        private string $nodeType,
    ) {
        parent::__construct($drivers, $tracker);
    }

    public function type(): string
    {
        return $this->nodeType;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($execution->channel !== 'simulation' || ($execution->context['simulation_mode'] ?? 'mock') !== 'mock') {
            throw new FlowHandlerException("Handler Microsip real no implementado para {$node->type}", $node->id);
        }

        $envelope = $this->buildMockEnvelope($node);
        if ($envelope !== null) {
            $messageId = $this->sendOrFail($execution, $node, $envelope);
            $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        }

        $contextPatch = $this->buildContextPatch($node);
        $cartPatch = $this->buildCartPatch($node, $execution);

        return new HandlerResult(
            action: HandlerResult::ACTION_ADVANCE,
            contextPatch: $contextPatch,
            cartPatch: $cartPatch,
        );
    }

    private function buildMockEnvelope(FlowNode $node): ?MessageEnvelope
    {
        return match ($node->type) {
            'microsip_articulo_picker' => MessageEnvelope::list(
                '[MOCK] Te muestro el catalogo:',
                [[
                    'title' => 'Ferreteria',
                    'rows' => [
                        ['id' => 'art:1', 'title' => 'Tornillo M8x40', 'description' => '$6.80 c/u'],
                        ['id' => 'art:2', 'title' => 'Tornillo M8x60', 'description' => '$8.90 c/u'],
                    ],
                ]],
                'Ver opciones',
            ),
            'microsip_buscar_articulo' => MessageEnvelope::text('[MOCK] Que articulo buscas? (modo mock)'),
            'microsip_mostrar_articulo' => MessageEnvelope::text('[MOCK] Tornillo M8x40 - $6.80 - Stock: 1200 piezas'),
            'microsip_agregar_carrito' => MessageEnvelope::text('[MOCK] Agregado al carrito'),
            'microsip_show_cart' => MessageEnvelope::text("[MOCK] Carrito:\n5x Tornillo M8x40 - $34.00\n2x Tornillo M8x60 - $17.80\nTotal: $51.80"),
            'microsip_identificar_cliente' => MessageEnvelope::text('[MOCK] Cliente identificado: Construcciones FNT'),
            'microsip_consulta_saldo' => MessageEnvelope::text('[MOCK] Saldo: $0.00 | Credito disponible: $50,000.00'),
            'microsip_check_stock' => MessageEnvelope::text('[MOCK] Stock disponible: 1200 piezas en Almacen Centro'),
            'microsip_crear_pedido' => MessageEnvelope::text('[MOCK] Pedido creado con folio P-2026-MOCK-001'),
            'microsip_crear_remision' => MessageEnvelope::text('[MOCK] Remision creada con folio R-2026-MOCK-001'),
            'microsip_crear_factura' => MessageEnvelope::text('[MOCK] Factura creada con folio F-2026-MOCK-001'),
            'microsip_venta_mostrador' => MessageEnvelope::text('[MOCK] Venta mostrador registrada: VM-2026-MOCK-001'),
            default => null,
        };
    }

    private function buildContextPatch(FlowNode $node): array
    {
        return match ($node->type) {
            'microsip_identificar_cliente' => ['cliente_id' => 9999, 'nombre_cliente' => 'Construcciones FNT (MOCK)'],
            'microsip_articulo_picker', 'microsip_buscar_articulo', 'microsip_mostrar_articulo' => ['articulo_id' => 1],
            'microsip_crear_pedido' => ['folio_creado' => 'P-2026-MOCK-001'],
            'microsip_crear_remision' => ['folio_creado' => 'R-2026-MOCK-001'],
            'microsip_crear_factura' => ['folio_creado' => 'F-2026-MOCK-001'],
            default => [],
        };
    }

    private function buildCartPatch(FlowNode $node, FlowExecution $execution): array
    {
        if ($node->type !== 'microsip_agregar_carrito') {
            return [];
        }

        $cart = $execution->cart ?? ['items' => [], 'total' => 0];
        $cart['items'][] = [
            'articulo_id' => 1,
            'nombre' => 'Tornillo M8x40 MOCK',
            'cantidad' => 1,
            'precio' => 6.80,
        ];
        $cart['total'] = array_sum(array_map(
            fn ($item) => ((float) ($item['precio'] ?? 0)) * ((int) ($item['cantidad'] ?? 1)),
            $cart['items'],
        ));

        return $cart;
    }
}

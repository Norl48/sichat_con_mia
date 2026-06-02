<?php

declare(strict_types=1);

namespace App\Services\Microsip\Live;

use App\Services\Microsip\Exceptions\MicrosipBridgeException;
use App\Services\Microsip\MicrosipBotClient;

/**
 * Precios que NO se cachean: dependen del cliente y/o de impuestos vigentes,
 * asi que siempre se piden en vivo al puente Microsip.
 */
class MicrosipPriceService
{
    public function __construct(
        private MicrosipBotClient $client,
    ) {}

    /**
     * Precio que aplica a un cliente para un articulo (SP GET_PRECIO_ARTCLI).
     *
     * @return array{precio_unitario: float, nombre_precio: string, moneda_cliente_id: int, precio_unit_orig: float, moneda_precio_orig_id: int, warning?: string}
     */
    public function priceForClient(int $clienteId, int $articuloId, ?string $fechaVenta = null, int $sucursalId = 0): array
    {
        $dataset = $this->client->precioArticuloCliente($clienteId, $articuloId, $fechaVenta, $sucursalId);
        $data = $dataset['data'] ?? [];

        if (empty($data)) {
            throw new MicrosipBridgeException(
                "Puente Microsip devolvio data vacio para precio cliente {$clienteId} articulo {$articuloId}"
            );
        }

        return $data + (isset($dataset['warning']) ? ['warning' => $dataset['warning']] : []);
    }

    /**
     * Aplica impuestos a un precio (SP PRECIO_CON_IMPTO_SI).
     * Operacion 'P' = poner impuestos (sin -> con). 'Q' = quitar.
     */
    public function priceWithTaxes(int $articuloId, float $precio, string $operation = 'P', array $options = []): float
    {
        $dataset = $this->client->precioConImpuestos($articuloId, $precio, $operation, $options);
        return (float) ($dataset['data']['precio'] ?? 0);
    }

    /**
     * Compone los dos anteriores: precio del cliente + impuestos en una operacion.
     * Es lo que el bot usa para mostrar el precio final antes de cerrar carrito.
     *
     * @return array{precio_sin_impuestos: float, precio_con_impuestos: float, nombre_lista: string, moneda_id: int, warning: ?string}
     */
    public function finalPriceForClient(int $clienteId, int $articuloId, ?string $fechaVenta = null, int $sucursalId = 0): array
    {
        $base = $this->priceForClient($clienteId, $articuloId, $fechaVenta, $sucursalId);
        $withTax = $this->priceWithTaxes($articuloId, (float) $base['precio_unitario'], 'P', [
            'sucursal_id' => $sucursalId,
        ]);

        return [
            'precio_sin_impuestos' => (float) $base['precio_unitario'],
            'precio_con_impuestos' => $withTax,
            'nombre_lista' => $base['nombre_precio'] ?? null,
            'moneda_id' => $base['moneda_cliente_id'] ?? null,
            'warning' => $base['warning'] ?? null,
        ];
    }
}

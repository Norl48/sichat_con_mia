<?php

declare(strict_types=1);

namespace App\Services\Microsip\Exceptions;

/**
 * El puente Microsip esta caido o inaccesible (timeout, 5xx, connection refused).
 *
 * El bot debe atrapar esta excepcion especificamente para degradar con gracia:
 * puede seguir operando con el cache local stale y, si necesita un dato en vivo
 * (precio por cliente, identificacion), responder al usuario que el inventario
 * esta temporalmente sin conexion en lugar de reventar.
 */
class MicrosipBridgeUnavailableException extends MicrosipBridgeException
{
}

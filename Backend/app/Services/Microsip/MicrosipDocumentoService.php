<?php
declare(strict_types=1);

namespace App\Services\Microsip;

use App\Models\Microsip\MicrosipDocumento;
use App\Services\Microsip\Connector\MicrosipConnectorClient;
use App\Services\Microsip\Exceptions\MicrosipBridgeException;
use App\Services\Microsip\Exceptions\MicrosipBridgeUnavailableException;
use Illuminate\Support\Facades\Log;

/**
 * Aplica documentos en Microsip y deja bitacora en microsip_documentos.
 *
 * Centraliza el envio + el folio + la persistencia para que el handler del
 * flujo, el modulo admin y el job de reintento usen exactamente la misma
 * logica (sobre todo: el folio se RE-consulta en cada intento porque
 * GET_SIGFOL_VE solo lee y un folio puede quedar tomado).
 */
class MicrosipDocumentoService
{
    public function __construct(
        private MicrosipConnectorClient $connector,
    ) {}

    /**
     * Registra y aplica un pedido. El $body NO debe traer folio (se resuelve
     * en cada intento). $meta: serie, cliente_id, contact_id, flow_execution_id.
     */
    public function aplicarPedido(array $body, string $serie, array $meta = []): MicrosipDocumento
    {
        $doc = MicrosipDocumento::create([
            'tipo' => MicrosipDocumento::TIPO_PEDIDO,
            'estatus' => MicrosipDocumento::ESTATUS_PENDIENTE,
            'serie' => $serie,
            'cliente_id' => $meta['cliente_id'] ?? null,
            'contact_id' => $meta['contact_id'] ?? null,
            'flow_execution_id' => $meta['flow_execution_id'] ?? null,
            'payload' => $body,
        ]);

        $this->intentar($doc);

        return $doc->refresh();
    }

    /**
     * Reintenta un documento que no esta enviado (boton admin o job).
     */
    public function reenviar(MicrosipDocumento $doc): MicrosipDocumento
    {
        if ($doc->estatus === MicrosipDocumento::ESTATUS_ENVIADO) {
            return $doc;
        }

        $this->intentar($doc);

        return $doc->refresh();
    }

    private function intentar(MicrosipDocumento $doc): void
    {
        // Se persiste el intento de una vez: aunque algo explote despues, el
        // documento nunca queda en 'pendiente' con intentos 0 sin motivo.
        $doc->intentos = (int) $doc->intentos + 1;
        $doc->ultimo_intento_at = now();
        $doc->save();

        if ($doc->tipo !== MicrosipDocumento::TIPO_PEDIDO) {
            $doc->estatus = MicrosipDocumento::ESTATUS_ERROR;
            $doc->error_codigo = 'NO_IMPLEMENTADO';
            $doc->error_mensaje = "Tipo '{$doc->tipo}' aun no implementado en el connector";
            $doc->save();

            return;
        }

        try {
            $this->intentarPedido($doc);
        } catch (\Throwable $e) {
            // Red de seguridad: cualquier error inesperado queda registrado y
            // visible en el modulo (nunca un pendiente silencioso).
            Log::error("Error inesperado en documento Microsip #{$doc->id}: " . $e->getMessage());
            $doc->estatus = MicrosipDocumento::ESTATUS_ERROR;
            $doc->error_codigo = 'ERROR_INESPERADO';
            $doc->error_mensaje = $e->getMessage();
            $doc->save();
            $this->abortarSilencioso();
        }
    }

    private function intentarPedido(MicrosipDocumento $doc): void
    {
        // El connector arma el folio a partir de serie + tipoDocto del body
        // (ya no se pide /folios/siguiente ni se manda 'folio').
        try {
            $resultado = $this->connector->crearPedido($doc->payload ?? []);

            $doc->estatus = MicrosipDocumento::ESTATUS_ENVIADO;
            $doc->folio = (string) ($resultado['folio'] ?? '');
            $doc->documento_id = $resultado['documentoId'] ?? null;
            $doc->respuesta = $resultado;
            $doc->error_codigo = null;
            $doc->error_mensaje = null;
            $doc->save();
        } catch (MicrosipBridgeUnavailableException $e) {
            // Connector caido: transitorio -> pendiente, lo reintenta el job.
            $doc->estatus = MicrosipDocumento::ESTATUS_PENDIENTE;
            $doc->error_codigo = 'CONNECTOR_DOWN';
            $doc->error_mensaje = $e->getMessage();
            $doc->save();
            $this->abortarSilencioso();
        } catch (MicrosipBridgeException $e) {
            $this->marcarError($doc, $e);
            $this->abortarSilencioso();
        }
    }

    private function marcarError(MicrosipDocumento $doc, MicrosipBridgeException $e): void
    {
        $ctx = $e->context();
        $doc->estatus = MicrosipDocumento::ESTATUS_ERROR;
        $doc->error_codigo = $ctx['error']['errorCode'] ?? null;
        $doc->error_mensaje = $e->getMessage();
        $doc->save();
    }

    private function abortarSilencioso(): void
    {
        try {
            $this->connector->abortarVenta();
        } catch (\Throwable $e) {
            Log::warning('No se pudo abortar el documento de ventas: ' . $e->getMessage());
        }
    }
}

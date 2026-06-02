<?php
declare(strict_types=1);

namespace App\Services\Microsip;

use App\Models\Microsip\MicrosipAuthorizer;
use App\Models\Microsip\MicrosipAuthorizationRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Máquina de estados para las solicitudes de autorización Microsip.
 *
 * Responsabilidades:
 *   - Validar que la solicitud pueda recibir una respuesta.
 *   - Validar que el autorizador exista y esté activo.
 *   - Actualizar el estatus y los campos de auditoría en la BD.
 *   - Registrar en log la acción realizada.
 *
 * NO envía mensajes WhatsApp (eso es responsabilidad del llamador:
 * MicrosipAuthorizationApiController o WhatsappWebhookController).
 * Esta separación permite que ambos contextos controlen qué mensajes
 * envían sin acoplar el servicio de negocio al canal de comunicación.
 *
 * Devuelve un array de resultado con las claves:
 *   success    bool
 *   reason     string   (solo cuando success=false)
 *   mensaje    string
 *   http_code  int
 *   solicitud  MicrosipAuthorizationRequest|null
 */
class MicrosipAuthorizationResponderService
{
    // Reasons para success=false
    public const REASON_NOT_FOUND         = 'not_found';
    public const REASON_YA_ATENDIDA       = 'ya_atendida';
    public const REASON_EXPIRADA          = 'expirada';
    public const REASON_AUTHORIZER_INVALIDO = 'authorizer_invalido';

    /**
     * Procesa la respuesta a una solicitud de autorización.
     *
     * @param string      $uuid          UUID de la solicitud.
     * @param string      $accion        AUTORIZADO | RECHAZADO
     * @param int|null    $authorizerId  Requerido para AUTORIZADO; en RECHAZADO
     *                                   es opcional (API) o provisto (webhook).
     * @param string|null $mensaje       Texto libre de respuesta.
     * @param string|null $ip            IP de quien ejecuta la acción.
     * @param string|null $userAgent     User-Agent de quien ejecuta la acción.
     *
     * @return array{success: bool, reason?: string, mensaje: string, http_code: int, solicitud: MicrosipAuthorizationRequest|null}
     */
    public function responder(
        string $uuid,
        string $accion,
        ?int $authorizerId,
        ?string $mensaje,
        ?string $ip,
        ?string $userAgent
    ): array {
        // DB::transaction + lockForUpdate elimina la race condition de doble respuesta.
        // Si dos supervisores pulsan el botón simultáneamente:
        //   - El primero adquiere el lock, actualiza la solicitud y libera.
        //   - El segundo espera, lee estatus != PENDIENTE y retorna ya_atendida.
        // Las devoluciones con fail() dentro de la transacción son normales
        // (no lanzan excepción → la transacción se confirma vacía, sin cambios).
        return DB::transaction(function () use ($uuid, $accion, $authorizerId, $mensaje, $ip, $userAgent): array {

            $solicitud = MicrosipAuthorizationRequest::where('solicitud_uuid', $uuid)
                ->lockForUpdate()
                ->first();

            if (!$solicitud) {
                return $this->fail(self::REASON_NOT_FOUND, 'Solicitud no encontrada.', 404);
            }

            if (!$solicitud->puedeResponder()) {
                $reason = $solicitud->estatus === MicrosipAuthorizationRequest::ESTATUS_EXPIRADO
                    ? self::REASON_EXPIRADA
                    : self::REASON_YA_ATENDIDA;

                return $this->fail(
                    $reason,
                    "La solicitud ya fue atendida. Estatus actual: {$solicitud->estatus}.",
                    422,
                    $solicitud
                );
            }

            // Validar autorizador cuando se provee
            $authorizer        = null;
            $nombreAutorizador = null;

            if ($authorizerId !== null) {
                $authorizer = MicrosipAuthorizer::find($authorizerId);

                if (!$authorizer || !$authorizer->activo) {
                    return $this->fail(
                        self::REASON_AUTHORIZER_INVALIDO,
                        'El autorizador no existe o está inactivo.',
                        422,
                        $solicitud
                    );
                }

                $nombreAutorizador = $authorizer->nombre;
            }

            $solicitud->update([
                'estatus'              => $accion,
                'authorizer_id'        => $authorizerId,
                'autorizado_por'       => $nombreAutorizador,
                'fecha_respuesta'      => now(),
                'mensaje_respuesta'    => $mensaje,
                'ip_respuesta'         => $ip,
                'user_agent_respuesta' => $userAgent,
            ]);

            Log::info('microsip_auth: solicitud respondida', [
                'solicitud_id'  => $solicitud->id,
                'uuid'          => $uuid,
                'accion'        => $accion,
                'authorizer_id' => $authorizerId,
                'ip'            => $ip,
            ]);

            return [
                'success'    => true,
                'mensaje'    => "Solicitud {$accion} correctamente.",
                'http_code'  => 200,
                'solicitud'  => $solicitud->fresh(),
                'authorizer' => $authorizer,
            ];
        });
    }

    // -------------------------------------------------------------------------
    // Helpers privados
    // -------------------------------------------------------------------------

    private function fail(
        string $reason,
        string $mensaje,
        int $httpCode,
        ?MicrosipAuthorizationRequest $solicitud = null
    ): array {
        return [
            'success'   => false,
            'reason'    => $reason,
            'mensaje'   => $mensaje,
            'http_code' => $httpCode,
            'solicitud' => $solicitud,
            'authorizer' => null,
        ];
    }
}

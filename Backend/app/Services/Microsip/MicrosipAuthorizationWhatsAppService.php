<?php
declare(strict_types=1);

namespace App\Services\Microsip;

use App\Models\Microsip\MicrosipAuthorizer;
use App\Models\Microsip\MicrosipAuthorizationRequest;
use App\Models\Microsip\MicrosipEquipment;
use App\Models\WaTemplate;
use App\Services\Whatsapp\WhatsAppSender;
use Illuminate\Support\Facades\Log;

/**
 * Envía mensajes WhatsApp relacionados con el módulo de autorizaciones Microsip.
 *
 * Responsabilidades:
 *   - notificarAutorizadores(): mensaje inicial con botones a todos los activos.
 *   - enviarConfirmacion(): texto al autorizador que respondió.
 *   - enviarYaFueAtendida(): aviso a quien intentó responder tarde.
 *   - enviarNoAutorizado(): aviso cuando el teléfono no coincide con ningún autorizador.
 *
 * No contiene lógica de negocio (cambios de estatus, validaciones de BD).
 * Usa WhatsAppSender — el mismo servicio validado en producción para FlowBuilder,
 * el carrito admin y los demás módulos. No se crea un cliente HTTP nuevo.
 *
 * Formato del button_id embebido en los botones de autorización:
 *   msip_auth_{solicitud_uuid}_{AUTORIZADO|RECHAZADO}_{authorizer_id}
 *
 * El WebhookController parsea este ID para identificar la solicitud,
 * la acción y el autorizador sin necesidad de estado en sesión.
 */
class MicrosipAuthorizationWhatsAppService
{
    private const BUTTON_PREFIX     = 'msip_auth_';
    private const HEADER_TEXTO      = '🚨 Autorización Microsip';
    private const TITULO_AUTORIZAR  = '✅ Autorizar';
    private const TITULO_RECHAZAR   = '❌ Rechazar';

    public function __construct(private WhatsAppSender $sender) {}

    // -------------------------------------------------------------------------
    // Envío inicial
    // -------------------------------------------------------------------------

    /**
     * Envía la solicitud pendiente a los autorizadores del grupo al que pertenece el equipo.
     * Un fallo en un autorizador no detiene el envío a los demás.
     */
    public function notificarAutorizadores(MicrosipAuthorizationRequest $solicitud): void
    {
        $equipo = MicrosipEquipment::with('group.authorizers')->findByHostname($solicitud->equipo);

        if (!$equipo) {
            Log::warning('microsip_auth: equipo no encontrado al notificar, no se enviarán WA', [
                'solicitud_id' => $solicitud->id,
                'equipo'       => $solicitud->equipo,
            ]);
            return;
        }

        $autorizadores = $equipo->group->authorizers()->where('activo', true)->get();

        if ($autorizadores->isEmpty()) {
            Log::warning('microsip_auth: el grupo no tiene autorizadores activos', [
                'solicitud_id' => $solicitud->id,
                'group_id'     => $equipo->group_id,
            ]);
            return;
        }

        foreach ($autorizadores as $autorizador) {
            try {
                $this->enviarSolicitudAAutorizador($autorizador, $solicitud);
            } catch (\Throwable $e) {
                Log::error('microsip_auth: fallo al enviar WA a autorizador', [
                    'authorizer_id' => $autorizador->id,
                    'solicitud_id'  => $solicitud->id,
                    'telefono'      => $autorizador->telefono_whatsapp,
                    'error'         => $e->getMessage(),
                ]);
            }
        }
    }

    // -------------------------------------------------------------------------
    // Mensajes de respuesta al autorizador
    // -------------------------------------------------------------------------

    /**
     * Confirma al autorizador que su acción fue registrada.
     */
    public function enviarConfirmacion(
        MicrosipAuthorizer $autorizador,
        MicrosipAuthorizationRequest $solicitud,
        string $accion
    ): void {
        if ($accion === MicrosipAuthorizationRequest::ESTATUS_AUTORIZADO) {
            $texto = "✅ Autorización aprobada.\n"
                . "Solicitud #{$solicitud->id}\n"
                . "Autorizador: {$autorizador->nombre}";
        } else {
            $texto = "❌ Autorización rechazada.\n"
                . "Solicitud #{$solicitud->id}\n"
                . "Autorizador: {$autorizador->nombre}";
        }

        $this->sender->sendText($autorizador->telefono_whatsapp, $texto);

        Log::info('microsip_auth: confirmacion WA enviada', [
            'authorizer_id' => $autorizador->id,
            'solicitud_id'  => $solicitud->id,
            'accion'        => $accion,
        ]);
    }

    /**
     * Avisa que la solicitud ya fue atendida por otro autorizador.
     */
    public function enviarYaFueAtendida(string $toPhone, MicrosipAuthorizationRequest $solicitud): void
    {
        $texto = "⚠️ Esta solicitud ya fue atendida.\n"
            . "Estatus actual: {$solicitud->estatus}";

        try {
            $this->sender->sendText($toPhone, $texto);
        } catch (\Throwable $e) {
            Log::error('microsip_auth: fallo al enviar ya_fue_atendida WA', [
                'telefono'     => $toPhone,
                'solicitud_id' => $solicitud->id,
                'error'        => $e->getMessage(),
            ]);
        }
    }

    /**
     * Avisa que la solicitud expiró antes de ser respondida.
     */
    public function enviarExpirada(string $toPhone, MicrosipAuthorizationRequest $solicitud): void
    {
        $texto = "⏱️ Esta solicitud ya expiró y no puede responderse.\n"
            . "Solicitud #{$solicitud->id}";

        try {
            $this->sender->sendText($toPhone, $texto);
        } catch (\Throwable $e) {
            Log::error('microsip_auth: fallo al enviar expirada WA', [
                'telefono'     => $toPhone,
                'solicitud_id' => $solicitud->id,
                'error'        => $e->getMessage(),
            ]);
        }
    }

    /**
     * Avisa a quien responde que su teléfono no está registrado como autorizador
     * o que no coincide con el autorizador esperado.
     */
    public function enviarNoAutorizado(string $toPhone): void
    {
        try {
            $this->sender->sendText(
                $toPhone,
                '⛔ No tienes permiso para responder esta solicitud.'
            );
        } catch (\Throwable $e) {
            Log::error('microsip_auth: fallo al enviar no_autorizado WA', [
                'telefono' => $toPhone,
                'error'    => $e->getMessage(),
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Helpers públicos
    // -------------------------------------------------------------------------

    /**
     * Construye el button_id embebido en cada botón.
     * El WebhookController usa este mismo formato para parsear la respuesta.
     */
    public static function buildButtonId(string $uuid, string $accion, int $authorizerId): string
    {
        return self::BUTTON_PREFIX . "{$uuid}_{$accion}_{$authorizerId}";
    }

    /**
     * Indica si un button_reply.id pertenece a este módulo.
     */
    public static function isMicrosipAuthButton(string $btnId): bool
    {
        return str_starts_with($btnId, self::BUTTON_PREFIX);
    }

    // -------------------------------------------------------------------------
    // Privados
    // -------------------------------------------------------------------------

    private function enviarSolicitudAAutorizador(
        MicrosipAuthorizer $autorizador,
        MicrosipAuthorizationRequest $solicitud
    ): void {
        $telefono = $autorizador->telefono_whatsapp;

        // Configurar el número de envío del autorizador (o principal si no tiene asignado).
        $botPhone = $autorizador->resolverBotPhone();
        if ($botPhone) {
            $this->sender->usingCredentials(
                $botPhone->getAccessToken(),
                $botPhone->phone_number_id,
                $botPhone->api_version ?? null
            );
        }

        // Enviar screenshot primero (independiente del canal de notificación)
        if ($solicitud->screenshot_path) {
            try {
                $url = asset('storage/' . $solicitud->screenshot_path);
                $this->sender->sendImage(
                    $telefono,
                    $url,
                    "Evidencia - Solicitud #{$solicitud->id}"
                );
            } catch (\Throwable $e) {
                Log::warning('microsip_auth: fallo al enviar screenshot WA', [
                    'authorizer_id' => $autorizador->id,
                    'solicitud_id'  => $solicitud->id,
                    'error'         => $e->getMessage(),
                ]);
            }
        }

        // Usar la plantilla asignada al autorizador (supera la restricción 24h de Meta).
        // Si no tiene plantilla asignada o no está aprobada, cae al mensaje interactivo libre.
        $plantilla = $this->obtenerPlantillaParaAutorizador($autorizador);

        if ($plantilla) {
            $this->enviarConPlantilla($telefono, $solicitud, $autorizador, $plantilla);
        } else {
            $this->enviarConMensajeInteractivo($telefono, $solicitud, $autorizador);
        }

        Log::info('microsip_auth: notificacion WA enviada', [
            'authorizer_id' => $autorizador->id,
            'solicitud_id'  => $solicitud->id,
            'telefono'      => $telefono,
            'via'           => $plantilla ? 'plantilla:'.$plantilla->name : 'interactivo',
        ]);
    }

    /**
     * Envía usando una plantilla aprobada de Meta.
     * Los payloads de los botones son dinámicos: incluyen UUID + authorizer_id,
     * por lo que el webhook los parsea igual que con mensajes interactivos.
     *
     * Estructura de componentes según la spec de Meta Cloud API:
     *   - body: parámetros posicionales {{1}}…{{4}}
     *   - button[0]: quick_reply payload = AUTORIZADO
     *   - button[1]: quick_reply payload = RECHAZADO
     */
    private function enviarConPlantilla(
        string $telefono,
        MicrosipAuthorizationRequest $solicitud,
        MicrosipAuthorizer $autorizador,
        WaTemplate $plantilla
    ): void {
        $components = [
            [
                'type'       => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => $solicitud->usuario_windows],
                    ['type' => 'text', 'text' => $solicitud->equipo],
                    ['type' => 'text', 'text' => $solicitud->comentario ?: '—'],
                    ['type' => 'text', 'text' => $solicitud->fecha_solicitud->format('d/m/Y H:i')],
                ],
            ],
            [
                'type'       => 'button',
                'sub_type'   => 'quick_reply',
                'index'      => '0',
                'parameters' => [[
                    'type'    => 'payload',
                    'payload' => self::buildButtonId($solicitud->solicitud_uuid, 'AUTORIZADO', $autorizador->id),
                ]],
            ],
            [
                'type'       => 'button',
                'sub_type'   => 'quick_reply',
                'index'      => '1',
                'parameters' => [[
                    'type'    => 'payload',
                    'payload' => self::buildButtonId($solicitud->solicitud_uuid, 'RECHAZADO', $autorizador->id),
                ]],
            ],
        ];

        $this->sender->sendTemplate($telefono, $plantilla->name, $plantilla->language, $components);
    }

    /**
     * Fallback: mensaje interactivo libre (solo funciona dentro de la ventana de 24h).
     */
    private function enviarConMensajeInteractivo(
        string $telefono,
        MicrosipAuthorizationRequest $solicitud,
        MicrosipAuthorizer $autorizador
    ): void {
        $botones = [
            [
                'id'    => self::buildButtonId($solicitud->solicitud_uuid, 'AUTORIZADO', $autorizador->id),
                'title' => self::TITULO_AUTORIZAR,
            ],
            [
                'id'    => self::buildButtonId($solicitud->solicitud_uuid, 'RECHAZADO', $autorizador->id),
                'title' => self::TITULO_RECHAZAR,
            ],
        ];

        $this->sender->sendInteractiveButtons(
            $telefono,
            $this->construirCuerpo($solicitud),
            $botones,
            self::HEADER_TEXTO,
            "ID Solicitud: #{$solicitud->id}"
        );
    }

    /**
     * Busca la plantilla asignada al autorizador en wa_templates.
     * Devuelve null si no tiene plantilla configurada o no está aprobada (estatus=1).
     */
    private function obtenerPlantillaParaAutorizador(MicrosipAuthorizer $autorizador): ?WaTemplate
    {
        $nombre = $autorizador->plantilla_whatsapp;

        if (empty($nombre)) {
            return null;
        }

        return WaTemplate::where('name', $nombre)
            ->where('estatus', 1)
            ->first();
    }

    private function construirCuerpo(MicrosipAuthorizationRequest $solicitud): string
    {
        $lineas = [
            "Usuario: {$solicitud->usuario_windows}",
            "Equipo: {$solicitud->equipo}",
        ];

        if (!empty($solicitud->comentario)) {
            $lineas[] = "Comentario: {$solicitud->comentario}";
        }

        $lineas[] = "Hora: {$solicitud->fecha_solicitud->format('d/m/Y H:i')}";

        if ($solicitud->screenshot_path) {
            $lineas[] = '';
            $lineas[] = 'Revisa la imagen de evidencia.';
        }

        return implode("\n", $lineas);
    }
}

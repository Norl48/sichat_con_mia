<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Models\Microsip\MicrosipAuthorizationRequest;
use App\Services\Microsip\MicrosipAuthorizationWhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Envía la notificación WhatsApp de una solicitud de autorización Microsip
 * a todos los autorizadores activos.
 *
 * Se despacha con ->afterResponse() desde MicrosipAuthorizationApiController::store()
 * para que el POST responda 201 de inmediato sin esperar los envíos a Meta API.
 *
 * Con QUEUE_CONNECTION=sync (configuración actual) el Job se ejecuta en el mismo
 * proceso PHP pero DESPUÉS de enviar la respuesta HTTP, gracias a ->afterResponse().
 * Cuando la infraestructura migre a database/redis, el Job se ejecutará en un
 * worker independiente con soporte completo de reintentos.
 *
 * Recibe el ID de la solicitud en lugar del modelo completo para evitar
 * serialización de datos grandes y para leer el estado más reciente de la BD
 * en el momento de ejecución del Job.
 */
class NotificarAutorizadoresMicrosipJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Reintentos automáticos cuando el driver soporte colas reales
    public int $tries = 3;

    // Backoff en segundos entre reintentos: 30s, 60s, 120s
    public array $backoff = [30, 60, 120];

    public function __construct(private readonly int $solicitudId) {}

    public function handle(MicrosipAuthorizationWhatsAppService $whatsappService): void
    {
        $solicitud = MicrosipAuthorizationRequest::find($this->solicitudId);

        if (!$solicitud) {
            Log::warning('NotificarAutorizadoresMicrosipJob: solicitud no encontrada', [
                'solicitud_id' => $this->solicitudId,
            ]);
            return;
        }

        // Solo notificar si sigue pendiente. Si expiró antes de que el Job
        // se ejecutara, no tiene sentido enviar el mensaje de autorización.
        if (!$solicitud->esPendiente()) {
            Log::info('NotificarAutorizadoresMicrosipJob: solicitud ya no pendiente, se omite', [
                'solicitud_id' => $this->solicitudId,
                'estatus'      => $solicitud->estatus,
            ]);
            return;
        }

        Log::info('NotificarAutorizadoresMicrosipJob: iniciando envio WA', [
            'solicitud_id' => $this->solicitudId,
        ]);

        $whatsappService->notificarAutorizadores($solicitud);

        Log::info('NotificarAutorizadoresMicrosipJob: envio WA completado', [
            'solicitud_id' => $this->solicitudId,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('NotificarAutorizadoresMicrosipJob: fallo definitivo tras reintentos', [
            'solicitud_id' => $this->solicitudId,
            'error'        => $exception->getMessage(),
        ]);
    }
}

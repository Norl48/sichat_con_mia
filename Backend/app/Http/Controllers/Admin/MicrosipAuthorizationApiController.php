<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMicrosipAuthorizationRequest;
use App\Jobs\NotificarAutorizadoresMicrosipJob;
use App\Models\Microsip\MicrosipAuthorizationRequest;
use App\Models\Microsip\MicrosipEquipment;
use App\Services\Microsip\MicrosipAuthorizationResponderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MicrosipAuthorizationApiController extends Controller
{
    public function __construct(
        private MicrosipAuthorizationResponderService $responderService
    ) {}

    // -------------------------------------------------------------------------
    // POST /api/microsip/autorizaciones
    // -------------------------------------------------------------------------

    public function store(StoreMicrosipAuthorizationRequest $request): JsonResponse
    {
        // Resolver el equipo: por equipment_id (nuevo) o por hostname legacy.
        if ($request->filled('equipment_id')) {
            $equipo = MicrosipEquipment::find((int) $request->equipment_id);
            if (!$equipo || !$equipo->activo) {
                return response()->json([
                    'success' => false,
                    'mensaje' => 'El equipo seleccionado no está activo o no existe.',
                    'codigo'  => 'EQUIPO_NO_REGISTRADO',
                ], 422);
            }
        } else {
            $equipo = MicrosipEquipment::findByHostname((string) $request->equipo);
            if (!$equipo) {
                return response()->json([
                    'success' => false,
                    'mensaje' => "El equipo \"{$request->equipo}\" no está registrado en el sistema. Contacte al administrador.",
                    'codigo'  => 'EQUIPO_NO_REGISTRADO',
                ], 422);
            }
        }

        $screenshotPath = null;

        if (!empty($request->screenshot_base64)) {
            $screenshotPath = $this->guardarScreenshot($request->screenshot_base64);
        }

        $solicitud = MicrosipAuthorizationRequest::create([
            'solicitud_uuid'  => (string) Str::uuid(),
            'usuario_windows' => $request->usuario_windows,
            'equipo'          => $equipo->hostname,
            'comentario'      => $request->comentario,
            'screenshot_path' => $screenshotPath,
            'estatus'         => MicrosipAuthorizationRequest::ESTATUS_PENDIENTE,
            'fecha_solicitud' => $request->fecha_local ?? now(),
            'ip_origen'       => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);

        // Despachar Job asíncrono para notificar a los autorizadores vía WhatsApp.
        // Con ->afterResponse() el 201 se envía al cliente ANTES de que el Job
        // ejecute los envíos a Meta API, eliminando la espera síncrona.
        // Si QUEUE_CONNECTION cambia a database/redis, el Job pasa a un worker
        // independiente con reintentos automáticos sin cambiar este código.
        dispatch(new NotificarAutorizadoresMicrosipJob($solicitud->id))->afterResponse();

        return response()->json([
            'success'        => true,
            'solicitud_id'   => $solicitud->id,
            'solicitud_uuid' => $solicitud->solicitud_uuid,
            'estatus'        => $solicitud->estatus,
            'mensaje'        => 'Solicitud recibida. En espera de autorización.',
        ], 201);
    }

    // -------------------------------------------------------------------------
    // GET /api/microsip/autorizaciones/{id}
    // -------------------------------------------------------------------------

    public function show(int $id): JsonResponse
    {
        $solicitud = MicrosipAuthorizationRequest::find($id);

        if (!$solicitud) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Solicitud no encontrada.',
            ], 404);
        }

        if ($solicitud->esPendiente()) {
            return response()->json([
                'solicitud_id' => $solicitud->id,
                'estatus'      => $solicitud->estatus,
            ]);
        }

        if ($solicitud->esAutorizado()) {
            $solicitud->load('authorizer');
            $passwordDescifrado = null;

            if ($solicitud->authorizer) {
                try {
                    $passwordDescifrado = Crypt::decryptString(
                        $solicitud->authorizer->password_microsip_encrypted
                    );
                } catch (\Exception $e) {
                    Log::error('microsip_auth: error al descifrar password', [
                        'solicitud_id'  => $solicitud->id,
                        'authorizer_id' => $solicitud->authorizer_id,
                        'error'         => $e->getMessage(),
                    ]);

                    return response()->json([
                        'solicitud_id' => $solicitud->id,
                        'estatus'      => MicrosipAuthorizationRequest::ESTATUS_ERROR,
                        'mensaje'      => 'Error al recuperar las credenciales. Contacte al administrador.',
                    ], 500);
                }
            }

            return response()->json([
                'solicitud_id'      => $solicitud->id,
                'estatus'           => $solicitud->estatus,
                'usuario_microsip'  => $solicitud->authorizer?->usuario_microsip,
                'password_microsip' => $passwordDescifrado,
                'autorizado_por'    => $solicitud->autorizado_por,
                'fecha_respuesta'   => $solicitud->fecha_respuesta?->toIso8601String(),
                'mensaje'           => $solicitud->mensaje_respuesta ?? 'Autorización aprobada.',
            ]);
        }

        // RECHAZADO, EXPIRADO, ERROR — nunca devolver credenciales
        return response()->json([
            'solicitud_id'   => $solicitud->id,
            'estatus'        => $solicitud->estatus,
            'autorizado_por' => $solicitud->autorizado_por,
            'fecha_respuesta' => $solicitud->fecha_respuesta?->toIso8601String(),
            'mensaje'        => $solicitud->mensaje_respuesta ?? 'Solicitud no autorizada.',
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /api/microsip/autorizaciones/{uuid}/responder
    // (Llamado por el flujo WhatsApp u otro mecanismo interno)
    // -------------------------------------------------------------------------

    public function responder(Request $request, string $uuid): JsonResponse
    {
        $request->validate([
            'accion'        => ['required', 'in:AUTORIZADO,RECHAZADO'],
            'authorizer_id' => [
                'required_if:accion,AUTORIZADO',
                'integer',
                Rule::exists('microsip_authorizers', 'id')->where('activo', true),
            ],
            'mensaje' => ['nullable', 'string', 'max:500'],
        ], [
            'authorizer_id.exists' => 'El autorizador no existe o está inactivo.',
        ]);

        $result = $this->responderService->responder(
            uuid:          $uuid,
            accion:        $request->accion,
            authorizerId:  $request->filled('authorizer_id') ? (int) $request->authorizer_id : null,
            mensaje:       $request->mensaje,
            ip:            $request->ip(),
            userAgent:     $request->userAgent()
        );

        return response()->json([
            'success' => $result['success'],
            'mensaje' => $result['mensaje'],
        ], $result['http_code']);
    }

    // -------------------------------------------------------------------------
    // GET /api/microsip/equipos/catalogo
    // Solo devuelve equipos activos y NO asignados (disponibles para seleccionar).
    // -------------------------------------------------------------------------

    public function catalogo(): JsonResponse
    {
        $equipos = MicrosipEquipment::activos()
            ->where('assigned', false)
            ->with('group:id,nombre')
            ->select('id', 'nombre', 'hostname', 'group_id')
            ->orderBy('nombre')
            ->get()
            ->map(fn($e) => [
                'id'     => $e->id,
                'nombre' => $e->nombre,
                'grupo'  => $e->group?->nombre ?? '—',
            ]);

        return response()->json(['equipos' => $equipos]);
    }

    // -------------------------------------------------------------------------
    // POST /api/microsip/equipos/{id}/asignar
    // La app C# llama esto al seleccionar su equipo del catálogo.
    // -------------------------------------------------------------------------

    public function asignar(int $id): JsonResponse
    {
        $equipo = MicrosipEquipment::where('id', $id)->where('activo', true)->first();

        if (!$equipo) {
            return response()->json(['success' => false, 'mensaje' => 'Equipo no encontrado.'], 404);
        }

        if ($equipo->assigned) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Este equipo ya está asignado a otra máquina.',
                'codigo'  => 'YA_ASIGNADO',
            ], 409);
        }

        $equipo->update(['assigned' => true]);

        return response()->json([
            'success'   => true,
            'equipment' => ['id' => $equipo->id, 'nombre' => $equipo->nombre, 'grupo' => $equipo->group?->nombre],
            'mensaje'   => "Equipo \"{$equipo->nombre}\" asignado correctamente.",
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /api/microsip/equipos/{id}/desasignar
    // La app C# llama esto al hacer clic en "Desasignar" o al cerrar sesión.
    // -------------------------------------------------------------------------

    public function desasignar(int $id): JsonResponse
    {
        $equipo = MicrosipEquipment::find($id);

        if (!$equipo) {
            return response()->json(['success' => false, 'mensaje' => 'Equipo no encontrado.'], 404);
        }

        $equipo->update(['assigned' => false]);

        return response()->json([
            'success' => true,
            'mensaje' => "Equipo \"{$equipo->nombre}\" desasignado.",
        ]);
    }

    // -------------------------------------------------------------------------
    // Privados
    // -------------------------------------------------------------------------

    private function guardarScreenshot(string $base64): ?string
    {
        try {
            // Quitar encabezado data:image/...;base64, si viene incluido
            if (str_contains($base64, ',')) {
                $base64 = explode(',', $base64, 2)[1];
            }

            $binary = base64_decode($base64, strict: true);

            if ($binary === false) {
                Log::warning('microsip_auth: screenshot base64 invalido');
                return null;
            }

            $filename = 'microsip_authorizations/'
                . now()->format('Ymd_His') . '_' . Str::random(8) . '.png';

            Storage::disk('public')->put($filename, $binary);

            return $filename;
        } catch (\Exception $e) {
            Log::error('microsip_auth: error al guardar screenshot', ['error' => $e->getMessage()]);
            return null;
        }
    }
}

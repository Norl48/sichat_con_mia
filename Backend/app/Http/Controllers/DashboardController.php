<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Campaign;
use DB;
use Exception;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Log;
use App\Models\RegistroConversacion;
use App\Services\Chat\AsignacionConsultorService;
use Psy\CodeCleaner\FunctionContextPass;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\HelpersChatController;

class DashboardController extends Controller
{
    public function getConsultoresActivos() {
        try {
            $now = now();
            $onlineSecs = 30;
            $activeSecs = AsignacionConsultorService::DEFAULT_ONLINE_SECONDS; // 300 (5 min)

            // Conteo de conversaciones abiertas por consultor (1 query).
            $activasPorUser = RegistroConversacion::whereNull('finish_at')
                ->select('id_user', DB::raw('COUNT(*) as c'))
                ->groupBy('id_user')
                ->pluck('c', 'id_user');

            $items = User::where('rol', 'CONSULTOR')->get()
                ->map(function ($user) use ($now, $onlineSecs, $activeSecs, $activasPorUser) {
                    $secs = $user->ultima_conexion
                        ? Carbon::parse($user->ultima_conexion)->diffInSeconds($now)
                        : null;
                    $estado = 'inactivo';
                    if ($secs !== null) {
                        if ($secs <= $onlineSecs) {
                            $estado = 'online';
                        } elseif ($secs <= $activeSecs) {
                            $estado = 'activo';
                        }
                    }

                    return [
                        'id' => $user->id,
                        'nombre' => $user->name,
                        'ultima_conexion' => $user->ultima_conexion,
                        'segundos_desde_conexion' => $secs,
                        'ultimo_mensaje' => $user->ultimo_mensaje,
                        'ultimo_mensaje_contact_id' => $user->ultimo_mensaje_contact_id,
                        'ultimo_mensaje_id' => $user->ultimo_mensaje_id,
                        'estado' => $estado,
                        'activo' => $estado === 'online', // backward compat
                        'conversaciones_activas' => (int) ($activasPorUser[$user->id] ?? 0),
                        'proximo_handoff' => false,
                    ];
                })
                ->all();

            // Marcar como "proximo_handoff" a los que pickLeastBusy podria
            // elegir AHORA: estado != inactivo + minima carga. Pueden ser
            // varios (empate); refleja honestamente que el desempate es RAND.
            $elegibles = array_values(array_filter($items, fn ($u) => $u['estado'] !== 'inactivo'));
            if ($elegibles !== []) {
                $minCarga = min(array_column($elegibles, 'conversaciones_activas'));
                $items = array_map(function ($u) use ($minCarga) {
                    if ($u['estado'] !== 'inactivo' && $u['conversaciones_activas'] === $minCarga) {
                        $u['proximo_handoff'] = true;
                    }
                    return $u;
                }, $items);
            }

            return ApiResponse::response(data: $items, message: 'OK');
        } catch (Exception $e) {
            return ApiResponse::response('error', $e->getMessage(), [], 500);
        }
    }

    public function getConsultoresConexion() {
        try {
            $data = User::where('rol', 'CONSULTOR')->get()->map(function ($user) {
                $ultimoInicio = $user->ultimo_inicio;
                $conectado = false;

                if (isset($ultimoInicio) && isset($user->remember_token)) {
                    $conectado = Carbon::now()->lt(Carbon::parse($ultimoInicio)->addHours(12));
                }

                return [
                    'nombre' => $user->name,
                    'ultimo_inicio' => $ultimoInicio,
                    'conectado' => $conectado,
                ];
            });

            return ApiResponse::response(data: $data, message: 'OK');
        } catch(Exception $e) {
            return ApiResponse::response('error', $e->getMessage(), [], 500);
        }
    }

    public function getConsultorData($id)
    {
        try {
            $user = User::findOrFail($id);
            $conversaciones_mes = DB::select("SELECT
                    rc.id_user,
                    COUNT(rc.id_user) AS cantidad_conversaciones,
                    DATE_FORMAT(rc.created_at, '%Y-%m') AS mes
                FROM
                    registro_conversaciones rc
                WHERE
                    rc.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                and
                    rc.id_user = ?
                GROUP BY
                    rc.id_user, mes
                ORDER BY
                    rc.id_user, mes;
            ", [$id]);
            $duracion_promedio_conversaciones = DB::select("SELECT
                rc.id_user,
                rc.id_contacto,
                c.name,
                AVG(rc.tiempo_conversacion) AS duracion_promedio
            FROM
                registro_conversaciones rc
            JOIN
                contacts c ON c.id = rc.id_contacto
            where rc.id_user = ?
                GROUP BY
                rc.id_user, rc.id_contacto, c.name
            ORDER BY
                rc.id_user, rc.id_contacto;
            ", [$id]);
            $userdata = (object) [
                'conversaciones_mes' => $conversaciones_mes,
                'duracion_promedio_conversaciones' => $duracion_promedio_conversaciones,
            ];
            return ApiResponse::response(data: $userdata, message: 'OK');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {

            return ApiResponse::response('error', 'No se encontró la informacion del consultor', [], 404);

        } catch (\Exception $e) {
            \Log::debug(json_encode($e->getMessage()));
            return ApiResponse::response('error', $e->getMessage(), [], 500);
        }
    }
    public function campaignsData()
    {
        try {
            // Obtener todas las campañas
            $campaigns = Campaign::all();

            // Inicializar variables para las estadísticas globales
            $totalCampaigns = $campaigns->count();
            $viewedCampaigns = 0;
            $sumReadRates = 0;

            foreach ($campaigns as $campaign) {
                // Verificar si la campaña fue leída
                if ($campaign->read_by !== null) {
                    $viewedCampaigns++;
                }

                // Obtener los mensajes y calcular el porcentaje de leídos para la campaña actual
                $totalMessages = $campaign->messages()->count();
                $readMessages = $campaign->messages()->where('status', 4)->count();
                $readRate = $totalMessages > 0 ? ($readMessages / $totalMessages) * 100 : 0;

                // Sumar el porcentaje de leídos
                $sumReadRates += $readRate;
            }

            // Calcular el porcentaje de campañas vistas
            $percentageViewed = $totalCampaigns > 0 ? ($viewedCampaigns / $totalCampaigns) * 100 : 0;

            // Calcular la tasa promedio de lectura entre todas las campañas
            $averageReadRate = $totalCampaigns > 0 ? ($sumReadRates / $totalCampaigns) : 0;

            return ApiResponse::response('success', 'Datos de campañas obtenidos exitosamente', [
                'total_campaigns' => $totalCampaigns,
                'viewed_campaigns' => $viewedCampaigns,
                'percentage_viewed' => round($percentageViewed, 2), // Porcentaje de campañas vistas
                'average_read_rate' => round($averageReadRate, 2), // Promedio de porcentaje de mensajes leídos
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error al obtener los datos de campañas: ' . $e->getMessage());
            return ApiResponse::response('error', $e->getMessage(), [], 500);
        }
    }


    public function lastCampaignData()
    {
        try {
            // Obtener la última campaña creada
            $lastCampaign = Campaign::orderBy('created_at', 'desc')->first();

            if (!$lastCampaign) {
                return ApiResponse::response('error', 'No se encontró ninguna campaña', [], 200);
            }

            // Obtener la cantidad total de mensajes de la campaña
            $totalMessages = $lastCampaign->messages()->count();

            // Obtener la cantidad de mensajes que han sido leídos (status == 4 indica mensaje leído)
            $readMessages = $lastCampaign->messages()->where('status', 4)->count();

            // Calcular la tasa de lectura (porcentaje de mensajes leídos)
            $readRate = $totalMessages > 0 ? ($readMessages / $totalMessages) * 100 : 0;

            return ApiResponse::response('success', 'Datos de la última campaña obtenidos exitosamente', [
                'last_campaign' => $lastCampaign->name,
                'total_messages' => $totalMessages,
                'read_messages' => $readMessages,
                'read_rate' => round($readRate, 2), // Redondeamos a 2 decimales
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error al obtener los datos de la última campaña: ' . $e->getMessage());
            return ApiResponse::response('error', $e->getMessage(), [], 500);
        }
    }
    public function contactsData()
    {
        try {
            // Obtener la cantidad total de contactos
            $totalContacts = Contact::count();

            // Obtener el primer y último día del mes actual
            $startOfMonth = Carbon::now()->startOfMonth();
            $endOfMonth = Carbon::now()->endOfMonth();

            // Obtener la cantidad de nuevos contactos registrados en el mes actual
            $newContactsThisMonth = Contact::whereBetween('created_at', [$startOfMonth, $endOfMonth])->count();

            $totalConversacionResueltas = RegistroConversacion::whereNotNull('finish_at')->count();

            $chatAbiertos = Contact::whereHas('messages')->count();
            // Responder con los datos
            return response()->json([
                'status' => 'success',
                'total_contacts' => $totalContacts,
                'new_contacts_this_month' => $newContactsThisMonth,
                'total_conversaciones_resueltas' => $totalConversacionResueltas,
                'chat_abiertos' => $chatAbiertos
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function cantidadConversacionesPorConsultorMesActual()
    {
        try {
            // Obtener la cantidad de conversaciones agrupadas por consultor
            $conversacionesPorConsultor = RegistroConversacion::whereHas('user', function ($query) {
                $query->where('rol', 'CONSULTOR');
            })
                ->whereMonth('create_at', now()->month)
                ->whereYear('create_at', now()->year)
                ->with('user:id,name') // Traer solo el nombre del consultor
                ->select('id_user', DB::raw('count(*) as cantidad_conversaciones'))
                ->groupBy('id_user')
                ->get();

            // Formatear la respuesta
            $resultado = $conversacionesPorConsultor->map(function ($conversacion) {
                return [
                    'consultor' => $conversacion->user->name,
                    'cantidad_conversaciones' => $conversacion->cantidad_conversaciones,
                ];
            });

            return response()->json(['consultores' => $resultado], 200);
        } catch (\Exception $e) {
            Log::error('Error al obtener la cantidad de conversaciones: ' . $e->getMessage());
            return response()->json(['error' => 'Error al obtener la cantidad de conversaciones'], 500);
        }
    }



    public static function duracionPromedioConversacionesConsultores()
    {
        return RegistroConversacion::with('user:id,name') // Cargar solo el nombre del consultor
            ->select('id_user', \DB::raw('AVG(tiempo_conversacion) as duracion_promedio'))
            ->whereHas('user', function ($query) {
                $query->where('rol', 'CONSULTOR');
            })
            ->groupBy('id_user')
            ->get()
            ->map(function ($conversacion) {
                return [
                    'consultor' => $conversacion->user->name,
                    'duracion_promedio' => $conversacion->duracion_promedio
                ];
            });
    }







}


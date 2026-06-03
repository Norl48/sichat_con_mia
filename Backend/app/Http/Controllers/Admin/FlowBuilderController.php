<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FlowBuilder\StoreFlowRequest;
use App\Http\Requests\Admin\FlowBuilder\UpdateFlowRequest;
use App\Http\Resources\Admin\FlowBuilder\FlowListResource;
use App\Http\Resources\Admin\FlowBuilder\FlowResource;
use App\Http\Resources\Admin\FlowBuilder\FlowTriggerResource;
use App\Models\Flow\Flow;
use App\Models\Flow\FlowEdge;
use App\Models\Flow\FlowNode;
use App\Models\Flow\FlowTrigger;
use App\Services\Ai\AiFlowGeneratorService;
use App\Services\Ai\Exceptions\DeepSeekInvalidResponseException;
use App\Services\Ai\Exceptions\DeepSeekUnavailableException;
use App\Services\Flow\FlowSimulationService;
use App\Services\Flow\Validation\NodePayloadValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FlowBuilderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Flow::query()
            ->withCount(['nodes', 'edges', 'triggers'])
            ->orderByDesc('updated_at');

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('slug', 'like', "%{$term}%");
            });
        }

        if ($request->filled('purpose')) {
            $query->where('purpose', $request->input('purpose'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min((int) $request->input('per_page', 20), 100);

        return FlowListResource::collection($query->paginate($perPage))->response();
    }

    public function store(StoreFlowRequest $request): JsonResponse
    {
        $data = $request->validated();

        $flow = DB::transaction(function () use ($data, $request) {
            $flow = Flow::create([
                'name' => $data['name'],
                'slug' => $this->generateSlug($data['name']),
                'description' => $data['description'] ?? null,
                'is_active' => false,
                'purpose' => $data['purpose'] ?? Flow::PURPOSE_GENERAL,
                'settings' => $data['settings'] ?? null,
                'created_by' => optional($request->user())->id,
                'updated_by' => optional($request->user())->id,
            ]);

            FlowNode::create([
                'flow_id' => $flow->id,
                'type' => FlowNode::TYPE_START,
                'label' => 'Inicio',
                'payload' => null,
                'position_x' => 100,
                'position_y' => 200,
            ]);

            return $flow;
        });

        return (new FlowResource($flow->load(['nodes', 'edges', 'triggers'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Flow $flow): JsonResponse
    {
        return (new FlowResource($flow->load(['nodes', 'edges', 'triggers'])))->response();
    }

    public function update(UpdateFlowRequest $request, Flow $flow): JsonResponse
    {
        $data = $request->validated();

        if (array_key_exists('nodes', $data)) {
            $payloadErrors = NodePayloadValidator::validateNodes($data['nodes']);
            if ($payloadErrors !== []) {
                return response()->json([
                    'message' => 'Hay nodos con configuracion incompleta',
                    'errors' => $payloadErrors,
                ], 422);
            }
        }

        // Multi-numero (Prompt 10): un flujo no puede activarse sin un numero
        // de WhatsApp asignado (el motor no sabria con que credenciales enviar).
        $willActivate = $data['is_active'] ?? $flow->is_active;
        $hasBotPhone = !empty($data['bot_phone_id']) || !empty($flow->bot_phone_id);
        if ($willActivate && !$hasBotPhone) {
            return response()->json([
                'message' => 'No se puede activar un flujo sin asignarle un numero de WhatsApp',
                'errors' => ['bot_phone_id' => ['Selecciona el numero de WhatsApp para este flujo antes de activarlo.']],
            ], 422);
        }

        // Un numero solo puede estar en UN flujo ACTIVO a la vez. Asignarlo a
        // flujos apagados es libre; el candado es al activar.
        $effectiveBotPhoneId = $data['bot_phone_id'] ?? $flow->bot_phone_id;
        if ($willActivate && $effectiveBotPhoneId && $this->botPhoneBusyByOther($effectiveBotPhoneId, $flow->id)) {
            return response()->json([
                'message' => 'No se puede activar: ya hay un flujo activo usando ese numero de WhatsApp. Desactiva el otro flujo primero.',
                'errors' => ['bot_phone_id' => ['Ese numero ya esta en uso por otro flujo activo.']],
            ], 422);
        }

        DB::transaction(function () use ($flow, $data, $request) {
            $flow->update(array_filter([
                'name' => $data['name'] ?? $flow->name,
                'description' => array_key_exists('description', $data) ? $data['description'] : $flow->description,
                'is_active' => $data['is_active'] ?? $flow->is_active,
                'purpose' => $data['purpose'] ?? $flow->purpose,
                'bot_phone_id' => $data['bot_phone_id'] ?? $flow->bot_phone_id,
                'settings' => array_key_exists('settings', $data) ? $data['settings'] : $flow->settings,
                'updated_by' => optional($request->user())->id,
            ], fn ($value) => $value !== null));

            // El ruteo entrante usa FlowTrigger.bot_phone_id; se mantiene
            // atado al numero del flujo para que cada flujo dispare solo en
            // su numero (1 numero = 1 flujo independiente).
            $flow->triggers()->update(['bot_phone_id' => $flow->bot_phone_id]);

            $clientIdMap = [];

            if (array_key_exists('nodes', $data)) {
                $incomingNodes = $data['nodes'];
                $existingNodeIds = $flow->nodes()->pluck('id')->all();
                $keepIds = [];

                foreach ($incomingNodes as $nodeData) {
                    if (!empty($nodeData['id']) && in_array((int) $nodeData['id'], $existingNodeIds, true)) {
                        FlowNode::where('id', $nodeData['id'])->update([
                            'type' => $nodeData['type'],
                            'label' => $nodeData['label'] ?? null,
                            'payload' => $nodeData['payload'] ?? null,
                            'position_x' => (int) ($nodeData['position_x'] ?? 0),
                            'position_y' => (int) ($nodeData['position_y'] ?? 0),
                            'media_url' => $nodeData['media_url'] ?? null,
                        ]);
                        $keepIds[] = (int) $nodeData['id'];
                        continue;
                    }

                    $newNode = FlowNode::create([
                        'flow_id' => $flow->id,
                        'type' => $nodeData['type'],
                        'label' => $nodeData['label'] ?? null,
                        'payload' => $nodeData['payload'] ?? null,
                        'position_x' => (int) ($nodeData['position_x'] ?? 0),
                        'position_y' => (int) ($nodeData['position_y'] ?? 0),
                        'media_url' => $nodeData['media_url'] ?? null,
                    ]);

                    if (!empty($nodeData['client_id'])) {
                        $clientIdMap[$nodeData['client_id']] = $newNode->id;
                    }
                    $keepIds[] = $newNode->id;
                }

                $toDelete = array_diff($existingNodeIds, $keepIds);
                if (!empty($toDelete)) {
                    FlowNode::whereIn('id', $toDelete)->delete();
                }
            }

            if (array_key_exists('edges', $data)) {
                $flow->edges()->delete();

                foreach ($data['edges'] as $edgeData) {
                    $sourceId = $this->resolveNodeId($edgeData['source_node_id'] ?? null, $clientIdMap);
                    $targetId = $this->resolveNodeId($edgeData['target_node_id'] ?? null, $clientIdMap);
                    if (!$sourceId || !$targetId) {
                        continue;
                    }

                    FlowEdge::create([
                        'flow_id' => $flow->id,
                        'source_node_id' => $sourceId,
                        'target_node_id' => $targetId,
                        'source_handle' => $edgeData['source_handle'] ?? null,
                        'condition_label' => $edgeData['condition_label'] ?? null,
                        'order' => (int) ($edgeData['order'] ?? 0),
                    ]);
                }
            }
        });

        return (new FlowResource($flow->fresh()->load(['nodes', 'edges', 'triggers'])))->response();
    }

    public function destroy(Flow $flow): JsonResponse
    {
        $active = $flow->executions()
            ->whereIn('status', ['active', 'awaiting_input', 'paused'])
            ->exists();

        if ($active) {
            return response()->json([
                'message' => 'No se puede eliminar: el flujo tiene ejecuciones activas.',
            ], 409);
        }

        $flow->delete();

        return response()->json(['message' => 'Flujo eliminado'], 200);
    }

    public function toggleActive(Flow $flow): JsonResponse
    {
        if (!$flow->is_active && !$flow->nodes()->where('type', FlowNode::TYPE_START)->exists()) {
            return response()->json([
                'message' => 'No se puede activar: el flujo necesita un nodo de Inicio.',
            ], 422);
        }

        if (!$flow->is_active && empty($flow->bot_phone_id)) {
            return response()->json([
                'message' => 'No se puede activar un flujo sin asignarle un numero de WhatsApp',
                'errors' => ['bot_phone_id' => ['Selecciona el numero de WhatsApp para este flujo antes de activarlo.']],
            ], 422);
        }

        if (!$flow->is_active && $this->botPhoneBusyByOther($flow->bot_phone_id, $flow->id)) {
            return response()->json([
                'message' => 'No se puede activar: ya hay un flujo activo usando ese numero de WhatsApp. Desactiva el otro flujo primero.',
                'errors' => ['bot_phone_id' => ['Ese numero ya esta en uso por otro flujo activo.']],
            ], 422);
        }

        $flow->update(['is_active' => !$flow->is_active]);

        return response()->json([
            'is_active' => $flow->is_active,
            'message' => $flow->is_active ? 'Flujo activado' : 'Flujo desactivado',
        ]);
    }

    public function triggersIndex(Flow $flow): JsonResponse
    {
        return FlowTriggerResource::collection(
            $flow->triggers()->orderBy('priority')->get()
        )->response();
    }

    public function triggersStore(Request $request, Flow $flow): JsonResponse
    {
        $validated = $request->validate([
            'trigger_type' => 'required|in:keyword,first_contact,manual,after_flow,webhook',
            'trigger_data' => 'nullable|array',
            'priority' => 'nullable|integer|min:1|max:9999',
            'is_active' => 'nullable|boolean',
        ]);

        $trigger = $flow->triggers()->create([
            'trigger_type' => $validated['trigger_type'],
            'trigger_data' => $validated['trigger_data'] ?? null,
            'priority' => $validated['priority'] ?? 100,
            'is_active' => $validated['is_active'] ?? true,
            // Hereda el numero del flujo: el ruteo filtra por este campo.
            'bot_phone_id' => $flow->bot_phone_id,
        ]);

        return (new FlowTriggerResource($trigger))
            ->response()
            ->setStatusCode(201);
    }

    public function triggersUpdate(Request $request, FlowTrigger $trigger): JsonResponse
    {
        $validated = $request->validate([
            'trigger_type' => 'sometimes|in:keyword,first_contact,manual,after_flow,webhook',
            'trigger_data' => 'nullable|array',
            'priority' => 'nullable|integer|min:1|max:9999',
            'is_active' => 'nullable|boolean',
        ]);

        // Se reafirma el numero del flujo por si quedo desincronizado.
        $validated['bot_phone_id'] = $trigger->flow->bot_phone_id;
        $trigger->update($validated);

        return (new FlowTriggerResource($trigger->fresh()))->response();
    }

    public function triggersDestroy(FlowTrigger $trigger): JsonResponse
    {
        $trigger->delete();

        return response()->json(['message' => 'Trigger eliminado']);
    }

    public function nodeTypes(): JsonResponse
    {
        return response()->json(['data' => $this->buildNodeCatalog()]);
    }

    public function buildNodeCatalogPublic(): array
    {
        return $this->buildNodeCatalog();
    }

    public function purposes(): JsonResponse
    {
        return response()->json([
            'data' => [
                ['value' => Flow::PURPOSE_GENERAL, 'label' => 'General'],
                ['value' => Flow::PURPOSE_SALES, 'label' => 'Ventas'],
                ['value' => Flow::PURPOSE_SUPPORT, 'label' => 'Soporte'],
                ['value' => Flow::PURPOSE_SURVEY, 'label' => 'Encuesta'],
            ],
        ]);
    }

    public function aiGenerate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'description' => 'required|string|min:10|max:2000',
        ]);

        try {
            $result = app(AiFlowGeneratorService::class)
                ->generate($validated['description'], optional($request->user())->id);

            return (new FlowResource($result['flow']->load(['nodes', 'edges', 'triggers'])))
                ->response()
                ->setStatusCode(201);
        } catch (DeepSeekUnavailableException $exception) {
            return response()->json(['message' => 'Servicio IA no disponible: ' . $exception->getMessage()], 503);
        } catch (DeepSeekInvalidResponseException $exception) {
            return response()->json(['message' => 'La IA genero una respuesta invalida: ' . $exception->getMessage()], 422);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => 'Estructura invalida del flujo generado: ' . $exception->getMessage()], 422);
        } catch (\Throwable $exception) {
            Log::error('AI generate failed', ['error' => $exception->getMessage()]);
            return response()->json(['message' => 'Error inesperado generando flujo'], 500);
        }
    }

    public function aiIterate(Request $request, Flow $flow): JsonResponse
    {
        $validated = $request->validate([
            'instruction' => 'required|string|min:5|max:2000',
        ]);

        try {
            $result = app(AiFlowGeneratorService::class)
                ->iterate($flow, $validated['instruction'], optional($request->user())->id);

            return (new FlowResource($result['flow']->load(['nodes', 'edges', 'triggers'])))->response();
        } catch (DeepSeekUnavailableException $exception) {
            return response()->json(['message' => 'Servicio IA no disponible: ' . $exception->getMessage()], 503);
        } catch (DeepSeekInvalidResponseException $exception) {
            return response()->json(['message' => 'La IA genero una respuesta invalida: ' . $exception->getMessage()], 422);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => 'Estructura invalida: ' . $exception->getMessage()], 422);
        } catch (\Throwable $exception) {
            Log::error('AI iterate failed', ['flow_id' => $flow->id, 'error' => $exception->getMessage()]);
            return response()->json(['message' => 'Error inesperado'], 500);
        }
    }

    public function simulationStart(Request $request, Flow $flow): JsonResponse
    {
        $options = $request->validate([
            'microsip_mode' => 'nullable|in:mock,real',
        ]);

        $snapshot = app(FlowSimulationService::class)->start($flow, $options);

        return response()->json(['data' => $snapshot]);
    }

    public function simulationStep(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'execution_id' => 'required|integer',
            'input' => 'required|array',
        ]);

        $snapshot = app(FlowSimulationService::class)
            ->continueWith((int) $validated['execution_id'], $validated['input']);

        return response()->json(['data' => $snapshot]);
    }

    public function simulationReset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'execution_id' => 'required|integer',
        ]);

        app(FlowSimulationService::class)->reset((int) $validated['execution_id']);

        return response()->json(['message' => 'Simulacion reiniciada']);
    }

    private function generateSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base !== '' ? $base : 'flujo';
        $counter = 1;

        while (Flow::where('slug', $slug)->exists()) {
            $slug = $base . '-' . ++$counter;
        }

        return $slug;
    }

    /**
     * True si OTRO flujo (distinto de $excludeFlowId) ya esta activo usando
     * ese numero. Flow usa SoftDeletes: los borrados no cuentan.
     */
    private function botPhoneBusyByOther(?int $botPhoneId, int $excludeFlowId): bool
    {
        if ($botPhoneId === null) {
            return false;
        }

        return Flow::where('is_active', true)
            ->where('bot_phone_id', $botPhoneId)
            ->where('id', '!=', $excludeFlowId)
            ->exists();
    }

    private function resolveNodeId(mixed $idOrClientId, array $clientIdMap): ?int
    {
        if (is_int($idOrClientId) || ctype_digit((string) $idOrClientId)) {
            return (int) $idOrClientId;
        }

        return $clientIdMap[$idOrClientId] ?? null;
    }

    private function buildNodeCatalog(): array
    {
        return [
            [
                'category' => 'Inicio/Fin',
                'color' => '#128b7e',
                'nodes' => [
                    ['type' => FlowNode::TYPE_START, 'label' => 'Inicio', 'icon' => 'mdi-play-circle', 'defaultPayload' => null],
                    ['type' => FlowNode::TYPE_END, 'label' => 'Fin', 'icon' => 'mdi-stop-circle', 'defaultPayload' => null],
                ],
            ],
            [
                'category' => 'Mensajes',
                'color' => '#2563eb',
                'nodes' => [
                    ['type' => FlowNode::TYPE_MESSAGE, 'label' => 'Texto', 'icon' => 'mdi-message-text', 'defaultPayload' => ['text' => '']],
                    ['type' => FlowNode::TYPE_IMAGE, 'label' => 'Imagen', 'icon' => 'mdi-image', 'defaultPayload' => ['media_url' => '', 'caption' => '']],
                    ['type' => FlowNode::TYPE_VIDEO, 'label' => 'Video', 'icon' => 'mdi-video', 'defaultPayload' => ['media_url' => '', 'caption' => '']],
                    ['type' => FlowNode::TYPE_AUDIO, 'label' => 'Audio', 'icon' => 'mdi-volume-high', 'defaultPayload' => ['media_url' => '']],
                    ['type' => FlowNode::TYPE_DOCUMENT, 'label' => 'Documento', 'icon' => 'mdi-file-document', 'defaultPayload' => ['media_url' => '', 'caption' => '', 'filename' => '']],
                    ['type' => FlowNode::TYPE_LOCATION_REQUEST, 'label' => 'Pedir ubicacion', 'icon' => 'mdi-map-marker', 'defaultPayload' => ['text' => 'Comparte tu ubicacion']],
                ],
            ],
            [
                'category' => 'Interactivos',
                'color' => '#7c3aed',
                'nodes' => [
                    ['type' => FlowNode::TYPE_INTERACTIVE_BUTTONS, 'label' => 'Botones', 'icon' => 'mdi-gesture-tap-button', 'defaultPayload' => ['text' => '', 'buttons' => [['id' => 'btn_1', 'title' => 'Opcion 1']]]],
                    ['type' => FlowNode::TYPE_INTERACTIVE_LIST, 'label' => 'Lista', 'icon' => 'mdi-format-list-bulleted', 'defaultPayload' => ['text' => '', 'button' => 'Ver opciones', 'sections' => [['title' => 'Seccion', 'rows' => [['id' => 'row_1', 'title' => 'Opcion 1', 'description' => '']]]]]],
                ],
            ],
            [
                'category' => 'Logica',
                'color' => '#d97706',
                'nodes' => [
                    ['type' => FlowNode::TYPE_CONDITION, 'label' => 'Condicion', 'icon' => 'mdi-source-branch', 'defaultPayload' => ['operator' => 'equals', 'left' => '{{context.last_input}}', 'right' => '']],
                    ['type' => FlowNode::TYPE_WAIT_INPUT, 'label' => 'Esperar respuesta', 'icon' => 'mdi-keyboard', 'defaultPayload' => ['text' => '', 'variable_name' => 'respuesta']],
                    ['type' => FlowNode::TYPE_DELAY, 'label' => 'Esperar tiempo', 'icon' => 'mdi-timer-sand', 'defaultPayload' => ['seconds' => 60]],
                    ['type' => FlowNode::TYPE_CANCEL_PROCESS, 'label' => 'Cancelar', 'icon' => 'mdi-cancel', 'defaultPayload' => ['text' => '']],
                ],
            ],
            [
                'category' => 'IA',
                'color' => '#db2777',
                'nodes' => [
                    ['type' => FlowNode::TYPE_AI_MESSAGE, 'label' => 'Mensaje con IA', 'icon' => 'mdi-robot', 'defaultPayload' => ['prompt' => '']],
                    ['type' => FlowNode::TYPE_AI_COLLECT, 'label' => 'Recolectar con IA', 'icon' => 'mdi-robot-outline', 'defaultPayload' => ['prompt' => '', 'variable_name' => '']],
                    ['type' => FlowNode::TYPE_AI_CLASSIFY, 'label' => 'Clasificar con IA', 'icon' => 'mdi-robot-confused', 'defaultPayload' => ['prompt' => '', 'categories' => []]],
                    ['type' => FlowNode::TYPE_AI_AGENT, 'label' => 'Agente IA', 'icon' => 'mdi-robot-happy', 'defaultPayload' => ['prompt' => '', 'tools' => ['identificar_cliente', 'buscar_articulo', 'consultar_precio', 'consultar_stock', 'agregar_carrito', 'ver_carrito', 'quitar_carrito', 'crear_pedido', 'crear_pago', 'mostrar_imagen_articulo']]],
                    ['type' => FlowNode::TYPE_MIA_AGENT, 'label' => 'MIA Microsip IA', 'icon' => 'mdi-robot-love', 'defaultPayload' => ['prompt' => '', 'tone' => 'neutral', 'temperature' => 0.3]],
                ],
            ],
            [
                'category' => 'Equipo',
                'color' => '#475569',
                'nodes' => [
                    ['type' => FlowNode::TYPE_HANDOFF_HUMAN, 'label' => 'Pasar a humano', 'icon' => 'mdi-account-arrow-right', 'defaultPayload' => ['text' => 'Te conecto con un asesor.']],
                    ['type' => FlowNode::TYPE_SURVEY, 'label' => 'Encuesta', 'icon' => 'mdi-poll', 'defaultPayload' => ['survey_template_id' => null]],
                ],
            ],
            [
                'category' => 'Pagos',
                'color' => '#16a34a',
                'nodes' => [
                    [
                        'type' => FlowNode::TYPE_SEND_PAYMENT_LINK,
                        'label' => 'Mercado Pago',
                        'icon' => 'mdi-credit-card-outline',
                        'defaultPayload' => [
                            'description' => 'Pedido Sichat',
                            'approved_label' => 'approved',
                            'rejected_label' => 'rejected',
                            'pause_minutes' => 30,
                        ],
                    ],
                ],
            ],
            [
                'category' => 'Microsip',
                'color' => '#0891b2',
                'nodes' => [
                    ['type' => FlowNode::TYPE_MICROSIP_ARTICULO_PICKER, 'label' => 'Selector de articulo', 'icon' => 'mdi-package-variant', 'defaultPayload' => ['mostrar_precios' => true]],
                    ['type' => FlowNode::TYPE_MICROSIP_BUSCAR_ARTICULO, 'label' => 'Buscar articulo', 'icon' => 'mdi-magnify', 'defaultPayload' => ['placeholder' => 'Escribe el nombre o codigo']],
                    ['type' => FlowNode::TYPE_MICROSIP_MOSTRAR_ARTICULO, 'label' => 'Mostrar articulo', 'icon' => 'mdi-eye', 'defaultPayload' => ['articulo_id_from' => 'context.articulo_id']],
                    ['type' => FlowNode::TYPE_MICROSIP_AGREGAR_CARRITO, 'label' => 'Agregar al carrito', 'icon' => 'mdi-cart-plus', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_SHOW_CART, 'label' => 'Ver carrito', 'icon' => 'mdi-cart', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_QUITAR_CARRITO, 'label' => 'Quitar del carrito', 'icon' => 'mdi-cart-minus', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_VACIAR_CARRITO, 'label' => 'Vaciar carrito', 'icon' => 'mdi-cart-remove', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_IDENTIFICAR_CLIENTE, 'label' => 'Identificar cliente', 'icon' => 'mdi-account-search', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_CONSULTA_SALDO, 'label' => 'Consultar saldo', 'icon' => 'mdi-cash-multiple', 'defaultPayload' => [], 'comingSoon' => true],
                    ['type' => FlowNode::TYPE_MICROSIP_CHECK_STOCK, 'label' => 'Verificar stock', 'icon' => 'mdi-warehouse', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_CREAR_PEDIDO, 'label' => 'Crear pedido', 'icon' => 'mdi-clipboard-text', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_CREAR_REMISION, 'label' => 'Crear remision', 'icon' => 'mdi-truck', 'defaultPayload' => [], 'comingSoon' => true],
                    ['type' => FlowNode::TYPE_MICROSIP_CREAR_FACTURA, 'label' => 'Crear factura', 'icon' => 'mdi-receipt-text', 'defaultPayload' => [], 'comingSoon' => true],
                    ['type' => FlowNode::TYPE_MICROSIP_VENTA_MOSTRADOR, 'label' => 'Venta mostrador', 'icon' => 'mdi-store', 'defaultPayload' => [], 'comingSoon' => true],
                ],
            ],
        ];
    }
}

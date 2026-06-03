# PROMPT 6 — Editor visual del FlowMaker (canvas + backend API + persistencia)

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. Pega este archivo completo.

---

## Pre-requisitos

- ✅ Prompts 1, 2, 3, 4.5 ejecutados y validados
- ✅ Las tablas `flows`, `flow_nodes`, `flow_edges`, `flow_triggers` existen
- ✅ Los modelos Eloquent del Prompt 1 funcionan
- ✅ El motor (`FlowExecutor`, `FlowResolver`, `FlowIntegrationService`) compila

> Prompt 4a/4b (Microsip) NO es pre-requisito de P6 — el editor visual es independiente del puente. Si los handlers Microsip aún no existen (Prompt 5 pendiente), el editor igual deja crear nodos de tipo Microsip, solo que ejecutarlos lanzará excepción cuando llegue ese nodo.

---

## Contexto

Vamos a construir la cara visual del FlowMaker: la pantalla donde el administrador de Sichat dibuja sus flujos arrastrando nodos. El alcance de este prompt es:

1. **Backend** — endpoints REST para CRUD de flujos (Sichat hoy no los tiene)
2. **Frontend** — pantalla de lista + editor visual con canvas Vue Flow
3. **Persistencia** — guardar/cargar flow completo (flow + nodes + edges + triggers)
4. **Drag-and-drop** — paleta lateral con tipos de nodo arrastrables al canvas
5. **Edges** — conectar nodos visualmente
6. **Panel de propiedades** — editar el `payload` JSON del nodo seleccionado (JSON crudo por ahora; formularios schema-driven vienen en P7)

**Lo que NO entrega este prompt** (se hace en P7-P8):
- Formularios bonitos por tipo de nodo (textarea para `message`, repeater para `interactive_buttons`, etc.)
- Simulador "Probar flow"
- Generador IA con DeepSeek
- Triggers UI (la API queda lista; la UI de "configurar triggers" viene en P7)
- Clonar / templates

---

## REGLAS CRÍTICAS

### Lo que SÍ haces

✅ Lees `docs/flow-maker/00-analisis.md` antes de tocar nada — confirma patrones de routing admin (`/admin/...`), guard, layout, Pinia setup-style.
✅ Sigues el patrón existente de Vue para rutas admin (mira `Administradores.vue`, `Configuracion.vue` como referencia).
✅ Reusas el `DashboardLayoutAdmin.vue` como layout padre.
✅ Para el Backend, sigues el patrón de los controllers admin existentes (probablemente con middleware `auth:jwt` o como esté).
✅ Usas Vuetify 3 components (`v-app-bar`, `v-navigation-drawer`, `v-btn`, etc.) — nada de Bootstrap, nada de HTML crudo cuando hay un equivalente Vuetify.
✅ Pinia setup-style con `defineStore('FlowBuilderStore', () => { ... })`.
✅ Axios con la instancia y baseURL que el proyecto ya tiene configurada.

### Lo que NO haces

❌ **No instales más paquetes que los estrictamente necesarios** (solo `@vue-flow/core` y submódulos opcionales). Nada de drawflow, nada de jsplumb, nada de v-network-graph.
❌ **No reescribas el layout admin** ni el sistema de autenticación.
❌ **No agregues internacionalización (i18n) nueva** si el proyecto no la usa hoy; deja strings en español hardcoded (es consistente con el resto del proyecto).
❌ **No implementes formularios schema-driven por tipo de nodo** — eso es P7.
❌ **No implementes simulador ni AI generator** — eso es P8.
❌ **No corras `npm run build`** automáticamente. Solo `npm install` para añadir Vue Flow.
❌ **No actives el endpoint del editor sin auth** — todas las rutas requieren admin.
❌ **No metas TypeScript** si el proyecto es JavaScript puro. Mantén consistencia.

---

## Fase 0 — Pre-flight

1. Releer `00-analisis.md` §2, §8 (patrones frontend).
2. Confirmar archivos de referencia:
   - `Frontend/src/router/index.js` (o donde se definen rutas) — ver cómo se declaran rutas admin
   - `Frontend/src/views/Admin/DashboardLayoutAdmin.vue` — entender el layout
   - `Frontend/src/views/Admin/Administradores.vue` — patrón de pantalla admin típica
   - `Frontend/src/stores/UserStore.js` — patrón Pinia + persistencia del token
   - `Frontend/src/services/` — patrón de services axios
3. Confirmar archivos backend:
   - `Backend/routes/Admin/` — listar archivos existentes
   - Un controller admin existente como `Backend/app/Http/Controllers/Admin/` o equivalente — ver namespace
   - Middleware que protege admin routes
4. Confirmar versiones:
   ```bash
   cd Frontend && cat package.json | grep -E "vue|vuetify|pinia"
   ```
   Si Vue es 3.x y Vuetify 3.x, todo bien para `@vue-flow/core@1.x`. Si Vue es 2, **detente** — Vue Flow no soporta Vue 2.

Si algo de lo anterior falla o no se entiende, reporta y para.

---

## Fase 1 — Backend: API REST para CRUD de flujos

### 1.1 — Controller principal

Crea `Backend/app/Http/Controllers/Admin/FlowBuilderController.php`:

```php
<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FlowBuilder\StoreFlowRequest;
use App\Http\Requests\Admin\FlowBuilder\UpdateFlowRequest;
use App\Http\Resources\Admin\FlowBuilder\FlowResource;
use App\Http\Resources\Admin\FlowBuilder\FlowListResource;
use App\Models\Flow\Flow;
use App\Models\Flow\FlowEdge;
use App\Models\Flow\FlowNode;
use App\Models\Flow\FlowTrigger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FlowBuilderController extends Controller
{
    /**
     * GET /admin/flow-builder/flows
     * Lista paginada de flujos. No incluye nodes/edges.
     */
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
        $flows = $query->paginate($perPage);

        return FlowListResource::collection($flows)->response();
    }

    /**
     * POST /admin/flow-builder/flows
     * Crea un flow vacío con un nodo start centrado.
     */
    public function store(StoreFlowRequest $request): JsonResponse
    {
        $data = $request->validated();

        $flow = DB::transaction(function () use ($data, $request) {
            $flow = Flow::create([
                'name' => $data['name'],
                'slug' => $this->generateSlug($data['name']),
                'description' => $data['description'] ?? null,
                'is_active' => false, // default inactivo, el admin lo activa después
                'purpose' => $data['purpose'] ?? Flow::PURPOSE_GENERAL,
                'settings' => $data['settings'] ?? null,
                'created_by' => optional($request->user())->id,
                'updated_by' => optional($request->user())->id,
            ]);

            // Nodo start automático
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

    /**
     * GET /admin/flow-builder/flows/{flow}
     * Detalle completo: flow + nodes + edges + triggers.
     */
    public function show(Flow $flow): JsonResponse
    {
        $flow->load(['nodes', 'edges', 'triggers']);
        return (new FlowResource($flow))->response();
    }

    /**
     * PUT /admin/flow-builder/flows/{flow}
     * Guarda el flow completo: actualiza metadata + sincroniza nodes y edges atomic.
     *
     * El frontend manda IDs reales para nodes/edges existentes, y client_id (UUID string)
     * para nodes nuevos. El backend devuelve mapping de client_id → id real.
     */
    public function update(UpdateFlowRequest $request, Flow $flow): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($flow, $data, $request) {
            // 1. Update metadata del flow
            $flow->update(array_filter([
                'name' => $data['name'] ?? $flow->name,
                'description' => $data['description'] ?? $flow->description,
                'is_active' => $data['is_active'] ?? $flow->is_active,
                'purpose' => $data['purpose'] ?? $flow->purpose,
                'settings' => $data['settings'] ?? $flow->settings,
                'updated_by' => optional($request->user())->id,
            ], fn($v) => $v !== null));

            // 2. Sincronizar nodes
            $incomingNodes = $data['nodes'] ?? [];
            $existingNodeIds = $flow->nodes()->pluck('id')->all();
            $keepIds = [];
            $clientIdMap = []; // client_id → real_id

            foreach ($incomingNodes as $nodeData) {
                if (!empty($nodeData['id']) && in_array($nodeData['id'], $existingNodeIds, true)) {
                    // Update existente
                    FlowNode::where('id', $nodeData['id'])->update([
                        'type' => $nodeData['type'],
                        'label' => $nodeData['label'] ?? null,
                        'payload' => $nodeData['payload'] ?? null,
                        'position_x' => (int) ($nodeData['position_x'] ?? 0),
                        'position_y' => (int) ($nodeData['position_y'] ?? 0),
                        'media_url' => $nodeData['media_url'] ?? null,
                    ]);
                    $keepIds[] = $nodeData['id'];
                } else {
                    // Crear nuevo
                    $new = FlowNode::create([
                        'flow_id' => $flow->id,
                        'type' => $nodeData['type'],
                        'label' => $nodeData['label'] ?? null,
                        'payload' => $nodeData['payload'] ?? null,
                        'position_x' => (int) ($nodeData['position_x'] ?? 0),
                        'position_y' => (int) ($nodeData['position_y'] ?? 0),
                        'media_url' => $nodeData['media_url'] ?? null,
                    ]);
                    if (!empty($nodeData['client_id'])) {
                        $clientIdMap[$nodeData['client_id']] = $new->id;
                    }
                    $keepIds[] = $new->id;
                }
            }

            // 3. Borrar nodes que el frontend ya no manda (cascade borra edges relacionados)
            $toDelete = array_diff($existingNodeIds, $keepIds);
            if (!empty($toDelete)) {
                FlowNode::whereIn('id', $toDelete)->delete();
            }

            // 4. Sincronizar edges. Borramos todos y recreamos — es más simple
            // y los edges no tienen relaciones que dependan de su ID.
            $flow->edges()->delete();

            foreach ($data['edges'] ?? [] as $edgeData) {
                $sourceId = $this->resolveNodeId($edgeData['source_node_id'] ?? null, $clientIdMap);
                $targetId = $this->resolveNodeId($edgeData['target_node_id'] ?? null, $clientIdMap);
                if (!$sourceId || !$targetId) continue;

                FlowEdge::create([
                    'flow_id' => $flow->id,
                    'source_node_id' => $sourceId,
                    'target_node_id' => $targetId,
                    'source_handle' => $edgeData['source_handle'] ?? null,
                    'condition_label' => $edgeData['condition_label'] ?? null,
                    'order' => (int) ($edgeData['order'] ?? 0),
                ]);
            }
        });

        return (new FlowResource($flow->fresh()->load(['nodes', 'edges', 'triggers'])))
            ->response();
    }

    /**
     * DELETE /admin/flow-builder/flows/{flow}
     * Soft delete del flow. Cascade borra nodes/edges/triggers.
     */
    public function destroy(Flow $flow): JsonResponse
    {
        // Si hay ejecuciones activas, no permitir
        $active = $flow->executions()
            ->whereIn('status', ['active', 'awaiting_input', 'paused'])
            ->exists();

        if ($active) {
            return response()->json([
                'message' => 'No se puede eliminar: el flujo tiene ejecuciones activas. Desactívalo primero y espera a que terminen.',
            ], 409);
        }

        $flow->delete(); // soft delete
        return response()->json(['message' => 'Flujo eliminado'], 200);
    }

    /**
     * PATCH /admin/flow-builder/flows/{flow}/toggle-active
     * Activa o desactiva el flow. Si activa, valida que tenga al menos un nodo start.
     */
    public function toggleActive(Flow $flow): JsonResponse
    {
        if (!$flow->is_active) {
            $hasStart = $flow->nodes()->where('type', FlowNode::TYPE_START)->exists();
            if (!$hasStart) {
                return response()->json([
                    'message' => 'No se puede activar: el flujo necesita un nodo de Inicio.',
                ], 422);
            }
        }

        $flow->update(['is_active' => !$flow->is_active]);
        return response()->json([
            'is_active' => $flow->is_active,
            'message' => $flow->is_active ? 'Flujo activado' : 'Flujo desactivado',
        ]);
    }

    /**
     * GET /admin/flow-builder/node-types
     * Devuelve la lista de tipos de nodo disponibles, agrupados por categoría.
     * El frontend lo usa para armar la paleta lateral.
     */
    public function nodeTypes(): JsonResponse
    {
        return response()->json([
            'data' => $this->buildNodeCatalog(),
        ]);
    }

    /**
     * GET /admin/flow-builder/purposes
     * Devuelve los purposes disponibles para crear/filtrar flows.
     */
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

    // --- Helpers ---

    private function generateSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;
        while (Flow::where('slug', $slug)->exists()) {
            $slug = $base . '-' . ++$i;
        }
        return $slug;
    }

    /**
     * Resuelve un node_id que puede ser un ID real (int) o un client_id (string).
     */
    private function resolveNodeId(mixed $idOrClientId, array $clientIdMap): ?int
    {
        if (is_int($idOrClientId) || ctype_digit((string) $idOrClientId)) {
            return (int) $idOrClientId;
        }
        return $clientIdMap[$idOrClientId] ?? null;
    }

    /**
     * Catálogo de tipos de nodo agrupados por categoría.
     * Cada item tiene: type, label, icon (mdi-*), category, defaultPayload.
     */
    private function buildNodeCatalog(): array
    {
        return [
            [
                'category' => 'Inicio/Fin',
                'color' => '#10b981',
                'nodes' => [
                    ['type' => FlowNode::TYPE_START, 'label' => 'Inicio', 'icon' => 'mdi-play-circle', 'defaultPayload' => null],
                    ['type' => FlowNode::TYPE_END, 'label' => 'Fin', 'icon' => 'mdi-stop-circle', 'defaultPayload' => null],
                ],
            ],
            [
                'category' => 'Mensajes',
                'color' => '#3b82f6',
                'nodes' => [
                    ['type' => FlowNode::TYPE_MESSAGE, 'label' => 'Texto', 'icon' => 'mdi-message-text', 'defaultPayload' => ['text' => '']],
                    ['type' => FlowNode::TYPE_IMAGE, 'label' => 'Imagen', 'icon' => 'mdi-image', 'defaultPayload' => ['media_url' => '', 'caption' => '']],
                    ['type' => FlowNode::TYPE_VIDEO, 'label' => 'Video', 'icon' => 'mdi-video', 'defaultPayload' => ['media_url' => '', 'caption' => '']],
                    ['type' => FlowNode::TYPE_AUDIO, 'label' => 'Audio', 'icon' => 'mdi-volume-high', 'defaultPayload' => ['media_url' => '']],
                    ['type' => FlowNode::TYPE_DOCUMENT, 'label' => 'Documento', 'icon' => 'mdi-file-document', 'defaultPayload' => ['media_url' => '', 'caption' => '', 'filename' => '']],
                    ['type' => FlowNode::TYPE_LOCATION_REQUEST, 'label' => 'Pedir ubicación', 'icon' => 'mdi-map-marker', 'defaultPayload' => ['text' => 'Compárteme tu ubicación']],
                ],
            ],
            [
                'category' => 'Interactivos',
                'color' => '#8b5cf6',
                'nodes' => [
                    ['type' => FlowNode::TYPE_INTERACTIVE_BUTTONS, 'label' => 'Botones', 'icon' => 'mdi-gesture-tap-button', 'defaultPayload' => ['text' => '', 'buttons' => [['id' => 'btn_1', 'title' => 'Opción 1']]]],
                    ['type' => FlowNode::TYPE_INTERACTIVE_LIST, 'label' => 'Lista', 'icon' => 'mdi-format-list-bulleted', 'defaultPayload' => ['text' => '', 'button' => 'Ver opciones', 'sections' => [['title' => 'Sección', 'rows' => [['id' => 'row_1', 'title' => 'Opción 1', 'description' => '']]]]]],
                ],
            ],
            [
                'category' => 'Lógica',
                'color' => '#f59e0b',
                'nodes' => [
                    ['type' => FlowNode::TYPE_CONDITION, 'label' => 'Condición', 'icon' => 'mdi-source-branch', 'defaultPayload' => ['operator' => 'equals', 'left' => '{{context.last_input}}', 'right' => '']],
                    ['type' => FlowNode::TYPE_WAIT_INPUT, 'label' => 'Esperar respuesta', 'icon' => 'mdi-keyboard', 'defaultPayload' => ['text' => '', 'variable_name' => 'respuesta']],
                    ['type' => FlowNode::TYPE_DELAY, 'label' => 'Esperar tiempo', 'icon' => 'mdi-timer-sand', 'defaultPayload' => ['seconds' => 60]],
                    ['type' => FlowNode::TYPE_CANCEL_PROCESS, 'label' => 'Cancelar', 'icon' => 'mdi-cancel', 'defaultPayload' => ['text' => '']],
                ],
            ],
            [
                'category' => 'IA',
                'color' => '#ec4899',
                'nodes' => [
                    ['type' => FlowNode::TYPE_AI_MESSAGE, 'label' => 'Mensaje con IA', 'icon' => 'mdi-robot', 'defaultPayload' => ['prompt' => '']],
                    ['type' => FlowNode::TYPE_AI_COLLECT, 'label' => 'Recolectar con IA', 'icon' => 'mdi-robot-outline', 'defaultPayload' => ['prompt' => '', 'variable_name' => '']],
                    ['type' => FlowNode::TYPE_AI_CLASSIFY, 'label' => 'Clasificar con IA', 'icon' => 'mdi-robot-confused', 'defaultPayload' => ['prompt' => '', 'categories' => []]],
                ],
            ],
            [
                'category' => 'Equipo',
                'color' => '#64748b',
                'nodes' => [
                    ['type' => FlowNode::TYPE_HANDOFF_HUMAN, 'label' => 'Pasar a humano', 'icon' => 'mdi-account-arrow-right', 'defaultPayload' => ['text' => 'Te conecto con un asesor.']],
                    ['type' => FlowNode::TYPE_SURVEY, 'label' => 'Encuesta', 'icon' => 'mdi-poll', 'defaultPayload' => ['questions' => []]],
                ],
            ],
            [
                'category' => 'Microsip',
                'color' => '#0ea5e9',
                'nodes' => [
                    ['type' => FlowNode::TYPE_MICROSIP_ARTICULO_PICKER, 'label' => 'Selector de artículo', 'icon' => 'mdi-package-variant', 'defaultPayload' => ['mostrar_precios' => true]],
                    ['type' => FlowNode::TYPE_MICROSIP_BUSCAR_ARTICULO, 'label' => 'Buscar artículo', 'icon' => 'mdi-magnify', 'defaultPayload' => ['placeholder' => 'Escribe el nombre o código']],
                    ['type' => FlowNode::TYPE_MICROSIP_MOSTRAR_ARTICULO, 'label' => 'Mostrar artículo', 'icon' => 'mdi-eye', 'defaultPayload' => ['articulo_id_from' => 'context.articulo_id']],
                    ['type' => FlowNode::TYPE_MICROSIP_AGREGAR_CARRITO, 'label' => 'Agregar al carrito', 'icon' => 'mdi-cart-plus', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_SHOW_CART, 'label' => 'Ver carrito', 'icon' => 'mdi-cart', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_IDENTIFICAR_CLIENTE, 'label' => 'Identificar cliente', 'icon' => 'mdi-account-search', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_CONSULTA_SALDO, 'label' => 'Consultar saldo', 'icon' => 'mdi-cash-multiple', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_CHECK_STOCK, 'label' => 'Verificar stock', 'icon' => 'mdi-warehouse', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_CREAR_PEDIDO, 'label' => 'Crear pedido', 'icon' => 'mdi-clipboard-text', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_CREAR_REMISION, 'label' => 'Crear remisión', 'icon' => 'mdi-truck', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_CREAR_FACTURA, 'label' => 'Crear factura', 'icon' => 'mdi-receipt-text', 'defaultPayload' => []],
                    ['type' => FlowNode::TYPE_MICROSIP_VENTA_MOSTRADOR, 'label' => 'Venta mostrador', 'icon' => 'mdi-store', 'defaultPayload' => []],
                ],
            ],
        ];
    }
}
```

### 1.2 — Form Requests

Crea `Backend/app/Http/Requests/Admin/FlowBuilder/StoreFlowRequest.php`:

```php
class StoreFlowRequest extends FormRequest
{
    public function authorize(): bool { return true; } // auth ya está en middleware

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:2000',
            'purpose' => 'nullable|string|in:general,sales,support,survey',
            'settings' => 'nullable|array',
        ];
    }
}
```

Crea `Backend/app/Http/Requests/Admin/FlowBuilder/UpdateFlowRequest.php`:

```php
class UpdateFlowRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|string|max:120',
            'description' => 'nullable|string|max:2000',
            'is_active' => 'sometimes|boolean',
            'purpose' => 'nullable|string|in:general,sales,support,survey',
            'settings' => 'nullable|array',

            'nodes' => 'sometimes|array',
            'nodes.*.id' => 'nullable|integer',
            'nodes.*.client_id' => 'nullable|string|max:60',
            'nodes.*.type' => 'required_with:nodes|string|max:60',
            'nodes.*.label' => 'nullable|string|max:200',
            'nodes.*.payload' => 'nullable',
            'nodes.*.position_x' => 'nullable|integer',
            'nodes.*.position_y' => 'nullable|integer',
            'nodes.*.media_url' => 'nullable|string|max:500',

            'edges' => 'sometimes|array',
            'edges.*.source_node_id' => 'required_with:edges',
            'edges.*.target_node_id' => 'required_with:edges',
            'edges.*.source_handle' => 'nullable|string|max:60',
            'edges.*.condition_label' => 'nullable|string|max:200',
            'edges.*.order' => 'nullable|integer',
        ];
    }
}
```

### 1.3 — API Resources

Crea `Backend/app/Http/Resources/Admin/FlowBuilder/FlowResource.php`:

```php
class FlowResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_active' => (bool) $this->is_active,
            'purpose' => $this->purpose,
            'settings' => $this->settings,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'nodes' => FlowNodeResource::collection($this->whenLoaded('nodes')),
            'edges' => FlowEdgeResource::collection($this->whenLoaded('edges')),
            'triggers' => FlowTriggerResource::collection($this->whenLoaded('triggers')),
        ];
    }
}
```

`FlowListResource.php` — sin nodes/edges, solo metadata + conteos:

```php
class FlowListResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_active' => (bool) $this->is_active,
            'purpose' => $this->purpose,
            'nodes_count' => $this->nodes_count ?? 0,
            'edges_count' => $this->edges_count ?? 0,
            'triggers_count' => $this->triggers_count ?? 0,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
```

`FlowNodeResource.php`, `FlowEdgeResource.php`, `FlowTriggerResource.php` — directos: todos los campos del modelo, formato JSON.

### 1.4 — Rutas

Crea `Backend/routes/Admin/RoutesFlowBuilder.php` (o el archivo donde se cargan rutas admin):

```php
use App\Http\Controllers\Admin\FlowBuilderController;

Route::prefix('flow-builder')->group(function () {
    Route::get('/node-types', [FlowBuilderController::class, 'nodeTypes']);
    Route::get('/purposes', [FlowBuilderController::class, 'purposes']);
    Route::get('/flows', [FlowBuilderController::class, 'index']);
    Route::post('/flows', [FlowBuilderController::class, 'store']);
    Route::get('/flows/{flow}', [FlowBuilderController::class, 'show']);
    Route::put('/flows/{flow}', [FlowBuilderController::class, 'update']);
    Route::delete('/flows/{flow}', [FlowBuilderController::class, 'destroy']);
    Route::patch('/flows/{flow}/toggle-active', [FlowBuilderController::class, 'toggleActive']);
});
```

Registra este archivo donde corresponde según el patrón del proyecto (mira cómo se carga `RoutesMicrosip.php` y replícalo).

### 1.5 — Verificación backend

```bash
cd Backend
php artisan route:list | grep flow-builder
# Debe listar 8 rutas

php -l app/Http/Controllers/Admin/FlowBuilderController.php
```

Prueba con curl o Postman (asumiendo el método de auth que use admin):

```bash
# Listar
curl -H "Authorization: Bearer <TOKEN_ADMIN>" http://localhost:8000/admin/flow-builder/flows

# Catálogo de tipos
curl -H "Authorization: Bearer <TOKEN_ADMIN>" http://localhost:8000/admin/flow-builder/node-types | jq

# Crear
curl -X POST -H "Authorization: Bearer <TOKEN_ADMIN>" -H "Content-Type: application/json" \
  http://localhost:8000/admin/flow-builder/flows \
  -d '{"name":"Mi primer flujo","description":"Test"}'
```

El POST debe devolver 201 con el flow + un nodo start ya creado.

---

## Fase 2 — Frontend: instalar dependencias

```bash
cd Frontend
npm install @vue-flow/core
npm install @vue-flow/background @vue-flow/controls @vue-flow/minimap
```

Confirma que se agregaron a `package.json`:

```bash
cat package.json | grep -E "vue-flow"
```

---

## Fase 3 — Service axios

Crea `Frontend/src/services/FlowBuilder/FlowBuilderService.js`:

```javascript
import axios from 'axios';

const BASE = '/admin/flow-builder';

export default {
    listFlows(params = {}) {
        return axios.get(`${BASE}/flows`, { params });
    },
    getFlow(id) {
        return axios.get(`${BASE}/flows/${id}`);
    },
    createFlow(data) {
        return axios.post(`${BASE}/flows`, data);
    },
    updateFlow(id, data) {
        return axios.put(`${BASE}/flows/${id}`, data);
    },
    deleteFlow(id) {
        return axios.delete(`${BASE}/flows/${id}`);
    },
    toggleActive(id) {
        return axios.patch(`${BASE}/flows/${id}/toggle-active`);
    },
    getNodeTypes() {
        return axios.get(`${BASE}/node-types`);
    },
    getPurposes() {
        return axios.get(`${BASE}/purposes`);
    },
};
```

---

## Fase 4 — Pinia store del editor

Crea `Frontend/src/stores/FlowBuilderStore.js`:

```javascript
import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { v4 as uuidv4 } from 'uuid'; // si no está instalado, usa Date.now() + Math.random()
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService';

export const useFlowBuilderStore = defineStore('FlowBuilderStore', () => {
    // --- State ---
    const currentFlow = ref(null); // { id, name, slug, description, is_active, purpose, ... }
    const nodes = ref([]); // formato Vue Flow: [{id, type, position:{x,y}, data:{...}}]
    const edges = ref([]); // formato Vue Flow: [{id, source, target, sourceHandle?, label?}]
    const selectedNodeId = ref(null);
    const isDirty = ref(false);
    const isLoading = ref(false);
    const isSaving = ref(false);
    const nodeCatalog = ref([]); // categorías + tipos

    // --- Getters ---
    const selectedNode = computed(() =>
        nodes.value.find(n => n.id === selectedNodeId.value) || null
    );

    // --- Actions ---

    async function loadCatalog() {
        const { data } = await FlowBuilderService.getNodeTypes();
        nodeCatalog.value = data.data;
    }

    function findNodeMeta(type) {
        for (const cat of nodeCatalog.value) {
            const m = cat.nodes.find(n => n.type === type);
            if (m) return { ...m, color: cat.color, category: cat.category };
        }
        return { type, label: type, icon: 'mdi-help-circle', color: '#999', defaultPayload: null };
    }

    async function loadFlow(flowId) {
        isLoading.value = true;
        try {
            const { data } = await FlowBuilderService.getFlow(flowId);
            const flow = data.data;
            currentFlow.value = {
                id: flow.id,
                name: flow.name,
                slug: flow.slug,
                description: flow.description,
                is_active: flow.is_active,
                purpose: flow.purpose,
                settings: flow.settings,
            };
            nodes.value = (flow.nodes || []).map(n => mapBackendNodeToVueFlow(n));
            edges.value = (flow.edges || []).map(e => mapBackendEdgeToVueFlow(e));
            isDirty.value = false;
            selectedNodeId.value = null;
        } finally {
            isLoading.value = false;
        }
    }

    function mapBackendNodeToVueFlow(n) {
        const meta = findNodeMeta(n.type);
        return {
            id: String(n.id),
            type: 'flowNode', // type del componente Vue Flow custom
            position: { x: n.position_x || 0, y: n.position_y || 0 },
            data: {
                backendId: n.id,
                nodeType: n.type, // el tipo del FlowMaker
                label: n.label || meta.label,
                payload: n.payload,
                media_url: n.media_url,
                meta,
            },
        };
    }

    function mapBackendEdgeToVueFlow(e) {
        return {
            id: `e${e.id}`,
            source: String(e.source_node_id),
            target: String(e.target_node_id),
            sourceHandle: e.source_handle || null,
            label: e.condition_label || null,
            data: {
                backendId: e.id,
                order: e.order,
            },
        };
    }

    function addNode(type, position) {
        const meta = findNodeMeta(type);
        const clientId = 'new_' + uuidv4().slice(0, 8);
        const newNode = {
            id: clientId,
            type: 'flowNode',
            position: { x: Math.round(position.x), y: Math.round(position.y) },
            data: {
                backendId: null,
                clientId,
                nodeType: type,
                label: meta.label,
                payload: cloneDefault(meta.defaultPayload),
                media_url: null,
                meta,
            },
        };
        nodes.value.push(newNode);
        isDirty.value = true;
        selectedNodeId.value = clientId;
        return newNode;
    }

    function removeNode(id) {
        nodes.value = nodes.value.filter(n => n.id !== id);
        // Borra también los edges relacionados
        edges.value = edges.value.filter(e => e.source !== id && e.target !== id);
        if (selectedNodeId.value === id) selectedNodeId.value = null;
        isDirty.value = true;
    }

    function addEdge(source, target, sourceHandle = null) {
        // Evitar duplicado exacto
        const exists = edges.value.some(e =>
            e.source === source && e.target === target && (e.sourceHandle || null) === sourceHandle
        );
        if (exists) return null;

        const id = 'edge_' + uuidv4().slice(0, 8);
        const newEdge = { id, source, target, sourceHandle, label: null, data: { backendId: null } };
        edges.value.push(newEdge);
        isDirty.value = true;
        return newEdge;
    }

    function removeEdge(id) {
        edges.value = edges.value.filter(e => e.id !== id);
        isDirty.value = true;
    }

    function updateNodePosition(id, position) {
        const n = nodes.value.find(n => n.id === id);
        if (!n) return;
        n.position = { x: Math.round(position.x), y: Math.round(position.y) };
        isDirty.value = true;
    }

    function updateNodeData(id, patch) {
        const n = nodes.value.find(n => n.id === id);
        if (!n) return;
        n.data = { ...n.data, ...patch };
        isDirty.value = true;
    }

    function updateNodePayload(id, payload) {
        updateNodeData(id, { payload });
    }

    function updateNodeLabel(id, label) {
        updateNodeData(id, { label });
    }

    function selectNode(id) {
        selectedNodeId.value = id;
    }

    function updateFlowMeta(patch) {
        if (!currentFlow.value) return;
        currentFlow.value = { ...currentFlow.value, ...patch };
        isDirty.value = true;
    }

    async function saveFlow() {
        if (!currentFlow.value) return;
        isSaving.value = true;
        try {
            const payload = {
                name: currentFlow.value.name,
                description: currentFlow.value.description,
                is_active: currentFlow.value.is_active,
                purpose: currentFlow.value.purpose,
                settings: currentFlow.value.settings,

                nodes: nodes.value.map(n => ({
                    id: n.data.backendId || null,
                    client_id: n.data.clientId || null,
                    type: n.data.nodeType,
                    label: n.data.label,
                    payload: n.data.payload,
                    position_x: Math.round(n.position.x),
                    position_y: Math.round(n.position.y),
                    media_url: n.data.media_url,
                })),

                edges: edges.value.map(e => ({
                    source_node_id: parseIdOrClient(e.source),
                    target_node_id: parseIdOrClient(e.target),
                    source_handle: e.sourceHandle || null,
                    condition_label: e.label || null,
                    order: e.data?.order || 0,
                })),
            };

            const { data } = await FlowBuilderService.updateFlow(currentFlow.value.id, payload);
            // Recargar el state con los IDs reales que el backend devolvió
            const fresh = data.data;
            currentFlow.value = {
                id: fresh.id, name: fresh.name, slug: fresh.slug, description: fresh.description,
                is_active: fresh.is_active, purpose: fresh.purpose, settings: fresh.settings,
            };
            nodes.value = (fresh.nodes || []).map(mapBackendNodeToVueFlow);
            edges.value = (fresh.edges || []).map(mapBackendEdgeToVueFlow);
            isDirty.value = false;
        } finally {
            isSaving.value = false;
        }
    }

    function parseIdOrClient(v) {
        // v puede ser "123" (ID real string-num) o "new_abcdef" (client_id)
        if (/^\d+$/.test(v)) return parseInt(v, 10);
        return v; // string client_id; el backend resuelve
    }

    function cloneDefault(p) {
        if (p === null || p === undefined) return null;
        return JSON.parse(JSON.stringify(p));
    }

    function reset() {
        currentFlow.value = null;
        nodes.value = [];
        edges.value = [];
        selectedNodeId.value = null;
        isDirty.value = false;
    }

    return {
        // state
        currentFlow, nodes, edges, selectedNodeId, isDirty, isLoading, isSaving, nodeCatalog,
        // getters
        selectedNode,
        // actions
        loadCatalog, findNodeMeta, loadFlow, addNode, removeNode, addEdge, removeEdge,
        updateNodePosition, updateNodeData, updateNodePayload, updateNodeLabel,
        selectNode, updateFlowMeta, saveFlow, reset,
    };
});
```

Si `uuid` no está en `package.json`, **instálalo**:

```bash
npm install uuid
```

---

## Fase 5 — Vista de lista (`FlowsList.vue`)

Crea `Frontend/src/views/Admin/FlowBuilder/FlowsList.vue`. Una tabla Vuetify con:

- Buscador (input texto que filtra por nombre)
- Filtro por purpose (select)
- Filtro por is_active (toggle)
- Tabla con columnas: Nombre, Propósito, Activo (chip verde/gris), Nodos, Triggers, Actualizado, Acciones
- Botón "Nuevo flujo" → modal con campos `name`, `description`, `purpose` → POST → redirige a `/admin/flow-builder/{id}/editor`
- Acciones por fila: Editar (→ `/admin/flow-builder/{id}/editor`), Activar/Desactivar (PATCH toggle), Eliminar (con confirmación)
- Paginación

Estructura mínima:

```vue
<template>
  <div class="pa-4">
    <v-card>
      <v-card-title class="d-flex align-center">
        <span>Flujos del bot</span>
        <v-spacer />
        <v-btn color="primary" prepend-icon="mdi-plus" @click="openCreateDialog">
          Nuevo flujo
        </v-btn>
      </v-card-title>

      <v-card-text>
        <div class="d-flex ga-2 mb-4">
          <v-text-field v-model="search" label="Buscar" prepend-inner-icon="mdi-magnify"
                        density="compact" hide-details clearable @update:model-value="debouncedSearch" />
          <v-select v-model="filters.purpose" :items="purposeOptions" label="Propósito"
                    density="compact" hide-details clearable @update:model-value="loadList" />
          <v-select v-model="filters.is_active" :items="activeOptions" label="Estado"
                    density="compact" hide-details clearable @update:model-value="loadList" />
        </div>

        <v-data-table-server
          :headers="headers"
          :items="flows"
          :items-length="total"
          :items-per-page="perPage"
          :page="page"
          :loading="loading"
          @update:page="onPageChange"
          @update:items-per-page="onPerPageChange">

          <template #item.is_active="{ item }">
            <v-chip :color="item.is_active ? 'success' : 'grey'" size="small">
              {{ item.is_active ? 'Activo' : 'Inactivo' }}
            </v-chip>
          </template>

          <template #item.purpose="{ item }">
            {{ purposeLabel(item.purpose) }}
          </template>

          <template #item.updated_at="{ item }">
            {{ formatDate(item.updated_at) }}
          </template>

          <template #item.actions="{ item }">
            <v-btn icon="mdi-pencil" size="small" variant="text" @click="openEditor(item.id)" />
            <v-btn :icon="item.is_active ? 'mdi-pause' : 'mdi-play'" size="small" variant="text"
                   :color="item.is_active ? 'warning' : 'success'" @click="toggleActive(item)" />
            <v-btn icon="mdi-delete" size="small" variant="text" color="error" @click="confirmDelete(item)" />
          </template>
        </v-data-table-server>
      </v-card-text>
    </v-card>

    <!-- Diálogo crear flow -->
    <v-dialog v-model="createDialog.open" max-width="500">
      <v-card>
        <v-card-title>Nuevo flujo</v-card-title>
        <v-card-text>
          <v-text-field v-model="createDialog.name" label="Nombre" :rules="[v => !!v || 'Requerido']" />
          <v-textarea v-model="createDialog.description" label="Descripción" rows="2" />
          <v-select v-model="createDialog.purpose" :items="purposeOptions" label="Propósito" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="createDialog.open = false">Cancelar</v-btn>
          <v-btn color="primary" :loading="createDialog.saving" @click="createFlow">Crear</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Confirmación de borrado -->
    <v-dialog v-model="deleteDialog.open" max-width="400">
      <v-card>
        <v-card-title>Eliminar flujo</v-card-title>
        <v-card-text>
          ¿Seguro que quieres eliminar "<strong>{{ deleteDialog.item?.name }}</strong>"?
          Esta acción no se puede deshacer.
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="deleteDialog.open = false">Cancelar</v-btn>
          <v-btn color="error" :loading="deleteDialog.saving" @click="doDelete">Eliminar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
// Imports
import { ref, reactive, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService';

const router = useRouter();

// State
const flows = ref([]);
const total = ref(0);
const page = ref(1);
const perPage = ref(20);
const loading = ref(false);
const search = ref('');
const filters = reactive({ purpose: null, is_active: null });
const purposeOptions = ref([]);

const activeOptions = [
    { title: 'Todos', value: null },
    { title: 'Activos', value: 'true' },
    { title: 'Inactivos', value: 'false' },
];

const headers = [
    { title: 'Nombre', key: 'name' },
    { title: 'Propósito', key: 'purpose' },
    { title: 'Estado', key: 'is_active' },
    { title: 'Nodos', key: 'nodes_count', align: 'end' },
    { title: 'Triggers', key: 'triggers_count', align: 'end' },
    { title: 'Actualizado', key: 'updated_at' },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

const createDialog = reactive({ open: false, name: '', description: '', purpose: 'general', saving: false });
const deleteDialog = reactive({ open: false, item: null, saving: false });

// Funciones (implementar: loadList, debouncedSearch con lodash o setTimeout manual,
// openCreateDialog, createFlow, openEditor, toggleActive, confirmDelete, doDelete,
// onPageChange, onPerPageChange, formatDate, purposeLabel, loadPurposes)
// ... cada una es 5-10 líneas. Implementar todas.

onMounted(async () => {
    await loadPurposes();
    await loadList();
});
</script>
```

(El script completo lo implementas tú, Claude Code. Sigue el patrón observado en `Administradores.vue` u otra pantalla similar para confirmación, snackbars de éxito/error, y manejo de loading.)

---

## Fase 6 — Vista de editor (`FlowEditor.vue`)

Esta es la pantalla central. Crea estos componentes:

### 6.1 — `Frontend/src/views/Admin/FlowBuilder/FlowEditor.vue`

Layout de tres columnas (Vuetify):

```
┌─────────────────────────────────────────────────────────┐
│  TopBar: nombre editable | badge activo | Guardar | ... │
├──────────┬─────────────────────────────────┬────────────┤
│          │                                 │            │
│ Paleta   │         Canvas (Vue Flow)       │ Propiedades│
│ de nodos │                                 │ del nodo   │
│ (left)   │   + minimap esquina             │ seleccionado│
│ 250px    │   + controls zoom               │ 320px      │
│          │                                 │            │
└──────────┴─────────────────────────────────┴────────────┘
```

Estructura:

```vue
<template>
  <div class="flow-editor-root">
    <FlowEditorToolbar
      @save="onSave"
      @back="onBack" />

    <div class="flow-editor-body">
      <NodesPalette class="palette" />

      <FlowCanvas
        class="canvas"
        @node-dropped="onNodeDropped"
        @node-selected="onNodeSelected"
        @canvas-clicked="onCanvasClicked" />

      <NodePropertiesPanel
        class="properties"
        :node="store.selectedNode" />
    </div>

    <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000">
      {{ snackbar.text }}
    </v-snackbar>
  </div>
</template>

<script setup>
import { onMounted, onBeforeUnmount, reactive } from 'vue';
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router';
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore';
import FlowEditorToolbar from '@/components/FlowBuilder/toolbar/FlowEditorToolbar.vue';
import NodesPalette from '@/components/FlowBuilder/palette/NodesPalette.vue';
import FlowCanvas from '@/components/FlowBuilder/canvas/FlowCanvas.vue';
import NodePropertiesPanel from '@/components/FlowBuilder/properties/NodePropertiesPanel.vue';

const route = useRoute();
const router = useRouter();
const store = useFlowBuilderStore();
const snackbar = reactive({ show: false, color: 'success', text: '' });

onMounted(async () => {
    await store.loadCatalog();
    await store.loadFlow(Number(route.params.id));
});

onBeforeUnmount(() => {
    store.reset();
});

// Bloquear navegación si hay cambios sin guardar
onBeforeRouteLeave((to, from) => {
    if (store.isDirty) {
        const ok = window.confirm('Tienes cambios sin guardar. ¿Salir de todos modos?');
        return ok;
    }
});

async function onSave() {
    try {
        await store.saveFlow();
        snackbar.color = 'success';
        snackbar.text = 'Flujo guardado';
        snackbar.show = true;
    } catch (e) {
        snackbar.color = 'error';
        snackbar.text = 'Error al guardar: ' + (e.response?.data?.message || e.message);
        snackbar.show = true;
    }
}

function onBack() {
    router.push({ name: 'admin-flow-builder-list' });
}

function onNodeDropped({ type, position }) {
    store.addNode(type, position);
}

function onNodeSelected(id) {
    store.selectNode(id);
}

function onCanvasClicked() {
    store.selectNode(null);
}
</script>

<style scoped>
.flow-editor-root { display: flex; flex-direction: column; height: 100vh; overflow: hidden; }
.flow-editor-body { display: flex; flex: 1; min-height: 0; }
.palette { width: 260px; min-width: 260px; border-right: 1px solid #e5e7eb; overflow-y: auto; }
.canvas { flex: 1; min-width: 0; position: relative; }
.properties { width: 340px; min-width: 340px; border-left: 1px solid #e5e7eb; overflow-y: auto; }
</style>
```

### 6.2 — `Frontend/src/components/FlowBuilder/toolbar/FlowEditorToolbar.vue`

Barra superior con: botón "Volver", nombre del flow (editable inline), chip de estado activo/inactivo, botón guardar (deshabilitado si no isDirty), indicador "Guardando..." cuando aplica.

```vue
<template>
  <div class="toolbar pa-2 d-flex align-center" style="border-bottom:1px solid #e5e7eb;">
    <v-btn icon="mdi-arrow-left" variant="text" @click="$emit('back')" />
    <v-text-field v-if="store.currentFlow"
                  v-model="flowName"
                  variant="plain"
                  hide-details
                  density="compact"
                  class="flow-name-input"
                  @blur="commitName" />
    <v-chip v-if="store.currentFlow"
            :color="store.currentFlow.is_active ? 'success' : 'grey'"
            size="small"
            class="ml-2">
      {{ store.currentFlow.is_active ? 'Activo' : 'Inactivo' }}
    </v-chip>
    <v-spacer />
    <span v-if="store.isDirty" class="text-warning text-caption mr-2">Cambios sin guardar</span>
    <v-btn color="primary" prepend-icon="mdi-content-save" :loading="store.isSaving"
           :disabled="!store.isDirty" @click="$emit('save')">
      Guardar
    </v-btn>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore';

const store = useFlowBuilderStore();
defineEmits(['save', 'back']);

const flowName = ref('');
watch(() => store.currentFlow?.name, (v) => { if (v) flowName.value = v; }, { immediate: true });

function commitName() {
    if (flowName.value && flowName.value !== store.currentFlow.name) {
        store.updateFlowMeta({ name: flowName.value });
    }
}
</script>
```

### 6.3 — `Frontend/src/components/FlowBuilder/palette/NodesPalette.vue`

Sidebar con todas las categorías del catalog, cada una expandible (v-expansion-panels), y cada item es draggable con HTML5 D&D.

```vue
<template>
  <div class="palette pa-2">
    <div class="text-caption text-grey mb-2">Arrastra al lienzo</div>
    <v-expansion-panels v-model="openPanels" multiple>
      <v-expansion-panel v-for="cat in store.nodeCatalog" :key="cat.category">
        <v-expansion-panel-title>
          <div class="d-flex align-center">
            <div class="cat-dot" :style="{ background: cat.color }" />
            <span class="ml-2">{{ cat.category }}</span>
          </div>
        </v-expansion-panel-title>
        <v-expansion-panel-text>
          <div v-for="n in cat.nodes" :key="n.type"
               class="node-item"
               draggable="true"
               @dragstart="onDragStart($event, n.type)">
            <v-icon :icon="n.icon" size="20" class="mr-2" />
            <span class="text-body-2">{{ n.label }}</span>
          </div>
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore';

const store = useFlowBuilderStore();
const openPanels = ref([0, 1, 2]); // por defecto abrir 3 primeras categorías

function onDragStart(ev, type) {
    ev.dataTransfer.setData('application/flowmaker-node-type', type);
    ev.dataTransfer.effectAllowed = 'copy';
}
</script>

<style scoped>
.cat-dot { width:10px; height:10px; border-radius:50%; }
.node-item {
    display:flex; align-items:center; padding:6px 8px;
    border:1px solid #e5e7eb; border-radius:6px; margin-bottom:6px;
    cursor:grab; user-select:none; background:white;
}
.node-item:hover { background:#f9fafb; }
.node-item:active { cursor:grabbing; }
</style>
```

### 6.4 — `Frontend/src/components/FlowBuilder/canvas/FlowCanvas.vue`

El canvas Vue Flow real. Imports clave:

```vue
<template>
  <div class="canvas-wrapper" @dragover.prevent @drop="onDrop">
    <VueFlow
      v-model:nodes="store.nodes"
      v-model:edges="store.edges"
      :node-types="nodeTypes"
      @node-click="onNodeClick"
      @pane-click="onPaneClick"
      @connect="onConnect"
      @node-drag-stop="onNodeDragStop"
      @nodes-change="onNodesChange"
      @edges-change="onEdgesChange"
      :default-viewport="{ zoom: 0.85 }"
      :min-zoom="0.2"
      :max-zoom="2"
      :delete-key-code="['Backspace', 'Delete']"
      fit-view-on-init>

      <Background pattern-color="#aaa" :gap="20" />
      <MiniMap />
      <Controls />
    </VueFlow>
  </div>
</template>

<script setup>
import { markRaw, ref, watch } from 'vue';
import { VueFlow, useVueFlow } from '@vue-flow/core';
import { Background } from '@vue-flow/background';
import { Controls } from '@vue-flow/controls';
import { MiniMap } from '@vue-flow/minimap';
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore';
import BaseFlowNode from './nodes/BaseFlowNode.vue';

import '@vue-flow/core/dist/style.css';
import '@vue-flow/core/dist/theme-default.css';
import '@vue-flow/controls/dist/style.css';
import '@vue-flow/minimap/dist/style.css';

const store = useFlowBuilderStore();
const emit = defineEmits(['node-dropped', 'node-selected', 'canvas-clicked']);

const { project } = useVueFlow();

const nodeTypes = {
    flowNode: markRaw(BaseFlowNode),
};

function onDrop(event) {
    event.preventDefault();
    const type = event.dataTransfer.getData('application/flowmaker-node-type');
    if (!type) return;

    const bounds = event.currentTarget.getBoundingClientRect();
    const position = project({
        x: event.clientX - bounds.left,
        y: event.clientY - bounds.top,
    });
    emit('node-dropped', { type, position });
}

function onNodeClick({ node }) {
    emit('node-selected', node.id);
}

function onPaneClick() {
    emit('canvas-clicked');
}

function onConnect({ source, target, sourceHandle }) {
    store.addEdge(source, target, sourceHandle);
}

function onNodeDragStop({ node }) {
    store.updateNodePosition(node.id, node.position);
}

function onNodesChange(changes) {
    for (const c of changes) {
        if (c.type === 'remove') store.removeNode(c.id);
    }
}

function onEdgesChange(changes) {
    for (const c of changes) {
        if (c.type === 'remove') store.removeEdge(c.id);
    }
}
</script>

<style scoped>
.canvas-wrapper { width:100%; height:100%; }
</style>
```

### 6.5 — `Frontend/src/components/FlowBuilder/canvas/nodes/BaseFlowNode.vue`

Componente custom para Vue Flow. Renderiza la "card" visual del nodo.

```vue
<template>
  <div class="flow-node" :style="cardStyle">
    <!-- Handle de entrada (excepto start) -->
    <Handle
      v-if="meta.type !== 'start'"
      type="target"
      :position="Position.Top"
      :style="{ background: meta.color }"
    />

    <div class="flow-node__header" :style="{ background: meta.color }">
      <v-icon :icon="meta.icon" size="16" color="white" />
      <span class="ml-2">{{ data.label || meta.label }}</span>
    </div>

    <div class="flow-node__body">
      <div class="text-caption text-grey">{{ meta.category }}</div>
      <div v-if="preview" class="text-body-2 mt-1 preview">{{ preview }}</div>
    </div>

    <!-- Handles de salida -->
    <template v-if="meta.type === 'condition'">
      <Handle type="source" :position="Position.Bottom" id="yes" :style="{ left:'30%', background:'#10b981' }" />
      <Handle type="source" :position="Position.Bottom" id="no"  :style="{ left:'70%', background:'#ef4444' }" />
      <div class="handle-labels">
        <span class="label-yes">Sí</span>
        <span class="label-no">No</span>
      </div>
    </template>
    <Handle
      v-else-if="meta.type !== 'end'"
      type="source"
      :position="Position.Bottom"
      :style="{ background: meta.color }"
    />
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { Handle, Position } from '@vue-flow/core';

const props = defineProps({
    id: String,
    data: Object,
    selected: Boolean,
});

const meta = computed(() => ({
    ...props.data.meta,
    type: props.data.nodeType,
}));

const cardStyle = computed(() => ({
    border: props.selected ? `2px solid ${meta.value.color}` : '1px solid #d1d5db',
    boxShadow: props.selected ? `0 0 0 4px ${meta.value.color}33` : '0 1px 2px rgba(0,0,0,0.05)',
}));

const preview = computed(() => {
    const p = props.data.payload;
    if (!p) return null;
    if (typeof p.text === 'string') return truncate(p.text, 60);
    if (p.media_url) return '📎 ' + truncate(p.media_url, 50);
    return null;
});

function truncate(s, n) { return s.length > n ? s.slice(0, n - 1) + '…' : s; }
</script>

<style scoped>
.flow-node {
    background:white; border-radius:8px; min-width:180px; max-width:240px;
    font-family: inherit; font-size:13px;
}
.flow-node__header {
    display:flex; align-items:center; padding:6px 10px;
    color:white; border-radius:7px 7px 0 0; font-weight:500;
}
.flow-node__body { padding:8px 10px; }
.preview {
    white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
    background:#f9fafb; padding:4px 6px; border-radius:4px;
}
.handle-labels { display:flex; justify-content:space-around; font-size:10px; margin-top:4px; }
.label-yes { color:#10b981; font-weight:600; }
.label-no { color:#ef4444; font-weight:600; }
</style>
```

### 6.6 — `Frontend/src/components/FlowBuilder/properties/NodePropertiesPanel.vue`

Panel derecho. Si no hay nodo seleccionado, muestra metadata del flow. Si hay, muestra: label editable + textarea con JSON del payload.

```vue
<template>
  <div class="properties pa-3">
    <template v-if="!node">
      <div class="text-h6 mb-3">Propiedades del flujo</div>
      <v-text-field v-if="store.currentFlow" v-model="flowName" label="Nombre" density="compact" @blur="commitName" />
      <v-textarea v-if="store.currentFlow" v-model="flowDescription" label="Descripción" rows="3" density="compact" @blur="commitDescription" />
      <v-select v-if="store.currentFlow"
                v-model="flowPurpose"
                :items="purposeOptions"
                item-title="label" item-value="value"
                label="Propósito" density="compact"
                @update:model-value="commitPurpose" />
    </template>

    <template v-else>
      <div class="d-flex align-center mb-3">
        <v-icon :icon="node.data.meta.icon" :color="node.data.meta.color" />
        <div class="ml-2">
          <div class="text-h6">{{ node.data.meta.label }}</div>
          <div class="text-caption text-grey">{{ node.data.meta.category }}</div>
        </div>
        <v-spacer />
        <v-btn v-if="canDelete" icon="mdi-delete" size="small" variant="text" color="error"
               @click="onDelete" />
      </div>

      <v-text-field v-model="nodeLabel" label="Etiqueta" density="compact" @blur="commitLabel" />

      <div class="text-caption text-grey mt-3 mb-1">Payload (JSON)</div>
      <v-textarea v-model="payloadText"
                  :error-messages="jsonError ? [jsonError] : []"
                  rows="14"
                  variant="outlined"
                  density="compact"
                  class="payload-textarea"
                  @input="onPayloadInput" />

      <div class="text-caption text-grey mt-2">
        Tipo: <code>{{ node.data.nodeType }}</code>
      </div>
      <div v-if="node.data.backendId" class="text-caption text-grey">
        ID: {{ node.data.backendId }}
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, watch, computed, onMounted } from 'vue';
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore';
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService';

const props = defineProps({ node: Object });
const store = useFlowBuilderStore();

const purposeOptions = ref([]);
const flowName = ref('');
const flowDescription = ref('');
const flowPurpose = ref('general');
const nodeLabel = ref('');
const payloadText = ref('');
const jsonError = ref(null);

onMounted(async () => {
    const { data } = await FlowBuilderService.getPurposes();
    purposeOptions.value = data.data;
});

watch(() => store.currentFlow, (f) => {
    if (f) {
        flowName.value = f.name;
        flowDescription.value = f.description || '';
        flowPurpose.value = f.purpose || 'general';
    }
}, { immediate: true });

watch(() => props.node, (n) => {
    if (n) {
        nodeLabel.value = n.data.label || '';
        payloadText.value = JSON.stringify(n.data.payload ?? {}, null, 2);
        jsonError.value = null;
    }
}, { immediate: true });

const canDelete = computed(() => {
    if (!props.node) return false;
    // No permitir borrar el nodo start si es el único
    if (props.node.data.nodeType === 'start') {
        const startCount = store.nodes.filter(n => n.data.nodeType === 'start').length;
        return startCount > 1;
    }
    return true;
});

function commitName() {
    if (store.currentFlow && flowName.value !== store.currentFlow.name) {
        store.updateFlowMeta({ name: flowName.value });
    }
}
function commitDescription() {
    if (store.currentFlow && flowDescription.value !== (store.currentFlow.description || '')) {
        store.updateFlowMeta({ description: flowDescription.value });
    }
}
function commitPurpose() {
    if (store.currentFlow && flowPurpose.value !== store.currentFlow.purpose) {
        store.updateFlowMeta({ purpose: flowPurpose.value });
    }
}
function commitLabel() {
    if (props.node && nodeLabel.value !== props.node.data.label) {
        store.updateNodeLabel(props.node.id, nodeLabel.value);
    }
}
function onPayloadInput() {
    try {
        const parsed = JSON.parse(payloadText.value || '{}');
        jsonError.value = null;
        store.updateNodePayload(props.node.id, parsed);
    } catch (e) {
        jsonError.value = 'JSON inválido: ' + e.message;
    }
}
function onDelete() {
    if (!props.node) return;
    if (confirm('¿Eliminar este nodo? Sus conexiones también se borrarán.')) {
        store.removeNode(props.node.id);
    }
}
</script>

<style scoped>
.payload-textarea :deep(textarea) { font-family: ui-monospace, monospace; font-size:12px; }
</style>
```

---

## Fase 7 — Rutas

En `Frontend/src/router/` (donde estén las rutas admin, según `00-analisis.md`):

```javascript
{
    path: '/admin/flow-builder',
    name: 'admin-flow-builder-list',
    component: () => import('@/views/Admin/FlowBuilder/FlowsList.vue'),
    meta: { requiresAuth: true, role: 'admin' },
},
{
    path: '/admin/flow-builder/:id/editor',
    name: 'admin-flow-builder-editor',
    component: () => import('@/views/Admin/FlowBuilder/FlowEditor.vue'),
    meta: { requiresAuth: true, role: 'admin' },
},
```

Usa los nombres de los meta props que ya use el proyecto. Si en lugar de `role: 'admin'` el proyecto usa otro patrón (ej. `requiresAdmin: true`), respétalo.

Y agrega el enlace al menú admin en `DashboardLayoutAdmin.vue` (probablemente hay una lista de items del nav drawer). Item nuevo:

```javascript
{ title: 'Flujos del bot', icon: 'mdi-graph-outline', route: 'admin-flow-builder-list' }
```

---

## Fase 8 — Verificación

### 8.1 — Backend

```bash
cd Backend
php artisan route:list | grep flow-builder
# Esperado: 8 rutas

# Con un usuario admin loggeado (obtén token según el método de auth):
curl -H "Authorization: Bearer <TOKEN>" http://localhost:8000/admin/flow-builder/node-types | jq '.data | length'
# Esperado: 7 (categorías)

curl -X POST -H "Authorization: Bearer <TOKEN>" -H "Content-Type: application/json" \
  http://localhost:8000/admin/flow-builder/flows \
  -d '{"name":"Prompt 6 smoke test","purpose":"general"}' | jq

curl -H "Authorization: Bearer <TOKEN>" http://localhost:8000/admin/flow-builder/flows/1 | jq '.data | {id, name, nodes_count: (.nodes | length)}'
```

### 8.2 — Frontend

```bash
cd Frontend
npm run dev
```

Abre el navegador, loggéate como admin, ve a `/admin/flow-builder`:

1. **Lista vacía o con el flow recién creado** → ✅
2. **Click "Nuevo flujo"** → diálogo → completar → crear → redirige a editor
3. **En el editor:**
   - Paleta izquierda con 7 categorías expandibles
   - Canvas con el nodo "Inicio" centrado
   - Panel derecho con metadata del flow
4. **Arrastra "Texto" desde paleta al canvas** → debe crear un nodo nuevo
5. **Click en ese nodo** → panel derecho muestra label + textarea de payload
6. **Conecta Inicio → Texto** arrastrando desde el handle inferior del Inicio al superior del Texto
7. **Edita el JSON del payload** del Texto: `{"text": "Hola"}`, sin error rojo
8. **Click "Guardar"** → snackbar verde "Flujo guardado"
9. **Refresca la página (F5)** → el flow se carga con sus 2 nodos y 1 edge en las mismas posiciones

Si los 9 pasos pasan, el editor funciona end-to-end.

### 8.3 — Test funcional end-to-end con motor

Si tienes acceso a WhatsApp:

1. Crear un flow con: Inicio → Texto ("Hola desde el editor 👋") → Fin
2. Agregar un trigger en BD por tinker:

```php
\App\Models\Flow\FlowTrigger::create([
    'flow_id' => 1, // el id del flow
    'trigger_type' => 'keyword',
    'trigger_data' => ['keywords' => ['probar editor']],
    'priority' => 100,
    'is_active' => true,
]);
```

3. Activar el flow (botón "play" en la lista, o desde el editor cambiando is_active)
4. Mandar "probar editor" desde un WhatsApp de prueba al número de Sichat
5. Debe llegar "Hola desde el editor 👋"

Si llega, la cadena editor → backend → motor → driver → WhatsApp funciona completa.

---

## Salida final esperada

```
✅ Prompt 6 completado

Backend (10 archivos):
- Controllers/Admin/FlowBuilderController.php (~280 líneas)
- Requests/Admin/FlowBuilder/{StoreFlowRequest, UpdateFlowRequest}.php
- Resources/Admin/FlowBuilder/{Flow, FlowList, FlowNode, FlowEdge, FlowTrigger}Resource.php
- routes/Admin/RoutesFlowBuilder.php (registrado en [archivo donde se cargan])

Rutas registradas: 8 (verificado con php artisan route:list)

Frontend (8 archivos):
- views/Admin/FlowBuilder/{FlowsList, FlowEditor}.vue
- components/FlowBuilder/toolbar/FlowEditorToolbar.vue
- components/FlowBuilder/palette/NodesPalette.vue
- components/FlowBuilder/canvas/FlowCanvas.vue
- components/FlowBuilder/canvas/nodes/BaseFlowNode.vue
- components/FlowBuilder/properties/NodePropertiesPanel.vue
- services/FlowBuilder/FlowBuilderService.js
- stores/FlowBuilderStore.js

Rutas Vue Router agregadas: 2 (/admin/flow-builder, /admin/flow-builder/:id/editor)
Menú admin: enlace "Flujos del bot" agregado en DashboardLayoutAdmin.vue

Dependencias npm instaladas:
- @vue-flow/core
- @vue-flow/background
- @vue-flow/controls
- @vue-flow/minimap
- uuid (si no estaba)

Verificación backend:
- 8 rutas listadas en php artisan route:list
- POST /flows responde 201 con nodo start auto-creado: ✓
- GET /node-types devuelve 7 categorías: ✓

Verificación frontend (npm run dev arranca sin errores):
- /admin/flow-builder muestra la lista: ✓
- Crear flow desde diálogo redirige al editor: ✓
- Drag-drop desde paleta crea nodo en canvas: ✓
- Conectar dos nodos crea edge: ✓
- Editar payload JSON y guardar persiste: ✓
- Refrescar página reconstruye el canvas con posiciones intactas: ✓

Verificación end-to-end (si WhatsApp disponible):
- Flow creado desde editor + trigger keyword → mensaje real llega: [sí/no/n/a]

Hallazgos:
- [...]
- ninguno

Pendientes:
- Prompt 7: formularios schema-driven por tipo de nodo (reemplaza JSON crudo)
- Prompt 8: simulador "Probar flow" + AI generator + clonar/templates
- UI de triggers (la API está; falta pantalla para CRUD de triggers por flow) — entra en P7
```
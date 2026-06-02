# PROMPT 8 — Simulador "Probar flujo" + AI generator + edición iterativa

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. Pega este archivo completo. Es un prompt grande — déjalo correr completo.

---

## Pre-requisitos

- ✅ Prompts 1, 2, 3, 4.5, 6, 7 completados y validados
- ✅ El editor visual funciona: drag-drop, save, formularios, triggers
- ✅ El motor (`FlowExecutor`, `FlowResolver`, `FlowIntegrationService`) está activo y tiene 19 handlers registrados (15 core + 4 stubs IA/survey)
- ✅ El driver `WhatsAppDriver` envía mensajes reales (Prompt 3)

---

## Contexto

El editor ya permite diseñar flujos visualmente. Pero hoy el admin tiene un problema: **no puede probar lo que diseñó sin enviarlo a WhatsApp real**. Si el flujo tiene un bug, sólo se descubre con un cliente real, lo cual es horrible para iterar.

Este prompt entrega tres features grandes:

1. **Simulador integrado en el editor** — panel lateral con chat virtual + estado del motor en tiempo real. Permite probar el flujo completo sin tocar WhatsApp. Por defecto, los nodos Microsip responden con datos mock.

2. **AI Flow Generator** — botón en la lista de flujos que abre un diálogo "describe lo que quieres" y DeepSeek genera el flow completo con nodos, edges, payloads y triggers.

3. **Edición iterativa con IA** — desde el editor, botón "Mejorar con IA" que toma el flow actual + una instrucción ("agrega validación de RFC antes de pedir") y modifica el flow.

Todo el consumo de DeepSeek queda registrado en `ai_generation_log` para auditoría/debugging.

---

## REGLAS CRÍTICAS

✅ El simulador **NO envía mensajes reales** por WhatsApp ni toca el `WhatsAppDriver`. Usa un driver virtual.
✅ El simulador **NO crea `flow_executions` permanentes** — usa memoria en sesión del navegador o sesiones efímeras backend.
✅ El AI generator valida estructuralmente la respuesta de DeepSeek antes de persistir (debe haber `start`, edges no huérfanos, tipos válidos).
✅ Los nodos Microsip en el simulador responden con datos mock por defecto. Opcional: toggle "Modo real" que sí llama al puente.
✅ La integración con DeepSeek tiene timeout (60s) y manejo de fallos elegante.
✅ El log de IA guarda **siempre** lo que se mandó y lo que volvió, exitoso o fallido.
✅ DeepSeek API key viene de `config('deepseek.api_key')`, leída de `.env` por instalación.

❌ No instales paquetes nuevos del frontend.
❌ No reescribas `FlowExecutor` ni el motor core — el simulador lo invoca, no lo duplica.
❌ No metas API key hardcoded en código.
❌ No persistir `flow_executions` de simulación en la misma tabla de producción (o si lo haces, márcalos con `is_simulation = true`).
❌ No expongas el `ai_generation_log` al admin con prompts crudos sin autenticación.

---

## Fase 0 — Pre-flight

1. Confirmar que el motor está cargado:
   ```bash
   cd Backend && php artisan tinker
   ```
   ```php
   app(App\Services\Flow\FlowIntegrationService::class)->registeredTypes();
   ```
2. Listar handlers stub que aún no funcionan (IA + survey):
   - `ai_message`, `ai_collect`, `ai_classify`, `survey` — todos lanzan `FlowHandlerException`. Para el simulador hay que **darles un mock** o el simulador trona al llegar a uno.

3. Verificar variables env de DeepSeek (probablemente no existen aún):
   ```bash
   grep -i deepseek Backend/.env* 2>/dev/null
   ```

4. Confirmar tablas:
   ```bash
   cd Backend && php artisan tinker
   ```
   ```php
   Schema::hasTable('flows'); // true
   Schema::hasTable('flow_executions'); // true
   Schema::hasTable('flow_execution_steps'); // true
   ```

---

## Fase 1 — Migración: tabla `ai_generation_log` + columna `is_simulation`

### 1.1 — `create_ai_generation_log_table`

```php
Schema::create('ai_generation_log', function (Blueprint $table) {
    $table->id();
    $table->string('operation', 40)->index(); // 'generate_flow', 'iterate_flow', 'ai_message', 'ai_classify', 'ai_collect'
    $table->unsignedBigInteger('flow_id')->nullable()->index();
    $table->foreign('flow_id')->references('id')->on('flows')->nullOnDelete();
    $table->unsignedBigInteger('user_id')->nullable();
    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
    $table->string('model', 60)->default('deepseek-chat');
    $table->text('system_prompt')->nullable();
    $table->text('user_prompt'); // lo que pidió el usuario
    $table->longText('response')->nullable();
    $table->integer('prompt_tokens')->nullable();
    $table->integer('completion_tokens')->nullable();
    $table->integer('total_tokens')->nullable();
    $table->integer('latency_ms')->nullable();
    $table->string('status', 20)->default('pending')->index(); // 'success', 'failed', 'invalid_response'
    $table->text('error_message')->nullable();
    $table->timestamps();
});
```

### 1.2 — `add_is_simulation_to_flow_executions`

```php
Schema::table('flow_executions', function (Blueprint $table) {
    $table->boolean('is_simulation')->default(false)->after('status')->index();
});
```

Justificación: queremos auditar simulaciones igual que ejecuciones reales (mismo `flow_execution_steps`), pero filtrarlas en dashboards de producción. El flag permite todo.

---

## Fase 2 — Modelo Eloquent

### 2.1 — `Backend/app/Models/AiGenerationLog.php`

```php
<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiGenerationLog extends Model
{
    protected $table = 'ai_generation_log';

    protected $fillable = [
        'operation', 'flow_id', 'user_id', 'model', 'system_prompt', 'user_prompt',
        'response', 'prompt_tokens', 'completion_tokens', 'total_tokens',
        'latency_ms', 'status', 'error_message',
    ];

    public const OP_GENERATE_FLOW = 'generate_flow';
    public const OP_ITERATE_FLOW = 'iterate_flow';
    public const OP_AI_MESSAGE = 'ai_message';
    public const OP_AI_COLLECT = 'ai_collect';
    public const OP_AI_CLASSIFY = 'ai_classify';

    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_INVALID_RESPONSE = 'invalid_response';
}
```

---

## Fase 3 — Config + Cliente DeepSeek

### 3.1 — `Backend/config/deepseek.php`

```php
<?php

return [
    'api_key' => env('DEEPSEEK_API_KEY'),
    'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
    'default_model' => env('DEEPSEEK_DEFAULT_MODEL', 'deepseek-chat'),
    'timeout' => env('DEEPSEEK_TIMEOUT', 60),
    'max_retries' => env('DEEPSEEK_MAX_RETRIES', 2),
    'temperature' => [
        'flow_generation' => 0.3,    // Determinístico para JSON estructurado
        'ai_message' => 0.7,         // Conversacional
        'ai_classify' => 0.1,        // Muy determinístico
    ],
];
```

Agrega al `.env.example` si existe (o documenta para que el admin lo agregue):

```
DEEPSEEK_API_KEY=sk-...
```

### 3.2 — `Backend/app/Services/Ai/DeepSeekClient.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiGenerationLog;
use App\Services\Ai\Exceptions\DeepSeekUnavailableException;
use App\Services\Ai\Exceptions\DeepSeekInvalidResponseException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DeepSeekClient
{
    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private string $defaultModel,
        private int $timeout,
    ) {}

    public static function fromConfig(): self
    {
        $key = config('deepseek.api_key');
        if (empty($key)) {
            throw new DeepSeekUnavailableException('DEEPSEEK_API_KEY no configurada en .env');
        }
        return new self(
            apiKey: $key,
            baseUrl: rtrim(config('deepseek.base_url'), '/'),
            defaultModel: config('deepseek.default_model'),
            timeout: (int) config('deepseek.timeout', 60),
        );
    }

    /**
     * Hace una llamada chat-completions y devuelve la respuesta de texto.
     *
     * @param array $messages array de mensajes [{role, content}, ...]
     * @param array $options ['temperature' => 0.3, 'model' => 'deepseek-chat', 'response_format' => ['type' => 'json_object']]
     * @return array ['content' => string, 'usage' => array, 'latency_ms' => int]
     */
    public function chat(array $messages, array $options = []): array
    {
        $start = microtime(true);
        $payload = [
            'model' => $options['model'] ?? $this->defaultModel,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? 0.5,
        ];
        if (!empty($options['response_format'])) {
            $payload['response_format'] = $options['response_format'];
        }
        if (!empty($options['max_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_tokens'];
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout($this->timeout)
                ->retry(config('deepseek.max_retries', 2), 1000, function ($e) {
                    return $e instanceof \Illuminate\Http\Client\ConnectionException
                        || ($e instanceof \Illuminate\Http\Client\RequestException
                            && $e->response?->status() >= 500);
                }, throw: false)
                ->post($this->baseUrl . '/chat/completions', $payload);

            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            if ($response->failed()) {
                $body = mb_substr((string) $response->body(), 0, 500);
                Log::error('DeepSeek request failed', ['status' => $response->status(), 'body' => $body]);
                throw new DeepSeekUnavailableException(
                    "DeepSeek respondió error {$response->status()}: {$body}"
                );
            }

            $data = $response->json();
            $content = $data['choices'][0]['message']['content'] ?? null;

            if (empty($content)) {
                throw new DeepSeekInvalidResponseException('Respuesta sin content de DeepSeek');
            }

            return [
                'content' => $content,
                'usage' => $data['usage'] ?? [],
                'latency_ms' => $latencyMs,
                'raw' => $data,
            ];
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            if ($e instanceof DeepSeekUnavailableException || $e instanceof DeepSeekInvalidResponseException) {
                throw $e;
            }
            throw new DeepSeekUnavailableException(
                'DeepSeek error: ' . $e->getMessage(),
                0, $e
            );
        }
    }

    /**
     * Wrapper que parsea JSON y maneja errores de parsing.
     */
    public function chatJson(array $messages, array $options = []): array
    {
        $options['response_format'] = ['type' => 'json_object'];
        $result = $this->chat($messages, $options);

        try {
            $parsed = json_decode($result['content'], true, 512, JSON_THROW_ON_ERROR);
            return [
                'data' => $parsed,
                'usage' => $result['usage'],
                'latency_ms' => $result['latency_ms'],
                'raw_content' => $result['content'],
            ];
        } catch (\JsonException $e) {
            throw new DeepSeekInvalidResponseException(
                'DeepSeek devolvió JSON inválido: ' . $e->getMessage() .
                ' / preview: ' . mb_substr($result['content'], 0, 200)
            );
        }
    }
}
```

### 3.3 — Excepciones

`Backend/app/Services/Ai/Exceptions/DeepSeekUnavailableException.php` y `DeepSeekInvalidResponseException.php` — ambas extienden `\RuntimeException`.

---

## Fase 4 — AI Flow Generator service

### 4.1 — `Backend/app/Services/Ai/AiFlowGeneratorService.php`

Núcleo del feature. Construye el prompt sistema con el catálogo de nodos, llama a DeepSeek, valida y persiste.

```php
<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Flow\Flow;
use App\Models\Flow\FlowNode;
use App\Models\Flow\FlowEdge;
use App\Models\Flow\FlowTrigger;
use App\Models\AiGenerationLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiFlowGeneratorService
{
    public function __construct(
        private DeepSeekClient $deepseek,
    ) {}

    /**
     * Genera un flujo nuevo a partir de una descripción en lenguaje natural.
     *
     * @return array ['flow' => Flow, 'log' => AiGenerationLog]
     */
    public function generate(string $userDescription, ?int $userId = null): array
    {
        $log = AiGenerationLog::create([
            'operation' => AiGenerationLog::OP_GENERATE_FLOW,
            'user_id' => $userId,
            'model' => config('deepseek.default_model'),
            'system_prompt' => $this->buildSystemPrompt(),
            'user_prompt' => $userDescription,
            'status' => 'pending',
        ]);

        try {
            $response = $this->deepseek->chatJson([
                ['role' => 'system', 'content' => $this->buildSystemPrompt()],
                ['role' => 'user', 'content' => $userDescription],
            ], [
                'temperature' => config('deepseek.temperature.flow_generation', 0.3),
                'max_tokens' => 4000,
            ]);

            $log->update([
                'response' => $response['raw_content'],
                'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
                'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
                'total_tokens' => $response['usage']['total_tokens'] ?? null,
                'latency_ms' => $response['latency_ms'],
            ]);

            $flowData = $response['data'];
            $this->validateFlowStructure($flowData);

            $flow = DB::transaction(fn() => $this->persistFlow($flowData, $userId));

            $log->update(['flow_id' => $flow->id, 'status' => AiGenerationLog::STATUS_SUCCESS]);

            return ['flow' => $flow, 'log' => $log];
        } catch (\Throwable $e) {
            $log->update([
                'status' => $e instanceof DeepSeekInvalidResponseException || $e instanceof \JsonException
                    ? AiGenerationLog::STATUS_INVALID_RESPONSE
                    : AiGenerationLog::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Modifica un flujo existente con instrucciones en lenguaje natural.
     */
    public function iterate(Flow $flow, string $instruction, ?int $userId = null): array
    {
        $flow->load(['nodes', 'edges', 'triggers']);
        $currentFlowJson = $this->flowToJson($flow);

        $log = AiGenerationLog::create([
            'operation' => AiGenerationLog::OP_ITERATE_FLOW,
            'flow_id' => $flow->id,
            'user_id' => $userId,
            'model' => config('deepseek.default_model'),
            'system_prompt' => $this->buildIterationPrompt(),
            'user_prompt' => "Flujo actual:\n" . json_encode($currentFlowJson, JSON_PRETTY_PRINT) . "\n\nInstrucción:\n" . $instruction,
            'status' => 'pending',
        ]);

        try {
            $response = $this->deepseek->chatJson([
                ['role' => 'system', 'content' => $this->buildIterationPrompt()],
                ['role' => 'user', 'content' => "Flujo actual:\n" . json_encode($currentFlowJson) . "\n\nModifica este flujo siguiendo esta instrucción:\n" . $instruction],
            ], [
                'temperature' => config('deepseek.temperature.flow_generation', 0.3),
                'max_tokens' => 4000,
            ]);

            $log->update([
                'response' => $response['raw_content'],
                'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
                'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
                'total_tokens' => $response['usage']['total_tokens'] ?? null,
                'latency_ms' => $response['latency_ms'],
            ]);

            $newData = $response['data'];
            $this->validateFlowStructure($newData);

            $updatedFlow = DB::transaction(fn() => $this->updateFlow($flow, $newData));

            $log->update(['status' => AiGenerationLog::STATUS_SUCCESS]);

            return ['flow' => $updatedFlow, 'log' => $log];
        } catch (\Throwable $e) {
            $log->update([
                'status' => $e instanceof DeepSeekInvalidResponseException
                    ? AiGenerationLog::STATUS_INVALID_RESPONSE
                    : AiGenerationLog::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function buildSystemPrompt(): string
    {
        $nodeTypes = $this->getNodeTypesForPrompt();

        return <<<PROMPT
Eres un experto en diseñar flujos conversacionales para WhatsApp en español.
Recibirás una descripción en lenguaje natural y debes devolver UN OBJETO JSON con el flujo completo.

ESTRUCTURA OBLIGATORIA:
{
  "name": "Nombre del flujo (max 120 chars)",
  "description": "Descripción breve",
  "purpose": "general | sales | support | survey",
  "triggers": [
    { "trigger_type": "keyword", "trigger_data": {"keywords": ["..."]}, "priority": 100 }
  ],
  "nodes": [
    {
      "client_id": "node_start",
      "type": "start",
      "label": "Inicio",
      "payload": null,
      "position_x": 100,
      "position_y": 200
    },
    {
      "client_id": "node_2",
      "type": "message",
      "label": "Bienvenida",
      "payload": { "text": "¡Hola! 👋" },
      "position_x": 350,
      "position_y": 200
    }
  ],
  "edges": [
    { "source_node_id": "node_start", "target_node_id": "node_2" }
  ]
}

REGLAS DURAS:
1. SIEMPRE incluir un único nodo "start" como primer paso.
2. Cada nodo debe tener `client_id` único (string).
3. Los edges referencian `client_id` de source y target.
4. Para nodos con varias salidas (condition, interactive_buttons, interactive_list),
   especifica `source_handle` en cada edge según el button id, row id, o "yes"/"no".
5. Distribuye posiciones x/y para que el flujo se vea de izquierda a derecha,
   con 250px entre nodos en x y 150px entre ramas en y.
6. NUNCA inventes tipos de nodo: solo usa los del catálogo abajo.
7. Para nodos Microsip, el bot interactúa con un ERP llamado Microsip.
8. Si el flujo es de venta, identifica al cliente con `microsip_identificar_cliente`
   antes de cotizar precios reales.
9. Devuelve SOLO el JSON, sin explicación previa ni comentarios.

CATÁLOGO DE TIPOS DE NODO DISPONIBLES:
{$nodeTypes}

EJEMPLO DE INTERACCIONES TÍPICAS:
- "saludo y pasar a menú" → start → message ("Hola") → interactive_buttons (Ver catálogo / Hablar con asesor)
- "buscar artículo" → start → microsip_buscar_articulo → microsip_mostrar_articulo → interactive_buttons (Agregar / Buscar otro)
- "cotizar pedido completo" → start → microsip_identificar_cliente → microsip_articulo_picker → microsip_agregar_carrito → interactive_buttons (Seguir / Cerrar) → microsip_show_cart → microsip_crear_pedido
PROMPT;
    }

    private function buildIterationPrompt(): string
    {
        return $this->buildSystemPrompt() . "\n\n" . <<<PROMPT
INSTRUCCIONES ADICIONALES PARA ITERACIÓN:
- Vas a recibir el flujo actual como JSON + una instrucción de cambio.
- Devuelve el flujo COMPLETO modificado, NO solo el delta.
- Conserva los `client_id` existentes cuando sea posible (para que los IDs en BD no se borren).
- Para nodos NUEVOS, usa client_ids tipo "node_new_N".
- Para nodos a ELIMINAR, simplemente no los incluyas en el resultado.
PROMPT;
    }

    private function getNodeTypesForPrompt(): string
    {
        // Aprovecha el catálogo del FlowBuilderController
        $catalog = app(\App\Http\Controllers\Admin\FlowBuilderController::class)
            ->buildNodeCatalogPublic(); // método que vas a hacer público — ver Fase 5

        $lines = [];
        foreach ($catalog as $cat) {
            $lines[] = "\n[{$cat['category']}]";
            foreach ($cat['nodes'] as $n) {
                $payloadHint = $n['defaultPayload']
                    ? ' — campos: ' . implode(', ', array_keys($n['defaultPayload']))
                    : '';
                $lines[] = "  - {$n['type']}: {$n['label']}{$payloadHint}";
            }
        }
        return implode("\n", $lines);
    }

    private function validateFlowStructure(array $data): void
    {
        if (empty($data['nodes']) || !is_array($data['nodes'])) {
            throw new \InvalidArgumentException('Respuesta IA: falta array `nodes`');
        }
        $startCount = collect($data['nodes'])->where('type', 'start')->count();
        if ($startCount !== 1) {
            throw new \InvalidArgumentException("Respuesta IA: debe haber exactamente 1 nodo start, hay {$startCount}");
        }

        $nodeClientIds = collect($data['nodes'])->pluck('client_id')->all();
        $validTypes = collect(app(\App\Http\Controllers\Admin\FlowBuilderController::class)
            ->buildNodeCatalogPublic())
            ->flatMap(fn($c) => collect($c['nodes'])->pluck('type'))
            ->all();

        foreach ($data['nodes'] as $i => $n) {
            if (empty($n['type'])) {
                throw new \InvalidArgumentException("Nodo #{$i}: falta `type`");
            }
            if (!in_array($n['type'], $validTypes, true)) {
                throw new \InvalidArgumentException("Nodo #{$i}: tipo '{$n['type']}' no es válido");
            }
            if (empty($n['client_id'])) {
                throw new \InvalidArgumentException("Nodo #{$i}: falta `client_id`");
            }
        }

        foreach ($data['edges'] ?? [] as $i => $e) {
            if (!in_array($e['source_node_id'] ?? null, $nodeClientIds, true)) {
                throw new \InvalidArgumentException("Edge #{$i}: source `{$e['source_node_id']}` no existe");
            }
            if (!in_array($e['target_node_id'] ?? null, $nodeClientIds, true)) {
                throw new \InvalidArgumentException("Edge #{$i}: target `{$e['target_node_id']}` no existe");
            }
        }
    }

    private function persistFlow(array $data, ?int $userId): Flow
    {
        $flow = Flow::create([
            'name' => mb_substr($data['name'] ?? 'Flujo generado por IA', 0, 120),
            'slug' => $this->generateSlug($data['name'] ?? 'flujo-ia'),
            'description' => $data['description'] ?? null,
            'is_active' => false, // SIEMPRE inactivo al crear con IA — el admin lo activa después
            'purpose' => $data['purpose'] ?? Flow::PURPOSE_GENERAL,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        $clientIdMap = [];
        foreach ($data['nodes'] as $nodeData) {
            $node = FlowNode::create([
                'flow_id' => $flow->id,
                'type' => $nodeData['type'],
                'label' => $nodeData['label'] ?? null,
                'payload' => $nodeData['payload'] ?? null,
                'position_x' => (int) ($nodeData['position_x'] ?? 0),
                'position_y' => (int) ($nodeData['position_y'] ?? 0),
            ]);
            $clientIdMap[$nodeData['client_id']] = $node->id;
        }

        foreach ($data['edges'] ?? [] as $edgeData) {
            FlowEdge::create([
                'flow_id' => $flow->id,
                'source_node_id' => $clientIdMap[$edgeData['source_node_id']],
                'target_node_id' => $clientIdMap[$edgeData['target_node_id']],
                'source_handle' => $edgeData['source_handle'] ?? null,
                'condition_label' => $edgeData['condition_label'] ?? null,
            ]);
        }

        foreach ($data['triggers'] ?? [] as $triggerData) {
            FlowTrigger::create([
                'flow_id' => $flow->id,
                'trigger_type' => $triggerData['trigger_type'] ?? 'keyword',
                'trigger_data' => $triggerData['trigger_data'] ?? null,
                'priority' => $triggerData['priority'] ?? 100,
                'is_active' => false, // SIEMPRE inactivo al crear con IA
            ]);
        }

        return $flow->load(['nodes', 'edges', 'triggers']);
    }

    private function updateFlow(Flow $flow, array $data): Flow
    {
        $flow->update([
            'name' => mb_substr($data['name'] ?? $flow->name, 0, 120),
            'description' => $data['description'] ?? $flow->description,
            'purpose' => $data['purpose'] ?? $flow->purpose,
        ]);

        // Re-syncea nodos y edges — similar al método update del FlowBuilderController
        $existingByClientId = []; // si tenían client_id antes que ya no se mantiene
        $existingNodeIds = $flow->nodes()->pluck('id')->all();
        $keepIds = [];
        $clientIdMap = [];

        foreach ($data['nodes'] as $nodeData) {
            $clientId = $nodeData['client_id'];
            // Si el client_id coincide con un ID real (porque la IA conservó el id como string), updateamos
            if (ctype_digit((string) $clientId) && in_array((int) $clientId, $existingNodeIds, true)) {
                $node = FlowNode::find((int) $clientId);
                $node->update([
                    'type' => $nodeData['type'],
                    'label' => $nodeData['label'] ?? null,
                    'payload' => $nodeData['payload'] ?? null,
                    'position_x' => (int) ($nodeData['position_x'] ?? 0),
                    'position_y' => (int) ($nodeData['position_y'] ?? 0),
                ]);
                $clientIdMap[$clientId] = $node->id;
                $keepIds[] = $node->id;
            } else {
                $node = FlowNode::create([
                    'flow_id' => $flow->id,
                    'type' => $nodeData['type'],
                    'label' => $nodeData['label'] ?? null,
                    'payload' => $nodeData['payload'] ?? null,
                    'position_x' => (int) ($nodeData['position_x'] ?? 0),
                    'position_y' => (int) ($nodeData['position_y'] ?? 0),
                ]);
                $clientIdMap[$clientId] = $node->id;
                $keepIds[] = $node->id;
            }
        }

        FlowNode::whereIn('id', array_diff($existingNodeIds, $keepIds))->delete();
        $flow->edges()->delete();

        foreach ($data['edges'] ?? [] as $edgeData) {
            FlowEdge::create([
                'flow_id' => $flow->id,
                'source_node_id' => $clientIdMap[$edgeData['source_node_id']] ?? null,
                'target_node_id' => $clientIdMap[$edgeData['target_node_id']] ?? null,
                'source_handle' => $edgeData['source_handle'] ?? null,
            ]);
        }

        return $flow->fresh()->load(['nodes', 'edges', 'triggers']);
    }

    private function flowToJson(Flow $flow): array
    {
        return [
            'name' => $flow->name,
            'description' => $flow->description,
            'purpose' => $flow->purpose,
            'nodes' => $flow->nodes->map(fn($n) => [
                'client_id' => (string) $n->id, // usamos ID real como client_id para iteración
                'type' => $n->type,
                'label' => $n->label,
                'payload' => $n->payload,
                'position_x' => $n->position_x,
                'position_y' => $n->position_y,
            ])->all(),
            'edges' => $flow->edges->map(fn($e) => [
                'source_node_id' => (string) $e->source_node_id,
                'target_node_id' => (string) $e->target_node_id,
                'source_handle' => $e->source_handle,
            ])->all(),
        ];
    }

    private function generateSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'flujo-ia-' . time();
        $slug = $base; $i = 1;
        while (Flow::where('slug', $slug)->exists()) {
            $slug = $base . '-' . ++$i;
        }
        return $slug;
    }
}
```

---

## Fase 5 — Actualizar `FlowBuilderController` para exponer catálogo público y endpoints IA

Agrega métodos a `Backend/app/Http/Controllers/Admin/FlowBuilderController.php`:

```php
use App\Services\Ai\AiFlowGeneratorService;
use App\Services\Ai\Exceptions\DeepSeekUnavailableException;
use App\Services\Ai\Exceptions\DeepSeekInvalidResponseException;

/**
 * Convierte el método privado `buildNodeCatalog` en público.
 * No cambies la lógica — solo cambia la visibilidad.
 */
public function buildNodeCatalogPublic(): array
{
    return $this->buildNodeCatalog();
}

/**
 * POST /admin/flow-builder/ai/generate
 * Body: { description: "Describe el flujo..." }
 */
public function aiGenerate(Request $request): JsonResponse
{
    $validated = $request->validate([
        'description' => 'required|string|max:2000|min:10',
    ]);

    try {
        $result = app(AiFlowGeneratorService::class)
            ->generate($validated['description'], optional($request->user())->id);
        return (new FlowResource($result['flow']->load(['nodes', 'edges', 'triggers'])))->response()->setStatusCode(201);
    } catch (DeepSeekUnavailableException $e) {
        return response()->json(['message' => 'Servicio IA no disponible: ' . $e->getMessage()], 503);
    } catch (DeepSeekInvalidResponseException $e) {
        return response()->json(['message' => 'La IA generó una respuesta inválida. Intenta refrasear: ' . $e->getMessage()], 422);
    } catch (\InvalidArgumentException $e) {
        return response()->json(['message' => 'Estructura inválida del flujo generado: ' . $e->getMessage()], 422);
    } catch (\Throwable $e) {
        Log::error('AI generate failed', ['error' => $e->getMessage()]);
        return response()->json(['message' => 'Error inesperado generando flujo'], 500);
    }
}

/**
 * POST /admin/flow-builder/flows/{flow}/ai/iterate
 * Body: { instruction: "Agrega validación de RFC..." }
 */
public function aiIterate(Request $request, Flow $flow): JsonResponse
{
    $validated = $request->validate([
        'instruction' => 'required|string|max:2000|min:5',
    ]);

    try {
        $result = app(AiFlowGeneratorService::class)
            ->iterate($flow, $validated['instruction'], optional($request->user())->id);
        return (new FlowResource($result['flow']))->response();
    } catch (DeepSeekUnavailableException $e) {
        return response()->json(['message' => 'Servicio IA no disponible: ' . $e->getMessage()], 503);
    } catch (DeepSeekInvalidResponseException $e) {
        return response()->json(['message' => 'La IA generó una respuesta inválida: ' . $e->getMessage()], 422);
    } catch (\InvalidArgumentException $e) {
        return response()->json(['message' => 'Estructura inválida: ' . $e->getMessage()], 422);
    } catch (\Throwable $e) {
        Log::error('AI iterate failed', ['flow_id' => $flow->id, 'error' => $e->getMessage()]);
        return response()->json(['message' => 'Error inesperado'], 500);
    }
}
```

Agrega rutas en `RoutesFlowBuilder.php`:

```php
Route::post('/ai/generate', [FlowBuilderController::class, 'aiGenerate']);
Route::post('/flows/{flow}/ai/iterate', [FlowBuilderController::class, 'aiIterate']);
```

---

## Fase 6 — Simulador backend

### 6.1 — `Backend/app/Services/Flow/FlowSimulationService.php`

Encapsula la lógica del simulador. Crea ejecuciones marcadas `is_simulation=true`, usa un driver virtual.

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Contact;
use App\Models\Flow\Flow;
use App\Models\Flow\FlowExecution;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\Drivers\SimulationDriver;
use Illuminate\Support\Str;

class FlowSimulationService
{
    public function __construct(
        private FlowExecutor $executor,
        private ChannelDriverRegistry $drivers,
    ) {}

    /**
     * Inicia una simulación. Devuelve el FlowExecution y todos los pasos hasta
     * el primer punto de espera de input.
     */
    public function start(Flow $flow, array $options = []): array
    {
        // Asegurar que el driver de simulación está registrado
        if (!$this->drivers->has('simulation')) {
            $this->drivers->register(new SimulationDriver());
        }

        // Asegurar contacto virtual
        $simulationContact = $this->getOrCreateSimulationContact();

        // Crear ejecución con is_simulation=true y canal=simulation
        $execution = $this->executor->start($flow->id, $simulationContact, 'simulation');
        $execution->update(['is_simulation' => true, 'context' => array_merge(
            $execution->context ?? [],
            ['simulation_mode' => $options['microsip_mode'] ?? 'mock'],
        )]);

        return $this->buildSnapshot($execution->fresh());
    }

    /**
     * Continúa una simulación con input del usuario simulado.
     */
    public function continueWith(int $executionId, array $rawInput): array
    {
        $execution = FlowExecution::where('is_simulation', true)->findOrFail($executionId);
        $userInput = $this->buildUserInputFromSimulation($rawInput);

        $this->executor->continueWith($execution, $userInput);

        return $this->buildSnapshot($execution->fresh());
    }

    /**
     * Reinicia la simulación: borra ejecución y pasos, comienza de nuevo.
     */
    public function reset(int $executionId): void
    {
        $execution = FlowExecution::where('is_simulation', true)->find($executionId);
        if ($execution) {
            $execution->steps()->delete();
            $execution->delete();
        }
    }

    private function buildSnapshot(FlowExecution $execution): array
    {
        $execution->load(['steps' => fn($q) => $q->orderBy('created_at')]);
        $driver = $this->drivers->get('simulation');

        return [
            'execution_id' => $execution->id,
            'status' => $execution->status,
            'current_node_id' => $execution->current_node_id,
            'context' => $execution->context ?? [],
            'cart' => $execution->cart ?? [],
            'messages' => $driver instanceof SimulationDriver
                ? $driver->getSentMessages($execution->id)
                : [],
            'steps' => $execution->steps->map(fn($s) => [
                'id' => $s->id,
                'node_id' => $s->node_id,
                'node_type' => $s->node_type,
                'action' => $s->action,
                'data' => $s->data,
                'at' => $s->created_at?->toIso8601String(),
            ])->all(),
        ];
    }

    private function buildUserInputFromSimulation(array $raw): UserInput
    {
        // El frontend envía un payload similar al de WhatsApp Cloud
        return app(FlowInputInterpreter::class)->fromWhatsapp($raw);
    }

    private function getOrCreateSimulationContact(): Contact
    {
        $phone = 'sim_' . Str::random(10);
        return Contact::create([
            'name' => 'Simulación',
            'phone' => $phone,
            // Otros campos requeridos según la tabla — adapta según schema real
        ]);
    }
}
```

### 6.2 — `Backend/app/Services/Flow/Drivers/SimulationDriver.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\Drivers;

use App\Models\Contact;
use App\Services\Flow\Contracts\ChannelDriver;
use App\Services\Flow\DTOs\MessageEnvelope;
use Illuminate\Support\Str;

/**
 * Driver virtual para el simulador. NO envía mensajes reales.
 * Guarda en memoria los mensajes enviados por ejecución para que el frontend los lea.
 */
class SimulationDriver implements ChannelDriver
{
    /** @var array<int, array> Mensajes enviados por execution_id */
    private array $messagesByExecution = [];

    public function name(): string { return 'simulation'; }

    public function supports(string $envelopeType): bool { return true; }

    public function send(Contact $contact, MessageEnvelope $envelope): string
    {
        // No tenemos execution_id directo aquí; el handler debe poner el contexto
        // a través del current execution. Para simplificar, guardamos por contact_id.
        $msgId = 'sim_' . Str::uuid();

        $contactId = $contact->id;
        if (!isset($this->messagesByExecution[$contactId])) {
            $this->messagesByExecution[$contactId] = [];
        }
        $this->messagesByExecution[$contactId][] = [
            'id' => $msgId,
            'type' => $envelope->type,
            'text' => $envelope->text,
            'media_url' => $envelope->mediaUrl,
            'caption' => $envelope->caption,
            'header' => $envelope->header,
            'footer' => $envelope->footer,
            'buttons' => $envelope->buttons,
            'list_sections' => $envelope->listSections,
            'sent_at' => now()->toIso8601String(),
        ];

        return $msgId;
    }

    public function getSentMessages(int $executionId): array
    {
        // Como el driver es singleton, esto se mantiene durante el request.
        // Para multi-request, mejor persistir mensajes en flow_execution_steps con action=sent
        // y leerlos de ahí. Ver Fase 6.3.
        $execution = \App\Models\Flow\FlowExecution::find($executionId);
        if (!$execution) return [];

        // Mejor: leer del log de steps (más confiable porque persiste)
        return $execution->steps()
            ->where('action', 'sent')
            ->orderBy('created_at')
            ->get()
            ->map(fn($s) => $s->data['envelope'] ?? null)
            ->filter()
            ->values()
            ->all();
    }
}
```

### 6.3 — `FlowExecutionTracker` — asegurar que `recordSent` guarda el envelope serializado

Revisa `FlowExecutionTracker::recordSent()`. Debe guardar el envelope completo en `data` para que el simulador (y auditoría) puedan reconstruirlo:

```php
public function recordSent(FlowExecution $execution, FlowNode $node, MessageEnvelope $envelope, string $channelMessageId): FlowExecutionStep
{
    return FlowExecutionStep::create([
        'flow_execution_id' => $execution->id,
        'node_id' => $node->id,
        'node_type' => $node->type,
        'action' => FlowExecutionStep::ACTION_SENT,
        'data' => [
            'envelope' => [
                'type' => $envelope->type,
                'text' => $envelope->text,
                'media_url' => $envelope->mediaUrl,
                'caption' => $envelope->caption,
                'header' => $envelope->header,
                'footer' => $envelope->footer,
                'buttons' => $envelope->buttons,
                'list_sections' => $envelope->listSections,
            ],
            'channel_message_id' => $channelMessageId,
        ],
        'created_at' => now(),
    ]);
}
```

(Si ya lo hace, no cambies nada. Solo verifica.)

---

## Fase 7 — Mocks para nodos Microsip en simulación

El simulador necesita que los handlers Microsip respondan con datos falsos cuando `execution.context.simulation_mode === 'mock'`.

**Estrategia:** crear `MicrosipMockHandler` que reemplaza al handler real cuando es simulación. Como Prompt 5 (handlers reales) aún no existe, esto es un placeholder funcional.

### 7.1 — `Backend/app/Services/Flow/Handlers/Microsip/MicrosipMockHandler.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\Contracts\NodeHandler;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\FlowExecutionTracker;
use App\Services\Flow\Handlers\BaseNodeHandler;

class MicrosipMockHandler extends BaseNodeHandler
{
    public function __construct(
        ChannelDriverRegistry $drivers,
        FlowExecutionTracker $tracker,
        private string $nodeType,
    ) {
        parent::__construct($drivers, $tracker);
    }

    public function type(): string { return $this->nodeType; }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $driver = $this->drivers->get($execution->channel);

        $envelope = $this->buildMockEnvelope($node);
        if ($envelope) {
            $messageId = $driver->send($execution->contact, $envelope);
            $this->tracker->recordSent($execution, $node, $envelope, $messageId);
        }

        // Por tipo: actualizar contexto con datos mock
        $contextPatch = $this->buildContextPatch($node);
        $cartPatch = $this->buildCartPatch($node, $execution);

        return HandlerResult::advance(null, array_merge($contextPatch, [], $cartPatch ? ['__cart_patch' => true] : []));
    }

    private function buildMockEnvelope(FlowNode $node): ?MessageEnvelope
    {
        return match($node->type) {
            'microsip_articulo_picker' => MessageEnvelope::list(
                '[MOCK] Te muestro el catálogo:',
                [['title' => 'Ferretería', 'rows' => [
                    ['id' => 'art:1', 'title' => 'Tornillo M8x40', 'description' => '$6.80 c/u'],
                    ['id' => 'art:2', 'title' => 'Tornillo M8x60', 'description' => '$8.90 c/u'],
                ]]],
                'Ver opciones'
            ),
            'microsip_mostrar_articulo' => MessageEnvelope::text('[MOCK] Tornillo M8x40 — $6.80 — Stock: 1200 piezas'),
            'microsip_agregar_carrito' => MessageEnvelope::text('[MOCK] Agregado al carrito ✓'),
            'microsip_show_cart' => MessageEnvelope::text('[MOCK] Carrito:\n• 5x Tornillo M8x40 — $34.00\n• 2x Tornillo M8x60 — $17.80\nTotal: $51.80'),
            'microsip_identificar_cliente' => MessageEnvelope::text('[MOCK] Cliente identificado: Construcciones FNT'),
            'microsip_consulta_saldo' => MessageEnvelope::text('[MOCK] Saldo: $0.00 | Crédito disponible: $50,000.00'),
            'microsip_check_stock' => MessageEnvelope::text('[MOCK] Stock disponible: 1200 piezas en Almacén Centro'),
            'microsip_crear_pedido' => MessageEnvelope::text('[MOCK] Pedido creado con folio P-2026-MOCK-001'),
            'microsip_crear_remision' => MessageEnvelope::text('[MOCK] Remisión creada con folio R-2026-MOCK-001'),
            'microsip_crear_factura' => MessageEnvelope::text('[MOCK] Factura creada con folio F-2026-MOCK-001'),
            'microsip_venta_mostrador' => MessageEnvelope::text('[MOCK] Venta mostrador registrada: VM-2026-MOCK-001'),
            'microsip_buscar_articulo' => MessageEnvelope::text('[MOCK] ¿Qué artículo buscas? (modo mock)'),
            default => null,
        };
    }

    private function buildContextPatch(FlowNode $node): array
    {
        return match($node->type) {
            'microsip_identificar_cliente' => ['cliente_id' => 9999, 'nombre_cliente' => 'Construcciones FNT (MOCK)'],
            'microsip_articulo_picker' => ['articulo_id' => 1],
            'microsip_crear_pedido' => ['folio_creado' => 'P-2026-MOCK-001'],
            'microsip_crear_remision' => ['folio_creado' => 'R-2026-MOCK-001'],
            'microsip_crear_factura' => ['folio_creado' => 'F-2026-MOCK-001'],
            default => [],
        };
    }

    private function buildCartPatch(FlowNode $node, FlowExecution $execution): bool
    {
        if ($node->type === 'microsip_agregar_carrito') {
            $cart = $execution->cart ?? ['items' => [], 'total' => 0];
            $cart['items'][] = ['articulo_id' => 1, 'nombre' => 'Tornillo M8x40 MOCK', 'cantidad' => 1, 'precio' => 6.80];
            $cart['total'] = array_sum(array_column($cart['items'], 'precio'));
            $execution->update(['cart' => $cart]);
            return true;
        }
        return false;
    }
}
```

### 7.2 — Registrar mock handlers en el provider

En `FlowMakerServiceProvider::boot()`, después de registrar los handlers reales del core, agregar los mocks para los 12 tipos Microsip (que aún no tienen handler real):

```php
$microsipTypes = [
    'microsip_articulo_picker', 'microsip_buscar_articulo', 'microsip_mostrar_articulo',
    'microsip_agregar_carrito', 'microsip_show_cart', 'microsip_identificar_cliente',
    'microsip_consulta_saldo', 'microsip_check_stock', 'microsip_crear_pedido',
    'microsip_crear_remision', 'microsip_crear_factura', 'microsip_venta_mostrador',
];

foreach ($microsipTypes as $type) {
    if (!$integration->hasHandler($type)) {
        $integration->registerHandler(new MicrosipMockHandler(
            $this->app->make(ChannelDriverRegistry::class),
            $this->app->make(FlowExecutionTracker::class),
            $type
        ));
    }
}
```

> **Cuando llegue Prompt 5 (handlers Microsip reales)**, esos handlers se registran ANTES del bloque mock — y `hasHandler($type)` será true, así que el mock no sobreescribirá. El mock queda como fallback para simulación cuando `is_simulation=true` AND el handler real falla, pero esto es opcional. La forma simple: cuando lleguen los reales, eliminamos el bloque de registro de mocks.

### 7.3 — Manejar los handlers IA stub

Los 4 handlers IA (`ai_message`, `ai_collect`, `ai_classify`) y `survey` lanzan excepción hoy. Para que el simulador no truene cuando llegue uno:

Opción simple: en el simulador, antes de invocar `executor`, verificar que los nodos del flow son compatibles. Si hay nodos `ai_*` y no hay key DeepSeek, devolver mock.

Mejor opción: crear `MockAiHandler` análogo al de Microsip que responde con texto fijo `[MOCK IA] Respuesta de ejemplo`. Lo dejamos para un mini-prompt si se necesita — por ahora documentar como limitación.

---

## Fase 8 — Endpoints del simulador

Agregar a `FlowBuilderController.php`:

```php
use App\Services\Flow\FlowSimulationService;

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
        'input' => 'required|array', // raw del frontend
    ]);
    $snapshot = app(FlowSimulationService::class)
        ->continueWith($validated['execution_id'], $validated['input']);
    return response()->json(['data' => $snapshot]);
}

public function simulationReset(Request $request): JsonResponse
{
    $validated = $request->validate(['execution_id' => 'required|integer']);
    app(FlowSimulationService::class)->reset($validated['execution_id']);
    return response()->json(['message' => 'Simulación reiniciada']);
}
```

Rutas:

```php
Route::post('/flows/{flow}/simulation/start', [FlowBuilderController::class, 'simulationStart']);
Route::post('/simulation/step', [FlowBuilderController::class, 'simulationStep']);
Route::post('/simulation/reset', [FlowBuilderController::class, 'simulationReset']);
```

---

## Fase 9 — Frontend

### 9.1 — `FlowBuilderService.js` agregar métodos

```javascript
// AI
aiGenerate(description) { return axios.post(`${BASE}/ai/generate`, { description }); },
aiIterate(flowId, instruction) { return axios.post(`${BASE}/flows/${flowId}/ai/iterate`, { instruction }); },

// Simulator
simulationStart(flowId, options = {}) { return axios.post(`${BASE}/flows/${flowId}/simulation/start`, options); },
simulationStep(executionId, input) { return axios.post(`${BASE}/simulation/step`, { execution_id: executionId, input }); },
simulationReset(executionId) { return axios.post(`${BASE}/simulation/reset`, { execution_id: executionId }); },
```

### 9.2 — Diálogo AI Generate en `FlowsList.vue`

Agregar botón en el header de la lista:

```vue
<v-btn color="purple-darken-2" prepend-icon="mdi-creation" @click="aiDialog.open = true">
  Generar con IA
</v-btn>
```

Diálogo:

```vue
<v-dialog v-model="aiDialog.open" max-width="700" persistent>
  <v-card>
    <v-card-title class="d-flex align-center">
      <v-icon icon="mdi-creation" color="purple-darken-2" class="mr-2" />
      Generar flujo con IA
    </v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">
        Describe en lenguaje natural el flujo que quieres. La IA generará la estructura inicial
        (nodos, conexiones y triggers). Puedes ajustarla después en el editor.
      </p>
      <v-textarea v-model="aiDialog.description"
                  label="¿Qué flujo quieres crear?"
                  placeholder="Cuando un cliente escriba 'precio', el bot le pregunta qué artículo busca,
muestra el resultado y le pregunta si quiere agregar al carrito o seguir buscando.
Si quiere comprar, pedirle RFC primero."
                  rows="8" auto-grow
                  density="compact" variant="outlined"
                  :disabled="aiDialog.loading"
                  hint="Tip: sé específico sobre qué información pides y cuándo el bot debe pasar a humano"
                  persistent-hint />

      <v-alert v-if="aiDialog.error" type="error" variant="tonal" class="mt-3" closable>
        {{ aiDialog.error }}
      </v-alert>
    </v-card-text>
    <v-card-actions>
      <v-spacer />
      <v-btn variant="text" :disabled="aiDialog.loading" @click="aiDialog.open = false">Cancelar</v-btn>
      <v-btn color="purple-darken-2" :loading="aiDialog.loading" prepend-icon="mdi-creation"
             :disabled="!aiDialog.description || aiDialog.description.length < 10"
             @click="generateAi">
        Generar
      </v-btn>
    </v-card-actions>
  </v-card>
</v-dialog>
```

```javascript
const aiDialog = reactive({ open: false, description: '', loading: false, error: null });

async function generateAi() {
    aiDialog.loading = true;
    aiDialog.error = null;
    try {
        const { data } = await FlowBuilderService.aiGenerate(aiDialog.description);
        const flowId = data.data.id;
        aiDialog.open = false;
        aiDialog.description = '';
        // Redirigir al editor del nuevo flujo
        router.push({ name: 'admin-flow-builder-editor', params: { id: flowId } });
    } catch (e) {
        aiDialog.error = e.response?.data?.message || 'Error al generar flujo';
    } finally {
        aiDialog.loading = false;
    }
}
```

### 9.3 — Botón "Mejorar con IA" en `FlowEditor.vue` toolbar

Agregar al `FlowEditorToolbar.vue`:

```vue
<v-btn variant="tonal" color="purple-darken-2" prepend-icon="mdi-creation"
       @click="$emit('open-ai-iterate')">
  Mejorar con IA
</v-btn>
```

Y en `FlowEditor.vue`, manejar el evento abriendo un diálogo igual al de generate pero con prompt distinto: "¿Qué cambio quieres hacer?". Al guardar, llama a `simulationIterate` y refresca el store del editor con el flow actualizado.

### 9.4 — Panel del simulador en `FlowEditor.vue`

Agregar botón "Probar flujo" en toolbar y panel lateral expandible:

```vue
<template>
  <div class="flow-editor-root">
    <FlowEditorToolbar
      @save="onSave" @back="onBack"
      @open-simulator="simulatorOpen = !simulatorOpen"
      @open-ai-iterate="aiIterateDialog.open = true" />

    <div class="flow-editor-body">
      <NodesPalette class="palette" />
      <FlowCanvas class="canvas" @node-dropped="onNodeDropped"
                  @node-selected="onNodeSelected" @canvas-clicked="onCanvasClicked" />
      <NodePropertiesPanel class="properties" :node="store.selectedNode" />
      <SimulatorPanel v-if="simulatorOpen" class="simulator" @close="simulatorOpen = false" />
    </div>

    <!-- diálogos de iterate, snackbars, etc. -->
  </div>
</template>
```

CSS para el simulator:
```css
.simulator { width: 380px; min-width: 380px; border-left: 1px solid #e5e7eb; }
```

### 9.5 — `Frontend/src/components/FlowBuilder/simulator/SimulatorPanel.vue`

Componente con tres tabs: Chat, Estado, Logs.

```vue
<template>
  <div class="simulator-panel d-flex flex-column">
    <div class="pa-2" style="border-bottom:1px solid #e5e7eb;">
      <div class="d-flex align-center">
        <v-icon icon="mdi-play-circle" color="success" class="mr-2" />
        <span class="font-weight-medium">Simulador</span>
        <v-spacer />
        <v-btn icon="mdi-close" size="small" variant="text" @click="$emit('close')" />
      </div>
      <div class="d-flex ga-1 mt-2">
        <v-btn size="x-small" variant="tonal" :color="sim.executionId ? 'warning' : 'success'"
               :prepend-icon="sim.executionId ? 'mdi-restart' : 'mdi-play'"
               :loading="sim.loading"
               @click="sim.executionId ? reset() : start()">
          {{ sim.executionId ? 'Reiniciar' : 'Iniciar' }}
        </v-btn>
        <v-btn-toggle v-if="!sim.executionId" v-model="microsipMode"
                      density="compact" variant="outlined" mandatory>
          <v-btn size="x-small" value="mock">Mock</v-btn>
          <v-btn size="x-small" value="real">Real</v-btn>
        </v-btn-toggle>
      </div>
    </div>

    <v-tabs v-model="activeTab" density="compact" grow>
      <v-tab value="chat">Chat</v-tab>
      <v-tab value="state">Estado</v-tab>
      <v-tab value="logs">Logs</v-tab>
    </v-tabs>

    <v-window v-model="activeTab" class="flex-grow-1 overflow-auto">
      <v-window-item value="chat">
        <SimulatorChatTab :snapshot="sim.snapshot" :on-send="sendInput" :disabled="!sim.executionId || sim.loading" />
      </v-window-item>
      <v-window-item value="state">
        <SimulatorStateTab :snapshot="sim.snapshot" />
      </v-window-item>
      <v-window-item value="logs">
        <SimulatorLogsTab :snapshot="sim.snapshot" />
      </v-window-item>
    </v-window>
  </div>
</template>

<script setup>
import { ref, reactive } from 'vue';
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore';
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService';
import SimulatorChatTab from './SimulatorChatTab.vue';
import SimulatorStateTab from './SimulatorStateTab.vue';
import SimulatorLogsTab from './SimulatorLogsTab.vue';

defineEmits(['close']);
const store = useFlowBuilderStore();

const activeTab = ref('chat');
const microsipMode = ref('mock');
const sim = reactive({ executionId: null, snapshot: null, loading: false });

async function start() {
    if (!store.currentFlow?.id) return;
    if (store.isDirty) {
        if (!confirm('Tienes cambios sin guardar. Guarda antes de probar.')) return;
        return;
    }
    sim.loading = true;
    try {
        const { data } = await FlowBuilderService.simulationStart(store.currentFlow.id, { microsip_mode: microsipMode.value });
        sim.snapshot = data.data;
        sim.executionId = data.data.execution_id;
    } catch (e) {
        alert('Error al iniciar simulación: ' + (e.response?.data?.message || e.message));
    } finally {
        sim.loading = false;
    }
}

async function reset() {
    if (!sim.executionId) return;
    sim.loading = true;
    try {
        await FlowBuilderService.simulationReset(sim.executionId);
        sim.snapshot = null;
        sim.executionId = null;
    } finally { sim.loading = false; }
}

async function sendInput(input) {
    sim.loading = true;
    try {
        const { data } = await FlowBuilderService.simulationStep(sim.executionId, input);
        sim.snapshot = data.data;
    } catch (e) {
        alert('Error: ' + (e.response?.data?.message || e.message));
    } finally { sim.loading = false; }
}
</script>

<style scoped>
.simulator-panel { height: 100%; background: #fafafa; }
</style>
```

### 9.6 — Tabs del simulador

**`SimulatorChatTab.vue`** — chat tipo WhatsApp con burbujas. Recibe `snapshot.messages` y los pinta. Renderea botones/listas clickeables. Tiene input al fondo para escribir respuestas. Cuando el usuario hace click en un botón, llama `onSend({ type: 'interactive', interactive: { type: 'button_reply', button_reply: { id, title } } })`. Si escribe texto: `onSend({ type: 'text', text: { body: 'mensaje' } })`.

**`SimulatorStateTab.vue`** — muestra `snapshot.status`, `snapshot.current_node_id`, `snapshot.context` (key-value table), `snapshot.cart` (lista de items + total).

**`SimulatorLogsTab.vue`** — tabla cronológica de `snapshot.steps` con columnas: timestamp, node_type, action, summary (truncado).

Implementa los 3 siguiendo el patrón típico de Vuetify (v-list, v-data-table, v-card).

---

## Fase 10 — Verificación

### Backend

```bash
cd Backend
php artisan migrate
php artisan route:list | grep -E "flow-builder|ai/|simulation"
# Esperado: rutas para ai/generate, ai/iterate, simulation/start, simulation/step, simulation/reset
```

### Frontend

1. `npm run dev`
2. Configura `DEEPSEEK_API_KEY` en `Backend/.env`
3. **Probar AI generator:**
   - Ir a `/admin/flow-builder`
   - Click "Generar con IA"
   - Pegar: "Cuando un cliente escriba 'hola', saludarlo, preguntar si quiere ver catálogo o hablar con asesor. Si elige catálogo, mostrar el selector de artículos."
   - Click Generar
   - Esperar 10-30 segundos
   - Verificar que se crea un flow y redirige al editor con la estructura generada
4. **Probar simulador:**
   - Abrir un flow existente
   - Click "Probar flujo"
   - Panel lateral abre
   - Click "Iniciar"
   - Ver que el primer mensaje del flow aparece en el chat
   - Si hay botones, clickear uno
   - Ver que el flow avanza
   - Tab "Estado": confirmar que `context` y `cart` se actualizan
   - Tab "Logs": ver el log cronológico
5. **Probar edición iterativa:**
   - En el editor, click "Mejorar con IA"
   - Pegar: "Después del saludo, pide nombre del cliente antes de mostrar el menú"
   - Generar
   - Ver que el flow se actualiza con un nodo `wait_input` agregado

### Auditoría

```bash
cd Backend && php artisan tinker
```

```php
\App\Models\AiGenerationLog::latest()->take(5)->get(['operation', 'status', 'total_tokens', 'latency_ms']);
```

Debe mostrar los registros de las pruebas.

---

## Salida final esperada

```
✅ Prompt 8 completado

Backend:
- Migración ai_generation_log + columna is_simulation
- Modelo AiGenerationLog
- DeepSeekClient + excepciones
- AiFlowGeneratorService (generate + iterate)
- FlowSimulationService + SimulationDriver + MicrosipMockHandler
- 5 endpoints nuevos en FlowBuilderController
- config/deepseek.php

Frontend:
- 4 métodos nuevos en FlowBuilderService
- Diálogo "Generar con IA" en FlowsList.vue
- Diálogo "Mejorar con IA" en FlowEditor.vue
- Panel SimulatorPanel.vue + 3 tabs (Chat, State, Logs)
- Botón "Probar flujo" en toolbar del editor

Verificación:
- AI generate produce flow válido y persiste: ✓/✗
- AI iterate modifica flow existente: ✓/✗
- Simulador inicia y avanza con texto: ✓/✗
- Simulador maneja botones clickeables: ✓/✗
- Simulador con nodos Microsip mockeados muestra [MOCK] prefix: ✓/✗
- ai_generation_log registra todas las llamadas: ✓/✗

Hallazgos: [...]

Pendientes:
- Prompt 5: handlers Microsip reales (cuando puente esté arriba)
- Prompt 9: widget web chat embebido
- Mocks de nodos IA (ai_message/collect/classify) si se requiere probar flows con esos nodos sin DeepSeek
```
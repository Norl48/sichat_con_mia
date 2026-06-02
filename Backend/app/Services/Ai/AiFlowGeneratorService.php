<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Http\Controllers\Admin\FlowBuilderController;
use App\Models\AiGenerationLog;
use App\Models\Flow\Flow;
use App\Models\Flow\FlowEdge;
use App\Models\Flow\FlowNode;
use App\Models\Flow\FlowTrigger;
use App\Services\Ai\Exceptions\DeepSeekInvalidResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AiFlowGeneratorService
{
    public function __construct(
        private DeepSeekClient $deepseek,
    ) {}

    /**
     * @return array{flow: Flow, log: AiGenerationLog}
     */
    public function generate(string $userDescription, ?int $userId = null): array
    {
        $systemPrompt = $this->buildSystemPrompt();
        $log = AiGenerationLog::create([
            'operation' => AiGenerationLog::OP_GENERATE_FLOW,
            'user_id' => $userId,
            'model' => config('deepseek.default_model'),
            'system_prompt' => $systemPrompt,
            'user_prompt' => $userDescription,
            'status' => AiGenerationLog::STATUS_PENDING,
        ]);

        try {
            $response = $this->deepseek->chatJson([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userDescription],
            ], [
                'temperature' => config('deepseek.temperature.flow_generation', 0.3),
                'max_tokens' => 4000,
            ]);

            $this->updateLogWithResponse($log, $response);
            $this->validateFlowStructure($response['data']);

            $flow = DB::transaction(fn () => $this->persistFlow($response['data'], $userId));
            $log->update(['flow_id' => $flow->id, 'status' => AiGenerationLog::STATUS_SUCCESS]);

            return ['flow' => $flow, 'log' => $log];
        } catch (\Throwable $exception) {
            $log->update([
                'status' => $exception instanceof DeepSeekInvalidResponseException
                    ? AiGenerationLog::STATUS_INVALID_RESPONSE
                    : AiGenerationLog::STATUS_FAILED,
                'error_message' => $exception->getMessage(),
            ]);
            throw $exception;
        }
    }

    /**
     * @return array{flow: Flow, log: AiGenerationLog}
     */
    public function iterate(Flow $flow, string $instruction, ?int $userId = null): array
    {
        $flow->load(['nodes', 'edges', 'triggers']);
        $currentFlowJson = $this->flowToJson($flow);
        $systemPrompt = $this->buildIterationPrompt();
        $userPrompt = "Flujo actual:\n"
            . json_encode($currentFlowJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            . "\n\nInstruccion:\n"
            . $instruction;

        $log = AiGenerationLog::create([
            'operation' => AiGenerationLog::OP_ITERATE_FLOW,
            'flow_id' => $flow->id,
            'user_id' => $userId,
            'model' => config('deepseek.default_model'),
            'system_prompt' => $systemPrompt,
            'user_prompt' => $userPrompt,
            'status' => AiGenerationLog::STATUS_PENDING,
        ]);

        try {
            $response = $this->deepseek->chatJson([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ], [
                'temperature' => config('deepseek.temperature.flow_generation', 0.3),
                'max_tokens' => 4000,
            ]);

            $this->updateLogWithResponse($log, $response);
            $this->validateFlowStructure($response['data']);

            $updatedFlow = DB::transaction(fn () => $this->updateFlow($flow, $response['data']));
            $log->update(['status' => AiGenerationLog::STATUS_SUCCESS]);

            return ['flow' => $updatedFlow, 'log' => $log];
        } catch (\Throwable $exception) {
            $log->update([
                'status' => $exception instanceof DeepSeekInvalidResponseException
                    ? AiGenerationLog::STATUS_INVALID_RESPONSE
                    : AiGenerationLog::STATUS_FAILED,
                'error_message' => $exception->getMessage(),
            ]);
            throw $exception;
        }
    }

    private function buildSystemPrompt(): string
    {
        $nodeTypes = $this->getNodeTypesForPrompt();

        return <<<PROMPT
Eres un experto en disenar flujos conversacionales para WhatsApp en espanol.
Recibiras una descripcion en lenguaje natural y debes devolver un unico objeto JSON con el flujo completo.

Estructura obligatoria:
{
  "name": "Nombre del flujo",
  "description": "Descripcion breve",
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
    }
  ],
  "edges": [
    { "source_node_id": "node_start", "target_node_id": "node_2" }
  ]
}

Reglas:
1. Siempre incluye exactamente un nodo start.
2. Cada nodo debe tener client_id unico.
3. Los edges referencian client_id de source y target.
4. Para condition, interactive_buttons e interactive_list usa source_handle.
5. Distribuye posiciones de izquierda a derecha.
6. Usa solo tipos del catalogo.
7. Si el flujo es de venta, identifica al cliente antes de cotizar precios reales.
8. Devuelve solo JSON, sin explicaciones ni comentarios.

Catalogo de tipos disponibles:
{$nodeTypes}
PROMPT;
    }

    private function buildIterationPrompt(): string
    {
        return $this->buildSystemPrompt() . "\n\n"
            . "Instrucciones de iteracion:\n"
            . "- Recibiras el flujo actual como JSON y una instruccion de cambio.\n"
            . "- Devuelve el flujo completo modificado, no solo el delta.\n"
            . "- Conserva los client_id existentes cuando sea posible.\n"
            . "- Para nodos nuevos usa client_id tipo node_new_N.\n";
    }

    private function getNodeTypesForPrompt(): string
    {
        $catalog = app(FlowBuilderController::class)->buildNodeCatalogPublic();
        $lines = [];

        foreach ($catalog as $category) {
            $lines[] = "\n[{$category['category']}]";
            foreach ($category['nodes'] as $node) {
                $payloadHint = !empty($node['defaultPayload']) && is_array($node['defaultPayload'])
                    ? ' - campos: ' . implode(', ', array_keys($node['defaultPayload']))
                    : '';
                $lines[] = "  - {$node['type']}: {$node['label']}{$payloadHint}";
            }
        }

        return implode("\n", $lines);
    }

    private function validateFlowStructure(array $data): void
    {
        if (empty($data['nodes']) || !is_array($data['nodes'])) {
            throw new InvalidArgumentException('Respuesta IA: falta array nodes');
        }

        $nodes = collect($data['nodes']);
        $startCount = $nodes->where('type', FlowNode::TYPE_START)->count();
        if ($startCount !== 1) {
            throw new InvalidArgumentException("Respuesta IA: debe haber exactamente 1 nodo start, hay {$startCount}");
        }

        $nodeClientIds = $nodes->pluck('client_id')->all();
        if (count($nodeClientIds) !== count(array_unique($nodeClientIds))) {
            throw new InvalidArgumentException('Respuesta IA: hay client_id duplicados');
        }

        $validTypes = collect(app(FlowBuilderController::class)->buildNodeCatalogPublic())
            ->flatMap(fn ($category) => collect($category['nodes'])->pluck('type'))
            ->all();

        foreach ($data['nodes'] as $index => $node) {
            if (empty($node['client_id'])) {
                throw new InvalidArgumentException("Nodo #{$index}: falta client_id");
            }
            if (empty($node['type']) || !in_array($node['type'], $validTypes, true)) {
                throw new InvalidArgumentException("Nodo #{$index}: tipo invalido");
            }
        }

        foreach ($data['edges'] ?? [] as $index => $edge) {
            if (!in_array($edge['source_node_id'] ?? null, $nodeClientIds, true)) {
                throw new InvalidArgumentException("Edge #{$index}: source no existe");
            }
            if (!in_array($edge['target_node_id'] ?? null, $nodeClientIds, true)) {
                throw new InvalidArgumentException("Edge #{$index}: target no existe");
            }
        }
    }

    private function persistFlow(array $data, ?int $userId): Flow
    {
        $flow = Flow::create([
            'name' => mb_substr((string) ($data['name'] ?? 'Flujo generado por IA'), 0, 120),
            'slug' => $this->generateSlug((string) ($data['name'] ?? 'flujo-ia')),
            'description' => $data['description'] ?? null,
            'is_active' => false,
            'purpose' => $data['purpose'] ?? Flow::PURPOSE_GENERAL,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        $clientIdMap = $this->persistNodes($flow, $data['nodes']);
        $this->persistEdges($flow, $data['edges'] ?? [], $clientIdMap);
        $this->persistTriggers($flow, $data['triggers'] ?? []);

        return $flow->load(['nodes', 'edges', 'triggers']);
    }

    private function updateFlow(Flow $flow, array $data): Flow
    {
        $flow->update([
            'name' => mb_substr((string) ($data['name'] ?? $flow->name), 0, 120),
            'description' => $data['description'] ?? $flow->description,
            'purpose' => $data['purpose'] ?? $flow->purpose,
        ]);

        $existingNodeIds = $flow->nodes()->pluck('id')->all();
        $keepIds = [];
        $clientIdMap = [];

        foreach ($data['nodes'] as $nodeData) {
            $clientId = (string) $nodeData['client_id'];
            if (ctype_digit($clientId) && in_array((int) $clientId, $existingNodeIds, true)) {
                $node = FlowNode::findOrFail((int) $clientId);
                $node->update($this->nodeAttributes($flow, $nodeData));
            } else {
                $node = FlowNode::create($this->nodeAttributes($flow, $nodeData));
            }

            $clientIdMap[$clientId] = $node->id;
            $keepIds[] = $node->id;
        }

        $deleteIds = array_diff($existingNodeIds, $keepIds);
        if (!empty($deleteIds)) {
            FlowNode::whereIn('id', $deleteIds)->delete();
        }

        $flow->edges()->delete();
        $this->persistEdges($flow, $data['edges'] ?? [], $clientIdMap);

        return $flow->fresh()->load(['nodes', 'edges', 'triggers']);
    }

    private function persistNodes(Flow $flow, array $nodes): array
    {
        $clientIdMap = [];
        foreach ($nodes as $nodeData) {
            $node = FlowNode::create($this->nodeAttributes($flow, $nodeData));
            $clientIdMap[(string) $nodeData['client_id']] = $node->id;
        }

        return $clientIdMap;
    }

    private function nodeAttributes(Flow $flow, array $nodeData): array
    {
        return [
            'flow_id' => $flow->id,
            'type' => $nodeData['type'],
            'label' => $nodeData['label'] ?? null,
            'payload' => $nodeData['payload'] ?? null,
            'position_x' => (int) ($nodeData['position_x'] ?? 0),
            'position_y' => (int) ($nodeData['position_y'] ?? 0),
            'media_url' => $nodeData['media_url'] ?? null,
        ];
    }

    private function persistEdges(Flow $flow, array $edges, array $clientIdMap): void
    {
        foreach ($edges as $index => $edgeData) {
            FlowEdge::create([
                'flow_id' => $flow->id,
                'source_node_id' => $clientIdMap[(string) $edgeData['source_node_id']],
                'target_node_id' => $clientIdMap[(string) $edgeData['target_node_id']],
                'source_handle' => $edgeData['source_handle'] ?? null,
                'condition_label' => $edgeData['condition_label'] ?? null,
                'order' => (int) ($edgeData['order'] ?? $index),
            ]);
        }
    }

    private function persistTriggers(Flow $flow, array $triggers): void
    {
        foreach ($triggers as $triggerData) {
            FlowTrigger::create([
                'flow_id' => $flow->id,
                'trigger_type' => $triggerData['trigger_type'] ?? 'keyword',
                'trigger_data' => $triggerData['trigger_data'] ?? null,
                'priority' => (int) ($triggerData['priority'] ?? 100),
                'is_active' => false,
            ]);
        }
    }

    private function flowToJson(Flow $flow): array
    {
        return [
            'name' => $flow->name,
            'description' => $flow->description,
            'purpose' => $flow->purpose,
            'triggers' => $flow->triggers->map(fn ($trigger) => [
                'trigger_type' => $trigger->trigger_type,
                'trigger_data' => $trigger->trigger_data,
                'priority' => $trigger->priority,
            ])->all(),
            'nodes' => $flow->nodes->map(fn ($node) => [
                'client_id' => (string) $node->id,
                'type' => $node->type,
                'label' => $node->label,
                'payload' => $node->payload,
                'position_x' => $node->position_x,
                'position_y' => $node->position_y,
            ])->all(),
            'edges' => $flow->edges->map(fn ($edge) => [
                'source_node_id' => (string) $edge->source_node_id,
                'target_node_id' => (string) $edge->target_node_id,
                'source_handle' => $edge->source_handle,
                'condition_label' => $edge->condition_label,
                'order' => $edge->order,
            ])->all(),
        ];
    }

    private function updateLogWithResponse(AiGenerationLog $log, array $response): void
    {
        $log->update([
            'response' => $response['raw_content'],
            'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
            'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
            'total_tokens' => $response['usage']['total_tokens'] ?? null,
            'latency_ms' => $response['latency_ms'],
        ]);
    }

    private function generateSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'flujo-ia-' . time();
        $slug = $base;
        $counter = 1;

        while (Flow::where('slug', $slug)->exists()) {
            $slug = $base . '-' . ++$counter;
        }

        return $slug;
    }
}

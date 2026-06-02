<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Contact;
use App\Models\Flow\Flow;
use App\Models\Flow\FlowExecution;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\Drivers\SimulationDriver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FlowSimulationService
{
    public function __construct(
        private FlowExecutor $executor,
        private ChannelDriverRegistry $drivers,
    ) {}

    public function start(Flow $flow, array $options = []): array
    {
        $this->ensureSimulationDriver();
        $contact = $this->createSimulationContact();

        try {
            $execution = $this->executor->start(
                $flow->id,
                $contact,
                'simulation',
                true,
                ['simulation_mode' => $options['microsip_mode'] ?? 'mock'],
                true,
            );

            return $this->buildSnapshot($execution->fresh());
        } catch (\Throwable $e) {
            // El executor ya marco la ejecucion como failed y registro el error.
            // Aqui solo evitamos el 500: la simulacion debe mostrar el banner
            // de "detenida", no reventar el editor.
            Log::warning('Simulacion: start fallo', ['flow_id' => $flow->id, 'error' => $e->getMessage()]);

            $execution = FlowExecution::where('contact_id', $contact->id)
                ->where('is_simulation', true)
                ->orderByDesc('id')
                ->first();

            return $this->failedSnapshot($execution, $e);
        }
    }

    public function continueWith(int $executionId, array $rawInput): array
    {
        $this->ensureSimulationDriver();

        $execution = FlowExecution::where('is_simulation', true)->findOrFail($executionId);

        try {
            $this->executor->continueWith($execution, $this->buildUserInputFromSimulation($rawInput));
        } catch (\Throwable $e) {
            // Mismo criterio que start(): el executor ya dejo la ejecucion en
            // failed con error_message; no relanzamos para que el simulador
            // muestre el banner en vez de un 500.
            Log::warning('Simulacion: continueWith fallo', ['execution_id' => $executionId, 'error' => $e->getMessage()]);
        }

        return $this->buildSnapshot($execution->fresh());
    }

    public function reset(int $executionId): void
    {
        $execution = FlowExecution::where('is_simulation', true)->find($executionId);
        if (!$execution) {
            return;
        }

        DB::transaction(function () use ($execution) {
            $contact = $execution->contact;
            $contactId = $execution->contact_id;
            $execution->steps()->delete();
            $execution->delete();

            if ($contact && str_starts_with((string) $contact->phone, 'sim_')) {
                $hasOther = FlowExecution::where('contact_id', $contactId)->exists();
                if (!$hasOther) {
                    $contact->delete();
                }
            }
        });
    }

    private function buildSnapshot(FlowExecution $execution): array
    {
        $execution->load(['steps' => fn ($query) => $query->orderBy('created_at')]);
        $driver = $this->drivers->get('simulation');

        // Suma de costo IA de toda la ejecucion (AiGenerationLog por
        // flow_execution_id). 0 si el flujo no tiene nodos de IA.
        $aiAgg = \App\Models\AiGenerationLog::where('flow_execution_id', $execution->id)
            ->selectRaw('COALESCE(SUM(prompt_tokens),0) as prompt_tokens, '
                . 'COALESCE(SUM(completion_tokens),0) as completion_tokens, '
                . 'COALESCE(SUM(total_tokens),0) as total_tokens, '
                . 'COUNT(*) as calls')
            ->first();

        return [
            'execution_id' => $execution->id,
            'status' => $execution->status,
            'error_message' => $execution->error_message,
            'current_node_id' => $execution->current_node_id,
            'context' => $execution->context ?? [],
            'cart' => $execution->cart ?? [],
            'messages' => $driver instanceof SimulationDriver
                ? $driver->getSentMessages($execution->id)
                : [],
            'steps' => $execution->steps->map(fn ($step) => [
                'id' => $step->id,
                'node_id' => $step->node_id,
                'node_type' => $step->node_type,
                'action' => $step->action,
                'data' => $step->data,
                'at' => $step->created_at?->toIso8601String(),
            ])->all(),
            'ai_cost' => [
                'prompt_tokens' => (int) ($aiAgg->prompt_tokens ?? 0),
                'completion_tokens' => (int) ($aiAgg->completion_tokens ?? 0),
                'total_tokens' => (int) ($aiAgg->total_tokens ?? 0),
                'calls' => (int) ($aiAgg->calls ?? 0),
            ],
        ];
    }

    /**
     * Snapshot para cuando el executor lanzo (error de handler, flujo sin nodo
     * start, estructura invalida, posible loop infinito). Nota: un Microsip
     * caido NO llega aca: AbstractMicrosipHandler lo degrada por 'microsip_error'
     * sin marcar la ejecucion como failed. Si la ejecucion alcanzo a guardarse
     * se usa su estado real; si no, se sintetiza uno minimo para el banner.
     */
    private function failedSnapshot(?FlowExecution $execution, \Throwable $e): array
    {
        if ($execution !== null) {
            $snapshot = $this->buildSnapshot($execution->fresh());
            $snapshot['status'] = FlowExecution::STATUS_FAILED;
            $snapshot['error_message'] = $execution->error_message ?: $e->getMessage();

            return $snapshot;
        }

        return [
            'execution_id' => null,
            'status' => FlowExecution::STATUS_FAILED,
            'error_message' => $e->getMessage(),
            'current_node_id' => null,
            'context' => [],
            'cart' => [],
            'messages' => [],
            'steps' => [],
        ];
    }

    private function buildUserInputFromSimulation(array $raw): UserInput
    {
        return app(FlowInputInterpreter::class)->fromWhatsapp($raw);
    }

    private function ensureSimulationDriver(): void
    {
        if (!$this->drivers->has('simulation')) {
            $this->drivers->register(new SimulationDriver());
        }
    }

    private function createSimulationContact(): Contact
    {
        return Contact::create([
            'name' => 'Simulacion',
            'phone' => 'sim_' . Str::random(12),
            'has_chat' => false,
            'resolved_chat' => false,
            'enable_ai_bot' => false,
            'enable_auto_responses' => false,
            'is_chat_with_admin' => false,
        ]);
    }
}

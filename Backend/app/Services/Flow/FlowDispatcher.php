<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowTrigger;
use App\Services\Flow\DTOs\DispatchResult;
use App\Services\Flow\DTOs\UserInput;
use Illuminate\Support\Facades\Log;

class FlowDispatcher
{
    public function __construct(
        private FlowExecutor $executor,
        private FlowInputInterpreter $interpreter,
    ) {}

    /**
     * Punto de entrada principal. Decide si continuar una ejecución activa
     * o arrancar una nueva según los triggers configurados.
     *
     * Devuelve un DispatchResult: wasHandled() conserva el contrato bool legacy
     * (lo tomó el flujo vs fallback), pero el status distingue no_match de
     * failed para que el caller pueda loguear/mostrar el error real.
     */
    public function handleIncomingMessage(
        Contact $contact,
        UserInput $input,
        string $channel,
        ?int $botPhoneId = null,
    ): DispatchResult
    {
        try {
            $active = FlowExecution::query()
                ->where('contact_id', $contact->id)
                ->whereIn('status', [FlowExecution::STATUS_ACTIVE, FlowExecution::STATUS_AWAITING_INPUT])
                ->orderByDesc('id')
                ->first();

            if ($active !== null) {
                $this->executor->continueWith($active, $input);
                return DispatchResult::continued($active->id);
            }

            $flowId = $this->findTriggeredFlowId($contact, $input, $botPhoneId);
            if ($flowId === null) {
                return DispatchResult::noMatch();
            }

            $execution = $this->executor->start($flowId, $contact, $channel, botPhoneId: $botPhoneId);
            return DispatchResult::started($execution->id);
        } catch (\Throwable $e) {
            Log::error('FlowDispatcher::handleIncomingMessage failed', [
                'contact_id' => $contact->id,
                'channel' => $channel,
                'error' => $e->getMessage(),
                'trace' => mb_substr($e->getTraceAsString(), 0, 1500),
            ]);
            return DispatchResult::failed($e->getMessage());
        }
    }

    /**
     * Acceso al interpreter para callers que reciben payloads crudos.
     */
    public function interpreter(): FlowInputInterpreter
    {
        return $this->interpreter;
    }

    private function findTriggeredFlowId(Contact $contact, UserInput $input, ?int $botPhoneId = null): ?int
    {
        $query = FlowTrigger::query()
            ->where('is_active', true)
            ->orderBy('priority')
            ->with('flow');

        // Filtrar triggers por numero de WhatsApp:
        // - bot_phone_id = X     -> aplica solo al numero X
        // - bot_phone_id = null  -> trigger global (aplica a todos los numeros)
        if ($botPhoneId !== null) {
            $query->where(function ($q) use ($botPhoneId) {
                $q->where('bot_phone_id', $botPhoneId)
                  ->orWhereNull('bot_phone_id');
            });
        }

        $triggers = $query->get();

        foreach ($triggers as $trigger) {
            if ($trigger->flow === null || !$trigger->flow->is_active) {
                continue;
            }
            if ($this->matchesTrigger($trigger, $contact, $input)) {
                return $trigger->flow_id;
            }
        }
        return null;
    }

    private function matchesTrigger(FlowTrigger $trigger, Contact $contact, UserInput $input): bool
    {
        return match ($trigger->trigger_type) {
            FlowTrigger::TYPE_FIRST_CONTACT => $this->isFirstContact($contact),
            FlowTrigger::TYPE_KEYWORD => $this->matchesKeyword($trigger->trigger_data ?? [], $input),
            default => false,
        };
    }

    private function isFirstContact(Contact $contact): bool
    {
        return !FlowExecution::query()->where('contact_id', $contact->id)->exists();
    }

    /**
     * @param array<string, mixed> $triggerData
     */
    private function matchesKeyword(array $triggerData, UserInput $input): bool
    {
        if ($input->text === null || $input->text === '') {
            return false;
        }
        $keywords = $triggerData['keywords'] ?? [];
        if (!is_array($keywords) || $keywords === []) {
            return false;
        }
        $haystack = mb_strtolower(trim($input->text));

        // Normaliza keywords: si el usuario escribió "Hola, Hi" como un solo string
        // con comas, se expande en tokens individuales para no requerir la cadena completa.
        $expanded = [];
        foreach ($keywords as $raw) {
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            foreach (preg_split('/\s*,\s*/', $raw) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $expanded[] = $part;
                }
            }
        }

        foreach ($expanded as $kw) {
            $kw = mb_strtolower($kw);

            // Coincidencia exacta o como subcadena (comportamiento original).
            if (stripos($haystack, $kw) !== false) {
                return true;
            }

            // Coincidencia difusa por palabra: cada palabra del mensaje se compara
            // contra el keyword con distancia Levenshtein <= 1.
            // Solo aplica a keywords de 4+ caracteres para evitar falsos positivos
            // en palabras cortas como "hi" o "ok".
            if (mb_strlen($kw) >= 4) {
                foreach (preg_split('/\s+/', $haystack) as $word) {
                    if ($word !== '' && levenshtein($word, $kw) <= 1) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}

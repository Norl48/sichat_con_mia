<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Models\RegistroConversacion;
use App\Services\Chat\AsignacionConsultorService;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;

class HandoffHumanNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_HANDOFF_HUMAN;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $payload = $node->payload ?? [];
        $autoAssign = ($payload['auto_assign'] ?? true) !== false;

        // Apaga el bot para este contacto y, si procede, asigna consultor
        // (least busy con tiebreak aleatorio) + registra la conversacion.
        $contact = $execution->contact;
        $consultorNombre = null;
        if ($contact !== null) {
            $contact->enable_auto_responses = 0;
            if ($autoAssign) {
                $onlineSeconds = (int) ($payload['handoff_online_seconds']
                    ?? AsignacionConsultorService::DEFAULT_ONLINE_SECONDS);
                $consultor = app(AsignacionConsultorService::class)->pickLeastBusy($onlineSeconds);
                if ($consultor !== null) {
                    $contact->user_id = $consultor->id;
                    $consultorNombre = $consultor->name;
                    RegistroConversacion::StartConversation($consultor->id, $contact->id);
                }
            }
            $contact->save();
        }

        // El texto admite el placeholder {consultor_nombre}; si no hubo
        // asignacion, se cae a "un asesor" para que el mensaje siga teniendo
        // sentido.
        $raw = (string) ($payload['text'] ?? 'Te conecto con un agente humano.');
        $raw = str_replace('{consultor_nombre}', $consultorNombre ?? 'un asesor', $raw);
        $text = $this->interpolate($raw, $execution);

        $envelope = MessageEnvelope::text($text);
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);

        return HandlerResult::handoff($payload['reason'] ?? 'flow_node_handoff');
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Models\RegistroConversacion;
use App\Models\RespuestaEncuesta;
use App\Models\SurveyTemplate;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Exceptions\FlowHandlerException;
use Illuminate\Support\Str;

/**
 * Encuesta conversacional sin WhatsApp Flow nativo.
 *
 * Itera las preguntas del questions_schema de la plantilla y envia cada una
 * como botones (1-3 opciones), lista (4-10) o texto libre (text/number/rating
 * con mas de 10 opciones). Valida y reintenta si la respuesta no matchea.
 * Al terminar, persiste un unico registro 'completed' en respuestas_encuestas.
 *
 * Estado entre llamadas almacenado en flow_executions.context['survey_progress']:
 *   {
 *     template_id: int,
 *     flow_token:  string (UUID),
 *     index:       int,          // pregunta actual (0-based)
 *     answers:     {key: value}, // respuestas acumuladas
 *   }
 */
class SurveyNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_SURVEY;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($execution->is_simulation) {
            $envelope  = MessageEnvelope::text('[MOCK ENCUESTA] Aqui se ejecutaria la encuesta conversacional.');
            $messageId = $this->sendOrFail($execution, $node, $envelope);
            $this->tracker->recordSent($execution, $node, $envelope, $messageId);
            return HandlerResult::advance();
        }

        $template = $this->resolveTemplate($node->payload ?? []);
        if ($template === null) {
            throw new FlowHandlerException('SurveyNodeHandler: no hay plantilla de encuesta activa', $node->id);
        }

        $questions = $template->questions_schema ?? [];
        if (empty($questions)) {
            throw new FlowHandlerException('SurveyNodeHandler: plantilla sin preguntas', $node->id);
        }

        $progress = $execution->context['survey_progress'] ?? null;

        // CASO 1: primera entrada al nodo (sin progress) → inicializar y enviar pregunta 0.
        if ($progress === null || ($progress['template_id'] ?? null) !== $template->id) {
            $progress = [
                'template_id' => $template->id,
                'flow_token'  => (string) Str::uuid(),
                'index'       => 0,
                'answers'     => [],
            ];
            $introMsg = trim((string) ($node->payload['intro_message'] ?? ''));
            if ($introMsg !== '') {
                $introEnv = MessageEnvelope::text($introMsg);
                $introId  = $this->sendOrFail($execution, $node, $introEnv);
                $this->tracker->recordSent($execution, $node, $introEnv, $introId);
            }
            return $this->sendQuestion($execution, $node, $questions[0], $progress);
        }

        // CASO 2: llego input → procesar respuesta a la pregunta actual.
        if ($input !== null) {
            $currentQuestion = $questions[$progress['index']] ?? null;

            // Estado inconsistente: finalizar con lo que se tiene.
            if ($currentQuestion === null) {
                return $this->finalize($execution, $node, $template, $progress);
            }

            $validated = $this->validateAnswer($currentQuestion, $input);

            if ($validated === null) {
                // Respuesta invalida: avisar y reenviar la misma pregunta.
                $retryEnvelope = MessageEnvelope::text('Por favor elige una de las opciones disponibles.');
                $retryMsgId    = $this->sendOrFail($execution, $node, $retryEnvelope);
                $this->tracker->recordSent($execution, $node, $retryEnvelope, $retryMsgId);
                return $this->sendQuestion($execution, $node, $currentQuestion, $progress);
            }

            // Respuesta valida: guardar y avanzar al siguiente indice.
            $progress['answers'][$currentQuestion['key']] = $validated;
            $progress['index']++;

            if ($progress['index'] < count($questions)) {
                return $this->sendQuestion($execution, $node, $questions[$progress['index']], $progress);
            }

            return $this->finalize($execution, $node, $template, $progress);
        }

        // CASO 3: re-entrada sin input (ej. dispatch doble). Reenviar pregunta actual.
        return $this->sendQuestion($execution, $node, $questions[$progress['index']], $progress);
    }

    /**
     * Envia una pregunta al contacto. El formato depende del tipo y el numero de opciones:
     *   - text / number                        → texto libre
     *   - radio / check / rating, 1-3 opciones → botones
     *   - radio / check / rating, 4-10 opciones → lista interactiva
     *   - radio / check / rating, >10 opciones → texto libre con validacion al recibir
     */
    private function sendQuestion(FlowExecution $execution, FlowNode $node, array $question, array $progress): HandlerResult
    {
        $type       = $question['type'] ?? 'text';
        $text       = $question['text'] ?? '(pregunta sin texto)';
        $options    = is_array($question['options'] ?? null) ? $question['options'] : [];
        $numOptions = count($options);

        if (in_array($type, ['text', 'number'], true) || $numOptions === 0 || $numOptions > 10) {
            $envelope = MessageEnvelope::text($text);
        } elseif ($numOptions <= 3) {
            $buttons  = array_map(
                fn (mixed $opt, int $i) => ['id' => 'opt_' . $i, 'title' => $this->trimTo((string) $opt, 20)],
                $options,
                array_keys($options),
            );
            $envelope = MessageEnvelope::buttons($text, $buttons);
        } else {
            $rows     = array_map(
                fn (mixed $opt, int $i) => ['id' => 'opt_' . $i, 'title' => $this->trimTo((string) $opt, 24)],
                $options,
                array_keys($options),
            );
            $sections = [['title' => 'Opciones', 'rows' => $rows]];
            $envelope = MessageEnvelope::list($text, $sections, 'Ver opciones');
        }

        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);

        return HandlerResult::waitInput(['survey_progress' => $progress]);
    }

    /**
     * Valida el input del contacto contra la pregunta. Retorna el valor a guardar o null si invalido.
     *
     * - text    → cualquier texto no vacio.
     * - number  → debe ser numerico.
     * - radio/check/rating con botones o lista: mapea opt_N al texto de la opcion.
     * - rating con >10 opciones (NPS): texto libre, debe coincidir con una opcion o ser numerico valido.
     */
    private function validateAnswer(array $question, UserInput $input): mixed
    {
        $type       = $question['type'] ?? 'text';
        $options    = is_array($question['options'] ?? null) ? $question['options'] : [];
        $numOptions = count($options);

        if ($type === 'text') {
            return ($input->text !== null && trim($input->text) !== '') ? trim($input->text) : null;
        }

        if ($type === 'number') {
            if ($input->text === null) {
                return null;
            }
            $trimmed = trim($input->text);
            return is_numeric($trimmed) ? $trimmed : null;
        }

        // radio / check / rating
        if (in_array($input->kind, [UserInput::KIND_BUTTON, UserInput::KIND_LIST_SELECTION], true)) {
            if ($input->selectionId !== null && str_starts_with($input->selectionId, 'opt_')) {
                $idx = (int) substr($input->selectionId, 4);
                return $options[$idx] ?? null;
            }
            // Fallback: comparar el titulo recibido con las opciones.
            $title = $input->text ?? '';
            foreach ($options as $opt) {
                if (mb_strtolower(trim((string) $opt)) === mb_strtolower(trim($title))) {
                    return $opt;
                }
            }
            return null;
        }

        // Texto libre cuando hay >10 opciones (ej. NPS 0-10).
        if ($input->kind === UserInput::KIND_TEXT && $input->text !== null) {
            $trimmed = trim($input->text);

            // Match case-insensitive contra las opciones (strings).
            foreach ($options as $opt) {
                if (mb_strtolower((string) $opt) === mb_strtolower($trimmed)) {
                    return $opt;
                }
            }

            // Para rating numerico (NPS): comparar como enteros para tolerar "08", "8.0", " 8 ".
            // Devuelve la opcion original (string) para que el dashboard agrupe correctamente.
            if ($type === 'rating' && is_numeric($trimmed)) {
                $asInt = (int) $trimmed;
                foreach ($options as $opt) {
                    if (is_numeric($opt) && (int) $opt === $asInt) {
                        return $opt;
                    }
                }
            }

            // Sin opciones definidas (texto libre sin restriccion): aceptar cualquier texto.
            if ($numOptions === 0) {
                return $trimmed !== '' ? $trimmed : null;
            }
            return null;
        }

        return null;
    }

    /**
     * Persiste la encuesta como completada y limpia el survey_progress del context.
     *
     * El campo respuesta_encuesta usa doble json_encode para mantener compatibilidad
     * con el formato legacy que el dashboard ya decodifica con doble pasada.
     */
    private function finalize(FlowExecution $execution, FlowNode $node, SurveyTemplate $template, array $progress): HandlerResult
    {
        $outroMsg = trim((string) ($node->payload['outro_message'] ?? ''));
        if ($outroMsg !== '') {
            $outroEnv = MessageEnvelope::text($outroMsg);
            $outroId  = $this->sendOrFail($execution, $node, $outroEnv);
            $this->tracker->recordSent($execution, $node, $outroEnv, $outroId);
        }

        $contact = $execution->contact;
        if ($contact !== null) {
            $userId = RegistroConversacion::obtenerUltimaConversacion($contact->id);
            RespuestaEncuesta::create([
                'id_contacto'            => $contact->id,
                'id_campaing'            => null,
                'id_usuario'             => $userId,
                'survey_template_id'     => $template->id,
                'bot_phone_id'           => $execution->bot_phone_id,
                'flow_token'             => $progress['flow_token'],
                'status'                 => RespuestaEncuesta::STATUS_COMPLETED,
                'fb_message_id_encuesta' => null,
                'respuesta_encuesta'     => json_encode(json_encode($progress['answers'])),
                'answered_at'            => now(),
                'created_at'             => now(),
            ]);
        }

        return HandlerResult::advance(contextPatch: [
            'survey_progress'        => null,
            'last_survey_completed'  => $template->slug,
        ]);
    }

    private function resolveTemplate(array $payload): ?SurveyTemplate
    {
        $id = $payload['survey_template_id'] ?? null;
        if ($id !== null) {
            $tpl = SurveyTemplate::where('id', $id)->where('is_active', true)->first();
            if ($tpl) {
                return $tpl;
            }
        }

        return SurveyTemplate::where('id', 1)->where('is_active', true)->first()
            ?? SurveyTemplate::where('is_active', true)->first();
    }

    /**
     * WhatsApp limita el title de un button a 20 chars y el de una fila de lista a 24.
     */
    private function trimTo(string $value, int $max): string
    {
        if (mb_strlen($value) <= $max) {
            return $value;
        }
        return mb_substr($value, 0, $max - 1) . '…';
    }
}

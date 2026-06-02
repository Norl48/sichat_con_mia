# Tanda M5 — Encuesta conversacional (sin WhatsApp Flow de Meta)

## Objetivo

Reescribir el `SurveyNodeHandler` para que la encuesta ya **no envíe un Flow nativo de Meta**, sino que **pregunta-por-pregunta** use botones, lista o texto libre según corresponda, y al final guarde una respuesta consolidada en `respuestas_encuestas` que alimente el dashboard existente.

## Decisiones aplicadas (confirmadas contigo)

| Aspecto | Decisión |
|---|---|
| 1-3 opciones por pregunta | Botones interactivos |
| 4-10 opciones | Lista interactiva |
| >10 opciones (NPS, escalas largas) | Pedir texto libre + validación numérica |
| Pregunta tipo `text` o `number` | Texto libre |
| Respuesta inválida (texto fuera de opciones) | Reintenta con mensaje: *"Por favor elige una de las opciones disponibles"* |
| Cliente abandona | No se guarda nada |
| Cliente completa todas | Se guarda `completed` con todas las respuestas |
| Plantilla del catálogo | Sigue siendo la misma (`survey_templates`), sin cambios |
| Dashboard | Sin cambios, alimentado idéntico que antes |

## Lo que NO cambia

- La tabla `survey_templates` queda igual.
- El frontend `SurveyTemplateDialog.vue` queda igual.
- El frontend `Encuestas.vue` y todos sus componentes Dashboard quedan igual.
- El `SurveyForm.vue` del FlowBuilder (selector de plantilla) queda igual.
- El nodo Encuesta sigue siendo UN SOLO nodo arrastrable.

## Lo que SÍ cambia

- El backend `SurveyNodeHandler` se reescribe completo con state-machine.
- El `RespuestaEncuesta::guardarRespuestaEncuesta` ya no se invoca desde el webhook para este caso (sigue ahí por compatibilidad con campañas legacy si las tienes, pero el nuevo flujo NO la usa).
- Se agrega una columna nueva opcional a `flow_executions` para llevar el estado de la encuesta entre preguntas. **NO** — mejor lo guardamos en `flow_executions.context` (que ya es JSON libre), así no migramos.

---

## Prompt M5.1 — Reescribir `SurveyNodeHandler`

> En Sichat, reemplaza COMPLETO el archivo `Backend/app/Services/Flow/Handlers/SurveyNodeHandler.php` con la versión conversacional. Esta versión:
>
> 1. Lee las preguntas del schema de la plantilla seleccionada.
> 2. Usa `flow_executions.context['survey_progress']` para llevar estado entre preguntas (índice actual, respuestas acumuladas, flow_token único).
> 3. Por cada pregunta decide el formato según número de opciones.
> 4. Valida respuestas; si no matchean, reintenta sin avanzar el índice.
> 5. Al terminar todas las preguntas, persiste UN registro `completed` en `respuestas_encuestas`.
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Services\Flow\Handlers;
>
> use App\Models\Flow\FlowExecution;
> use App\Models\Flow\FlowNode;
> use App\Models\RegistroConversacion;
> use App\Models\RespuestaEncuesta;
> use App\Models\SurveyTemplate;
> use App\Services\Flow\DTOs\HandlerResult;
> use App\Services\Flow\DTOs\MessageEnvelope;
> use App\Services\Flow\DTOs\UserInput;
> use App\Services\Flow\Exceptions\FlowHandlerException;
> use Illuminate\Support\Str;
>
> /**
>  * Encuesta conversacional:
>  *   - Itera las preguntas del questions_schema de la plantilla.
>  *   - Envia cada pregunta como botones (1-3 opciones), lista (4-10) o
>  *     texto libre (text/number/rating con >10 opciones).
>  *   - Valida y reintenta si la respuesta no matchea.
>  *   - Al terminar, persiste UN registro 'completed' en respuestas_encuestas.
>  *
>  * Estado entre llamadas: en flow_executions.context['survey_progress']:
>  *   {
>  *     template_id: int,
>  *     flow_token: string,
>  *     index: int,           // pregunta actual (0-based)
>  *     answers: {key: value},
>  *     awaiting_retry: bool, // true si la ultima respuesta fue invalida
>  *   }
>  */
> class SurveyNodeHandler extends BaseNodeHandler
> {
>     public function type(): string
>     {
>         return FlowNode::TYPE_SURVEY;
>     }
>
>     public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
>     {
>         if ($execution->is_simulation) {
>             $envelope = MessageEnvelope::text('[MOCK ENCUESTA] Aqui se ejecutaria la encuesta conversacional.');
>             $messageId = $this->sendOrFail($execution, $node, $envelope);
>             $this->tracker->recordSent($execution, $node, $envelope, $messageId);
>             return HandlerResult::advance();
>         }
>
>         $template = $this->resolveTemplate($node->payload ?? []);
>         if ($template === null) {
>             throw new FlowHandlerException('SurveyNodeHandler: no hay plantilla de encuesta activa', $node->id);
>         }
>
>         $questions = $template->questions_schema ?? [];
>         if (empty($questions)) {
>             throw new FlowHandlerException('SurveyNodeHandler: plantilla sin preguntas', $node->id);
>         }
>
>         $progress = $execution->context['survey_progress'] ?? null;
>
>         // CASO 1: primera entrada al nodo (no hay progress) → inicializar y enviar primera pregunta
>         if ($progress === null || ($progress['template_id'] ?? null) !== $template->id) {
>             $progress = [
>                 'template_id' => $template->id,
>                 'flow_token' => (string) Str::uuid(),
>                 'index' => 0,
>                 'answers' => [],
>                 'awaiting_retry' => false,
>             ];
>             return $this->sendQuestion($execution, $node, $questions[0], $progress);
>         }
>
>         // CASO 2: llegó input y estábamos esperando → procesar respuesta
>         if ($input !== null) {
>             $currentQuestion = $questions[$progress['index']] ?? null;
>             if ($currentQuestion === null) {
>                 // Estado inconsistente, reiniciar
>                 return $this->finalize($execution, $node, $template, $progress);
>             }
>
>             $validated = $this->validateAnswer($currentQuestion, $input);
>
>             if ($validated === null) {
>                 // Respuesta inválida: reenviar la pregunta con mensaje de error
>                 $retryEnvelope = MessageEnvelope::text('Por favor elige una de las opciones disponibles.');
>                 $this->sendOrFail($execution, $node, $retryEnvelope);
>                 $this->tracker->recordSent($execution, $node, $retryEnvelope, '');
>                 return $this->sendQuestion($execution, $node, $currentQuestion, $progress);
>             }
>
>             // Guardar respuesta válida
>             $progress['answers'][$currentQuestion['key']] = $validated;
>             $progress['index']++;
>
>             // ¿Hay más preguntas?
>             if ($progress['index'] < count($questions)) {
>                 return $this->sendQuestion($execution, $node, $questions[$progress['index']], $progress);
>             }
>
>             // Última pregunta contestada → finalizar
>             return $this->finalize($execution, $node, $template, $progress);
>         }
>
>         // CASO 3: re-entrada sin input (raro). Reenviar pregunta actual.
>         return $this->sendQuestion($execution, $node, $questions[$progress['index']], $progress);
>     }
>
>     /**
>      * Envia una pregunta segun su tipo y numero de opciones.
>      * - text/number: texto libre
>      * - radio/check/rating con 1-3 opciones: botones
>      * - radio/check/rating con 4-10 opciones: lista
>      * - radio/check/rating con >10 opciones: texto libre con validacion numerica
>      */
>     private function sendQuestion(FlowExecution $execution, FlowNode $node, array $question, array $progress): HandlerResult
>     {
>         $type = $question['type'] ?? 'text';
>         $text = $question['text'] ?? '(pregunta sin texto)';
>         $options = is_array($question['options'] ?? null) ? $question['options'] : [];
>         $numOptions = count($options);
>
>         if (in_array($type, ['text', 'number'], true) || $numOptions === 0 || $numOptions > 10) {
>             $envelope = MessageEnvelope::text($text);
>         } elseif ($numOptions <= 3) {
>             $buttons = array_map(fn ($opt, $i) => [
>                 'id' => 'opt_' . $i,
>                 'title' => $this->trimTo($opt, 20),
>             ], $options, array_keys($options));
>             $envelope = MessageEnvelope::buttons($text, $buttons);
>         } else {
>             $rows = array_map(fn ($opt, $i) => [
>                 'id' => 'opt_' . $i,
>                 'title' => $this->trimTo($opt, 24),
>             ], $options, array_keys($options));
>             $sections = [['title' => 'Opciones', 'rows' => $rows]];
>             $envelope = MessageEnvelope::list($text, $sections, 'Ver opciones');
>         }
>
>         $messageId = $this->sendOrFail($execution, $node, $envelope);
>         $this->tracker->recordSent($execution, $node, $envelope, $messageId);
>
>         return HandlerResult::waitInput([
>             'survey_progress' => $progress,
>         ]);
>     }
>
>     /**
>      * Valida el input contra la pregunta. Retorna el valor a guardar o null si invalido.
>      */
>     private function validateAnswer(array $question, UserInput $input): mixed
>     {
>         $type = $question['type'] ?? 'text';
>         $options = is_array($question['options'] ?? null) ? $question['options'] : [];
>         $numOptions = count($options);
>
>         // text/number: aceptar cualquier texto. Para number validar numerico.
>         if ($type === 'text') {
>             return $input->text !== null ? trim($input->text) : null;
>         }
>         if ($type === 'number') {
>             if ($input->text === null) return null;
>             $trimmed = trim($input->text);
>             return is_numeric($trimmed) ? $trimmed : null;
>         }
>
>         // radio/check/rating: si vino selectionId (boton o lista), mapear al texto de la opcion
>         if (in_array($input->kind, [UserInput::KIND_BUTTON, UserInput::KIND_LIST_SELECTION], true)) {
>             if ($input->selectionId !== null && str_starts_with($input->selectionId, 'opt_')) {
>                 $idx = (int) substr($input->selectionId, 4);
>                 return $options[$idx] ?? null;
>             }
>             // Si por alguna razón no tiene opt_N, intentar matchear el title
>             $title = $input->text;
>             foreach ($options as $opt) {
>                 if (mb_strtolower(trim((string) $opt)) === mb_strtolower(trim((string) $title))) {
>                     return $opt;
>                 }
>             }
>             return null;
>         }
>
>         // Texto libre cuando >10 opciones (rating NPS): validar que esté en la lista
>         if ($input->kind === UserInput::KIND_TEXT && $input->text !== null) {
>             $trimmed = trim($input->text);
>             // Match case-insensitive contra las opciones
>             foreach ($options as $opt) {
>                 if (mb_strtolower((string) $opt) === mb_strtolower($trimmed)) {
>                     return $opt;
>                 }
>             }
>             // Para rating con escala numérica (NPS), también aceptar el número directo
>             if ($type === 'rating' && is_numeric($trimmed) && in_array($trimmed, $options, false)) {
>                 return $trimmed;
>             }
>             return null;
>         }
>
>         return null;
>     }
>
>     /**
>      * Cierra la encuesta: persiste la respuesta consolidada en respuestas_encuestas
>      * y limpia el survey_progress del context.
>      */
>     private function finalize(FlowExecution $execution, FlowNode $node, SurveyTemplate $template, array $progress): HandlerResult
>     {
>         $contact = $execution->contact;
>         if ($contact !== null) {
>             $userId = RegistroConversacion::obtenerUltimaConversacion($contact->id);
>             RespuestaEncuesta::create([
>                 'id_contacto' => $contact->id,
>                 'id_campaing' => null,
>                 'id_usuario' => $userId,
>                 'survey_template_id' => $template->id,
>                 'bot_phone_id' => $execution->bot_phone_id,
>                 'flow_token' => $progress['flow_token'],
>                 'status' => RespuestaEncuesta::STATUS_COMPLETED,
>                 'fb_message_id_encuesta' => null,
>                 // Mismo formato de doble json_encode que usa la version legacy,
>                 // para que el dashboard (que ya lo decodifica con doble pasada)
>                 // siga funcionando sin cambios.
>                 'respuesta_encuesta' => json_encode(json_encode($progress['answers'])),
>                 'answered_at' => now(),
>                 'created_at' => now(),
>             ]);
>         }
>
>         // Avanzar el flujo y limpiar el progress.
>         return HandlerResult::advance(contextPatch: [
>             'survey_progress' => null,
>             'last_survey_completed' => $template->slug,
>         ]);
>     }
>
>     private function resolveTemplate(array $payload): ?SurveyTemplate
>     {
>         $id = $payload['survey_template_id'] ?? null;
>         if ($id !== null) {
>             $tpl = SurveyTemplate::where('id', $id)->where('is_active', true)->first();
>             if ($tpl) return $tpl;
>         }
>         return SurveyTemplate::where('id', 1)->where('is_active', true)->first()
>             ?? SurveyTemplate::where('is_active', true)->first();
>     }
>
>     /**
>      * WhatsApp limita el title de un button a 20 chars y row a 24. Truncamos.
>      */
>     private function trimTo(string $value, int $max): string
>     {
>         if (mb_strlen($value) <= $max) return $value;
>         return mb_substr($value, 0, $max - 1) . '…';
>     }
> }
> ```
>
> **Cambios clave respecto a la versión anterior**:
>
> - Ya no envía `MessageEnvelope::template()`. Ahora envía `text` / `buttons` / `list` según corresponda.
> - Ya no retorna `advance()` inmediato. Ahora hace state-machine con `waitInput()` entre preguntas.
> - Ya no crea el `RespuestaEncuesta` al ENVIAR (`status=pending`). Ahora lo crea al TERMINAR (`status=completed`) con todas las respuestas juntas.
> - Si el cliente abandona (no contesta una pregunta), NO queda ningún registro en `respuestas_encuestas`. Eso fue tu decisión.
> - Si el cliente responde algo inválido, se le pide reintento sin perder progreso.

---

## Prompt M5.2 — Limpiar el manejo legacy en el webhook

> En Sichat, edita `Backend/app/Http/Controllers/WhatsappWebhookController.php`. La línea que captura `nfm_reply` para encuestas ahora queda **sin uso real** para el nuevo flujo (porque ya no enviamos Flows nativos). Pero **NO la borres** — déjala intacta. Razones:
>
> 1. Es backward compatible con respuestas viejas que puedan llegar tarde.
> 2. Es el fallback si en algún momento decides volver a usar Flows nativos de Meta.
> 3. Si tienes campañas legacy que mandan encuestas con `is_campign_messages`, eso sigue funcionando por ese código.
>
> **No hay cambio que hacer en este controller para la Tanda M5.** Solo confirmar que la lógica de `elseif ($value['messages'][0]['interactive']['type'] == 'nfm_reply')` siga ahí. Si NO está (porque la borraste por error), restáurala con:
>
> ```php
> } elseif ($value['messages'][0]['interactive']['type'] == 'nfm_reply') {
>     $contacto = $value['messages'][0]['from'];
>     $contact = Contact::where('phone', $contacto)->first();
>     RespuestaEncuesta::guardarRespuestaEncuesta($contact->id, $value['messages'][0]);
>     $messageContent = "Contestó la encuesta";
>     $contact->enable_auto_responses = 0;
>     $contact->save();
>     $message = $contact->sendMessage($messageContent, true, false, "TEXT", $value['messages'][0]['id'], $context);
>     HelpersChatController::enviarGraciasPorContestarEncuesta($contact->id);
>     $contact->enable_auto_responses = 1;
>     $contact->save();
>     event(new Chatlistchange($contact));
> }
> ```

---

## Prompt M5.3 — Smoke test end-to-end

> Verifica que la encuesta conversacional funciona:
>
> **Preparación**:
>
> 1. En Sichat, ve a `/encuestas` → tab Plantillas → edita la legacy.
> 2. Confirma que tiene 5 preguntas con sus opciones bien llenadas. Si algunas opciones están vacías, llénalas ahora (no se puede armar encuesta con opciones vacías para tipo radio/check).
> 3. Marca la pregunta NPS (si la tienes) con el switch "Es NPS" — eso auto-llena 11 opciones (0-10), que el handler tratará como texto libre con validación.
> 4. Guarda la plantilla.
>
> **Test 1 — Ejecución básica**:
>
> 1. Crea un flow nuevo en Flow Maker: `Start → Encuesta → End`.
> 2. En el nodo Encuesta, selecciona la plantilla legacy.
> 3. Dispara el flow a tu número de WhatsApp (vía trigger o manual).
> 4. Verifica que recibes la **primera pregunta** como botones (porque "¿Qué área te atendió?" tiene 2 opciones).
> 5. Aprieta una opción. Recibe la **segunda pregunta** ("¿Cómo calificarías?") también como botones (4 opciones → lista, en realidad).
> 6. Sigue hasta el final. La última pregunta NPS (11 opciones) debe llegar como **texto** ("Por favor responde un número del 0 al 10" o similar — depende cómo quede el texto de la pregunta).
> 7. Después de contestar la última, deberías recibir el mensaje del nodo siguiente del flow (si lo hay), o terminar.
>
> **Test 2 — Verificar persistencia**:
>
> 1. Tinker:
>    ```php
>    \App\Models\RespuestaEncuesta::latest('id')->first();
>    ```
> 2. Debe haber UN registro nuevo con:
>    - `status = 'completed'`
>    - `survey_template_id = 1`
>    - `flow_token` = UUID
>    - `bot_phone_id` poblado (si tu flow tiene bot_phone)
>    - `respuesta_encuesta` con el JSON de todas las respuestas
>    - `answered_at` con timestamp
>
> **Test 3 — Validación de respuesta inválida**:
>
> 1. Repite el flow.
> 2. Cuando llegue la primera pregunta (botones), en vez de apretar un botón, **escribe texto libre** como "hola".
> 3. Deberías recibir: *"Por favor elige una de las opciones disponibles."*
> 4. Y la pregunta se vuelve a enviar.
> 5. Aprieta un botón. Avanza normal.
>
> **Test 4 — Abandono**:
>
> 1. Repite el flow.
> 2. Contesta 2 preguntas.
> 3. NO contestes la tercera. Espera 10 minutos.
> 4. Verifica en BD: **NO** debe haber ningún registro nuevo en `respuestas_encuestas`. El abandono no genera registro.
>
> **Test 5 — Dashboard**:
>
> 1. Ve a `/encuestas` → tab Dashboard.
> 2. Selecciona la plantilla legacy.
> 3. La respuesta del Test 1 (la que sí completó) debe aparecer:
>    - En los KPIs (Contestadas = 1, tasa de respuesta correspondiente).
>    - En la gráfica de tendencia.
>    - En cada `QuestionChart` con las respuestas correctas marcadas.
>    - Si tienes NPS, en la `NpsCard` con el score calculado.
>    - En la tabla de respuestas individuales.
>
> **Test 6 — Drill-down**:
>
> 1. Haz click en una barra de cualquier `QuestionChart` que tenga datos.
> 2. Se abre el `DrilldownDialog` con tu contacto listado.
> 3. Click en "Ver chat" → te lleva al chat con ese contacto.

---

## Notas finales Tanda M5

- **El dashboard funciona idéntico** porque el formato de `respuesta_encuesta` es el mismo (doble json_encode, keys del schema).
- **El frontend del FlowBuilder no cambia**: el distribuidor sigue arrastrando UN nodo Encuesta y seleccionando UNA plantilla.
- **El frontend del CRUD de plantillas tampoco cambia**: sigue armando preguntas con tipo + opciones, y el handler las renderiza conversacionalmente al ejecutarse.
- **El nodo Encuesta YA NO depende de Meta Flows**: cero aprobaciones de Meta, cero esperas.
- **El NPS sigue funcionando**: las opciones 0-10 se mandan como texto libre con validación. El cliente escribe "8" → se guarda "8" → el dashboard calcula NPS automáticamente.
- **Las plantillas necesitan tener opciones llenadas** para preguntas tipo radio/check. Si están vacías, no se puede armar la encuesta. **Esto es importante para el evento: revisa tu plantilla legacy y asegúrate de que TODAS las preguntas tengan opciones.**

---

## Lo que NO está en esta tanda (consciente)

- **Manejo del NPS sin pedir texto**: hoy si el NPS tiene 11 opciones, se envía como texto libre. Si quieres botones/lista para NPS (dividiendo en 2 mensajes "Del 0 al 5..." y "Del 6 al 10..."), es trabajo adicional. Pero el flujo actual SÍ funciona, solo se ve menos visual para esa pregunta específica.
- **Timeout de abandono explícito**: el handler no marca expresamente "esta encuesta fue abandonada". Simplemente no la guarda. Si quieres tracking de abandono ("se enviaron N, se completaron M"), hay que persistir un registro pending al iniciar y borrarlo al completar. Es trabajo adicional.

Ambas cosas son mejoras posibles para después del lunes.

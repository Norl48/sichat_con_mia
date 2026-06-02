# Tanda 1 — Encuestas multi-plantilla: modelo de datos y nodo

## Objetivo de esta tanda

Eliminar las inconsistencias del nodo de encuestas que existen hoy en sichat, dejando todo listo para la Tanda 2 (panel CRUD de plantillas) y Tanda 3 (dashboard).

**Lo que está roto hoy** (los pasos a continuación lo corrigen):

1. El `SurveyForm.vue` del FlowMaker permite agregar preguntas, pero el `SurveyNodeHandler` las **ignora** — solo manda un template de WhatsApp pre-configurado en Meta.
2. Las preguntas y sus opciones están **hardcodeadas** en `ReportesController::exportarEncuestas` (`screen_0__0`, `screen_1__0`, etc.). Esto fuerza una única encuesta global.
3. El `flow_token` siempre se manda como string literal `"FLOW_TOKEN"` — no sirve para correlacionar respuestas con envíos.
4. Bug en `WhatsappWebhookController.php` línea 301: el `elseif` captura tanto `nfm_reply` como `list_reply`, intentando guardar las listas interactivas como respuestas de encuesta. Esto se corrige en el Prompt 8.

**Lo que entrega esta tanda:**

- Tabla `survey_templates`: catálogo de plantillas, cada una con su esquema de preguntas (keys de pantalla → texto + tipo + opciones).
- Columnas nuevas en `respuestas_encuestas`: `survey_template_id`, `flow_token`, `status`.
- `SurveyTemplate` modelo + seeder que migra la encuesta hardcodeada legacy como template inicial (sin perder datos).
- `SurveyNodeHandler` refactorizado: ahora resuelve la plantilla desde la BD, genera un `flow_token` UUID por envío, y guarda el `RespuestaEncuesta` con esa correlación.
- `SurveyForm.vue` refactorizado: en vez de pedir preguntas, ahora muestra un **selector** de plantilla (las cargadas en `survey_templates`).
- `ReportesController::exportarEncuestas`: lee las preguntas desde el template, no del array hardcodeado. Sigue funcionando para los registros viejos vía el legacy.
- `RespuestaEncuesta::guardarRespuestaEncuesta`: usa `flow_token` para resolver `survey_template_id` y elimina el silent return cuando no hay `messageContext`.
- Bug del `list_reply` corregido.

**Backward compatible**: los registros viejos en `respuestas_encuestas` quedan con `survey_template_id = 1` (el template "legacy" sembrado por el seeder). El campo `flow_token` queda null en registros viejos.

---

## Prompt 1 — Migración: tabla `survey_templates`

> En Sichat (Backend Laravel), crea una migración para la tabla `survey_templates`, que es el catálogo de plantillas de encuesta de WhatsApp Flow. Cada fila asocia un nombre de template de Meta (`template_name`, `language_code`) con un esquema de preguntas que vive en JSON.
>
> Crea `Backend/database/migrations/{timestamp}_create_survey_templates_table.php`:
>
> ```php
> <?php
>
> use Illuminate\Database\Migrations\Migration;
> use Illuminate\Database\Schema\Blueprint;
> use Illuminate\Support\Facades\Schema;
>
> return new class extends Migration
> {
>     public function up(): void
>     {
>         Schema::create('survey_templates', function (Blueprint $table) {
>             $table->id();
>             $table->string('slug', 80)->unique();          // 'satisfaccion_general', 'post_venta', etc.
>             $table->string('name', 160);                   // 'Encuesta de satisfacción general'
>             $table->string('description', 500)->nullable();
>             $table->string('template_name', 160);          // nombre exacto en Meta Business
>             $table->string('language_code', 16)->default('es_MX');
>             $table->boolean('with_image')->default(false);
>             $table->string('image_filename', 255)->nullable(); // archivo en /imagenes
>             // Esquema de preguntas (lo que hoy esta hardcodeado en ReportesController).
>             // Estructura: [{ key: 'screen_0__0', text: '...', type: 'radio|check|rating|text|number',
>             //                options: ['Opcion 1', 'Opcion 2', ...] (opcional) }]
>             $table->json('questions_schema');
>             $table->boolean('is_active')->default(true);
>             $table->timestamps();
>         });
>     }
>
>     public function down(): void
>     {
>         Schema::dropIfExists('survey_templates');
>     }
> };
> ```

---

## Prompt 2 — Migración: columnas nuevas en `respuestas_encuestas`

> En Sichat, crea una migración aditiva sobre la tabla `respuestas_encuestas` (no la modifiques destructivamente; agregar columnas con default null preserva los datos viejos).
>
> Crea `Backend/database/migrations/{timestamp+1}_add_survey_template_to_respuestas_encuestas.php`:
>
> ```php
> <?php
>
> use Illuminate\Database\Migrations\Migration;
> use Illuminate\Database\Schema\Blueprint;
> use Illuminate\Support\Facades\Schema;
>
> return new class extends Migration
> {
>     public function up(): void
>     {
>         Schema::table('respuestas_encuestas', function (Blueprint $table) {
>             $table->unsignedBigInteger('survey_template_id')->nullable()->after('id_campaing');
>             $table->string('flow_token', 64)->nullable()->unique()->after('survey_template_id');
>             // pending: enviada, esperando que el cliente la conteste
>             // completed: contestada
>             $table->string('status', 20)->default('pending')->after('flow_token');
>             $table->timestamp('answered_at')->nullable()->after('respuesta_encuesta');
>
>             $table->index(['survey_template_id', 'status']);
>             $table->index('answered_at');
>         });
>     }
>
>     public function down(): void
>     {
>         Schema::table('respuestas_encuestas', function (Blueprint $table) {
>             $table->dropIndex(['survey_template_id', 'status']);
>             $table->dropIndex(['respuestas_encuestas_answered_at_index']);
>             $table->dropColumn(['survey_template_id', 'flow_token', 'status', 'answered_at']);
>         });
>     }
> };
> ```
>
> **Nota**: no agrego una FK formal a `survey_templates(id)` para evitar problemas si una plantilla se elimina con respuestas viejas atadas. La integridad se mantiene a nivel aplicación.

---

## Prompt 3 — Seeder: plantilla legacy

> En Sichat, crea un seeder que inserta la encuesta hardcodeada existente como `survey_template_id = 1`, para que los registros viejos sigan teniendo sentido. Esto preserva la encuesta que hoy vive en `ReportesController::exportarEncuestas` (preguntas `screen_0__0` a `screen_4__0`) y la configuración global de `configs` (`nameSurvey`, `lenguageSurvey`, `withImagen`, `imagenEncuesta`).
>
> Crea `Backend/database/seeders/SurveyTemplateLegacySeeder.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace Database\Seeders;
>
> use Illuminate\Database\Seeder;
> use Illuminate\Support\Facades\DB;
>
> class SurveyTemplateLegacySeeder extends Seeder
> {
>     public function run(): void
>     {
>         // Si ya existe, no la duplicamos (seeder idempotente).
>         if (DB::table('survey_templates')->where('slug', 'satisfaccion_legacy')->exists()) {
>             return;
>         }
>
>         $configs = DB::table('configs')
>             ->whereIn('key', ['nameSurvey', 'lenguageSurvey', 'withImagen', 'imagenEncuesta'])
>             ->pluck('value', 'key');
>
>         $templateName = trim((string) $configs->get('nameSurvey', 'encuesta_sibot'));
>         $languageCode = trim((string) $configs->get('lenguageSurvey', 'es_MX'));
>         $withImage = in_array($configs->get('withImagen'), ['S', '1', 1, true], true);
>         $imageFilename = (string) $configs->get('imagenEncuesta', '');
>
>         // Esquema EXACTAMENTE como esta hoy en ReportesController.
>         $schema = [
>             ['key' => 'screen_0__0', 'text' => '¿Qué área te atendió?', 'type' => 'radio', 'options' => []],
>             ['key' => 'screen_1__0', 'text' => '¿Cómo calificarías la atención recibida?', 'type' => 'radio', 'options' => []],
>             ['key' => 'screen_2__0', 'text' => '¿El problema fue resuelto satisfactoriamente?', 'type' => 'radio', 'options' => []],
>             ['key' => 'screen_3__0', 'text' => '¿El tiempo de respuesta fue adecuado?', 'type' => 'check', 'options' => []],
>             ['key' => 'screen_4__0', 'text' => '¿Cómo calificarías la amabilidad y profesionalismo del agente?', 'type' => 'radio', 'options' => []],
>         ];
>
>         DB::table('survey_templates')->insert([
>             'id' => 1, // queremos id=1 fijo para backfill simple
>             'slug' => 'satisfaccion_legacy',
>             'name' => 'Encuesta de satisfacción (legacy)',
>             'description' => 'Plantilla original con 5 preguntas hardcodeadas. Migrada en Tanda 1.',
>             'template_name' => $templateName,
>             'language_code' => $languageCode,
>             'with_image' => $withImage,
>             'image_filename' => $imageFilename !== '' ? $imageFilename : null,
>             'questions_schema' => json_encode($schema),
>             'is_active' => true,
>             'created_at' => now(),
>             'updated_at' => now(),
>         ]);
>
>         // Backfill: marcar todas las respuestas viejas como pertenecientes
>         // al template legacy. Las contestadas pasan a status 'completed'.
>         DB::table('respuestas_encuestas')->whereNull('survey_template_id')->update([
>             'survey_template_id' => 1,
>         ]);
>         DB::table('respuestas_encuestas')
>             ->whereNotNull('respuesta_encuesta')
>             ->update(['status' => 'completed']);
>     }
> }
> ```
>
> Después corre:
>
> ```bash
> php artisan migrate
> php artisan db:seed --class=Database\\Seeders\\SurveyTemplateLegacySeeder
> ```
>
> Verifica en tinker:
>
> ```bash
> php artisan tinker
> >>> DB::table('survey_templates')->count()                        # 1
> >>> DB::table('respuestas_encuestas')->whereNull('survey_template_id')->count()  # 0
> ```

---

## Prompt 4 — Modelo `SurveyTemplate`

> En Sichat, crea `Backend/app/Models/SurveyTemplate.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Models;
>
> use Illuminate\Database\Eloquent\Model;
> use Illuminate\Database\Eloquent\Relations\HasMany;
>
> class SurveyTemplate extends Model
> {
>     protected $fillable = [
>         'slug',
>         'name',
>         'description',
>         'template_name',
>         'language_code',
>         'with_image',
>         'image_filename',
>         'questions_schema',
>         'is_active',
>     ];
>
>     protected $casts = [
>         'with_image' => 'boolean',
>         'is_active' => 'boolean',
>         'questions_schema' => 'array',
>     ];
>
>     public function respuestas(): HasMany
>     {
>         return $this->hasMany(RespuestaEncuesta::class, 'survey_template_id');
>     }
>
>     /**
>      * Devuelve la pregunta cuya 'key' coincide, o null. Se usa para mapear
>      * cada llave del response_json al texto + tipo + opciones de la pregunta.
>      */
>     public function findQuestion(string $key): ?array
>     {
>         foreach ($this->questions_schema ?? [] as $q) {
>             if (($q['key'] ?? null) === $key) {
>                 return $q;
>             }
>         }
>         return null;
>     }
> }
> ```

---

## Prompt 5 — Actualizar el modelo `RespuestaEncuesta`

> En Sichat, edita `Backend/app/Models/RespuestaEncuesta.php`. Hay que: (1) agregar los campos nuevos a `$fillable`, (2) agregar la relación `surveyTemplate`, (3) reescribir `guardarRespuestaEncuesta` para que use `flow_token` como mecanismo principal de correlación y caiga al `messageContext` solo como respaldo. Esto elimina los silent returns que hoy descartan respuestas cuando falta el contexto.
>
> Reemplaza el método `guardarRespuestaEncuesta` completo con la versión nueva, y agrega los cambios al header de la clase. El resto del archivo queda igual.
>
> **Cambio 1** — actualiza `$fillable` (reemplaza el bloque):
>
> ```php
> protected $fillable = [
>     'id_contacto',
>     'id_usuario',
>     'id_campaing',
>     'survey_template_id',
>     'flow_token',
>     'status',
>     'fb_message_id_encuesta',
>     'respuesta_encuesta',
>     'answered_at',
>     'created_at',
>     'updated_at',
> ];
>
> protected $casts = [
>     'answered_at' => 'datetime',
> ];
>
> public const STATUS_PENDING = 'pending';
> public const STATUS_COMPLETED = 'completed';
> ```
>
> **Cambio 2** — agrega la relación (cerca de las otras relaciones):
>
> ```php
> public function surveyTemplate()
> {
>     return $this->belongsTo(SurveyTemplate::class, 'survey_template_id');
> }
> ```
>
> **Cambio 3** — reemplaza COMPLETO el método `guardarRespuestaEncuesta` con:
>
> ```php
> public static function guardarRespuestaEncuesta($id_contacto, $json_response)
> {
>     try {
>         $responseJson = $json_response['interactive']['nfm_reply']['response_json'] ?? null;
>         if ($responseJson === null) {
>             Log::info('respuesta_encuesta.sin_response_json', ['contacto' => $id_contacto]);
>             return null;
>         }
>
>         // Decode (Meta lo manda como string JSON anidado en algunos casos).
>         $decoded = is_array($responseJson) ? $responseJson : (json_decode((string) $responseJson, true) ?? []);
>         $flowToken = $decoded['flow_token'] ?? null;
>
>         // Estrategia 1 (recomendada): resolver por flow_token UNICO que
>         // generamos al enviar. Esto es 1:1 envio<->respuesta.
>         if (is_string($flowToken) && $flowToken !== '' && $flowToken !== 'FLOW_TOKEN') {
>             $pending = self::where('flow_token', $flowToken)->first();
>             if ($pending) {
>                 $pending->respuesta_encuesta = json_encode($responseJson);
>                 $pending->status = self::STATUS_COMPLETED;
>                 $pending->answered_at = now();
>                 $pending->save();
>                 return $pending;
>             }
>             Log::warning('respuesta_encuesta.flow_token_sin_match', ['flow_token' => $flowToken]);
>         }
>
>         // Estrategia 2 (fallback legacy): resolver por context.id (mensaje
>         // original al que esta respondiendo). Sirve para encuestas viejas
>         // mandadas con FLOW_TOKEN literal.
>         $contextId = $json_response['context']['id'] ?? null;
>         if ($contextId) {
>             $messageContext = Message::where('fb_message_id', $contextId)->first();
>             if ($messageContext) {
>                 // Caso campania: campañas guardan en RespuestaEncuesta al enviar
>                 if ($messageContext->is_campign_messages) {
>                     $row = self::firstOrNew(
>                         ['fb_message_id_encuesta' => $messageContext->fb_message_id],
>                         [
>                             'id_contacto' => $id_contacto,
>                             'id_campaing' => $messageContext->campaign_id,
>                             'survey_template_id' => 1, // legacy
>                             'status' => self::STATUS_PENDING,
>                         ]
>                     );
>                     $row->respuesta_encuesta = json_encode($responseJson);
>                     $row->status = self::STATUS_COMPLETED;
>                     $row->answered_at = now();
>                     $row->save();
>                     return $row;
>                 }
>                 // Caso flow: el handler ya creo el pending al enviar
>                 $row = self::where('fb_message_id_encuesta', $messageContext->fb_message_id)->first();
>                 if ($row) {
>                     $row->respuesta_encuesta = json_encode($responseJson);
>                     $row->status = self::STATUS_COMPLETED;
>                     $row->answered_at = now();
>                     $row->save();
>                     return $row;
>                 }
>             }
>         }
>
>         // Si llegamos aqui, hay una respuesta huerfana. La persistimos para
>         // no perder el dato (antes habia silent return que la descartaba).
>         Log::warning('respuesta_encuesta.huerfana', [
>             'contacto' => $id_contacto,
>             'flow_token' => $flowToken,
>             'context_id' => $contextId,
>         ]);
>         return self::create([
>             'id_contacto' => $id_contacto,
>             'survey_template_id' => null, // no se pudo resolver
>             'flow_token' => null,
>             'status' => self::STATUS_COMPLETED,
>             'respuesta_encuesta' => json_encode($responseJson),
>             'answered_at' => now(),
>         ]);
>     } catch (\Exception $e) {
>         \Log::error('================Guardar Encuesta Error====================');
>         \Log::error($e);
>         \Log::error('================Fin Guardar Encuesta Error====================');
>         return null;
>     }
> }
> ```
>
> **Cambio importante de comportamiento**:
>
> - Antes, si no había `messageContext` se hacía `return;` silencioso y la respuesta se perdía. Ahora se persiste como huérfana con log warning, así no se pierden datos cuando algo va raro.
> - El doble `json_encode/json_decode` se respeta (`json_encode($responseJson)` es el primer encode; el reporte hace `json_decode(json_decode(...))` para deshacer ambos). Esto está documentado para que sea consciente, no accidental como hoy.

---

## Prompt 6 — Refactor del `SurveyNodeHandler`

> En Sichat, reescribe `Backend/app/Services/Flow/Handlers/SurveyNodeHandler.php` para que:
>
> 1. Resuelva la plantilla desde `survey_templates` por `survey_template_id` del payload (con fallback al template legacy id=1 si no viene).
> 2. Genere un `flow_token` UUID único por envío.
> 3. Cree el `RespuestaEncuesta` pending con ese `flow_token` y `survey_template_id`, para que el webhook pueda correlacionar.
>
> Reemplaza el archivo completo con:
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
>             $envelope = MessageEnvelope::text('[MOCK ENCUESTA] Aqui se enviaria la plantilla de encuesta de WhatsApp.');
>             $messageId = $this->sendOrFail($execution, $node, $envelope);
>             $this->tracker->recordSent($execution, $node, $envelope, $messageId);
>             return HandlerResult::advance();
>         }
>
>         $payload = $node->payload ?? [];
>
>         // Resolver plantilla: por id si el payload trae 'survey_template_id',
>         // si no, por slug 'satisfaccion_legacy', si no, primera activa.
>         $template = $this->resolveTemplate($payload);
>         if ($template === null) {
>             throw new FlowHandlerException('SurveyNodeHandler: no hay plantilla de encuesta activa', $node->id);
>         }
>
>         // Token unico por envio. Meta lo devuelve en nfm_reply.response_json.flow_token.
>         $flowToken = (string) Str::uuid();
>
>         $components = $this->buildComponents($template, $flowToken);
>         $envelope = MessageEnvelope::template(
>             $template->template_name,
>             $template->language_code,
>             $components,
>             ['display_text' => 'Encuesta: ' . $template->name],
>         );
>
>         $messageId = $this->sendOrFail($execution, $node, $envelope);
>         $this->tracker->recordSent($execution, $node, $envelope, $messageId);
>         $this->createSurveyResponse($execution, $messageId, $template->id, $flowToken);
>
>         return HandlerResult::advance();
>     }
>
>     private function resolveTemplate(array $payload): ?SurveyTemplate
>     {
>         $id = $payload['survey_template_id'] ?? null;
>         if ($id !== null) {
>             $tpl = SurveyTemplate::where('id', $id)->where('is_active', true)->first();
>             if ($tpl) return $tpl;
>         }
>
>         // Compatibilidad: si payload trae 'template_name' (antiguo), buscar por nombre.
>         $legacyName = $payload['template_name'] ?? null;
>         if ($legacyName) {
>             $tpl = SurveyTemplate::where('template_name', $legacyName)->where('is_active', true)->first();
>             if ($tpl) return $tpl;
>         }
>
>         // Fallback: legacy id=1.
>         return SurveyTemplate::where('id', 1)->where('is_active', true)->first()
>             ?? SurveyTemplate::where('is_active', true)->first();
>     }
>
>     private function buildComponents(SurveyTemplate $template, string $flowToken): array
>     {
>         $components = [];
>
>         if ($template->with_image && $template->image_filename) {
>             $components[] = [
>                 'type' => 'header',
>                 'parameters' => [[
>                     'type' => 'image',
>                     'image' => [
>                         'link' => config('app.url') . '/imagenes/' . $template->image_filename,
>                     ],
>                 ]],
>             ];
>         }
>
>         $components[] = [
>             'type' => 'button',
>             'sub_type' => 'flow',
>             'index' => '0',
>             'parameters' => [[
>                 'type' => 'action',
>                 'action' => [
>                     'flow_token' => $flowToken,
>                 ],
>             ]],
>         ];
>
>         return $components;
>     }
>
>     private function createSurveyResponse(FlowExecution $execution, string $messageId, int $templateId, string $flowToken): void
>     {
>         $contact = $execution->contact;
>         if ($contact === null) {
>             return;
>         }
>
>         $userId = RegistroConversacion::obtenerUltimaConversacion($contact->id);
>         RespuestaEncuesta::create([
>             'id_contacto' => $contact->id,
>             'id_campaing' => null,
>             'id_usuario' => $userId,
>             'survey_template_id' => $templateId,
>             'flow_token' => $flowToken,
>             'status' => RespuestaEncuesta::STATUS_PENDING,
>             'fb_message_id_encuesta' => $messageId,
>             'respuesta_encuesta' => null,
>             'created_at' => now(),
>         ]);
>     }
> }
> ```
>
> **Nota**: el handler ya no consulta `configs` para `nameSurvey`/`lenguageSurvey`/`withImagen` — todo eso vive ahora en `survey_templates`. La pantalla de Configuración legacy para esas keys puede quedar (no se va a romper), pero queda obsoleta. En la Tanda 2 se reemplaza por el CRUD de plantillas.

---

## Prompt 7 — Refactor del `SurveyForm.vue` del FlowMaker

> En Sichat (Frontend), reemplaza COMPLETO el archivo `Frontend/src/components/FlowBuilder/properties/forms/SurveyForm.vue`. Ya no se editan preguntas — se elige una plantilla del catálogo (que se carga del backend) y se previsualizan sus preguntas en read-only.
>
> Contenido:
>
> ```vue
> <template>
>     <div>
>         <v-select
>             :model-value="payload.survey_template_id"
>             :items="templates"
>             item-title="name"
>             item-value="id"
>             label="Plantilla de encuesta"
>             prepend-inner-icon="mdi-poll"
>             density="compact"
>             variant="outlined"
>             :loading="loadingTemplates"
>             :hint="selectedTemplate ? ('Template Meta: ' + selectedTemplate.template_name) : 'Selecciona una plantilla del catálogo'"
>             persistent-hint
>             @update:model-value="update('survey_template_id', $event)"
>         />
>
>         <v-alert v-if="!loadingTemplates && templates.length === 0" type="warning" variant="tonal" density="compact" class="mt-3">
>             No hay plantillas de encuesta cargadas. Agrega una desde
>             <strong>Encuestas → Plantillas</strong> (Tanda 2) o usando un seeder.
>         </v-alert>
>
>         <div v-if="selectedTemplate" class="mt-3">
>             <div class="text-caption text-grey mb-1">Preguntas de esta plantilla</div>
>             <div v-for="q in selectedTemplate.questions_schema || []" :key="q.key" class="question-preview pa-2 mb-2">
>                 <div class="d-flex align-center">
>                     <v-chip size="x-small" class="me-2">{{ q.type }}</v-chip>
>                     <span class="text-caption text-grey">{{ q.key }}</span>
>                 </div>
>                 <div class="text-body-2 mt-1">{{ q.text }}</div>
>             </div>
>         </div>
>
>         <v-alert v-if="selectedTemplate" type="info" variant="tonal" density="compact" class="mt-3">
>             Las pantallas reales de la encuesta están configuradas en Meta Business
>             como WhatsApp Flow. Aquí solo se indica el esquema para interpretar las
>             respuestas en reportes y dashboard.
>         </v-alert>
>     </div>
> </template>
>
> <script setup>
> import { ref, computed, onMounted } from 'vue'
> import axios from 'axios'
>
> const props = defineProps({ payload: { type: Object, default: () => ({}) } })
> const emit = defineEmits(['update:payload'])
>
> const templates = ref([])
> const loadingTemplates = ref(false)
>
> const selectedTemplate = computed(() =>
>     templates.value.find(t => t.id === props.payload.survey_template_id) || null
> )
>
> function update(field, value) {
>     emit('update:payload', { ...props.payload, [field]: value })
> }
>
> async function loadTemplates() {
>     loadingTemplates.value = true
>     try {
>         const { data } = await axios.get('/admin/survey-templates')
>         // Asume la estructura de ApiResponse: data.dataset o data.data
>         templates.value = data.dataset ?? data.data ?? data
>     } catch (e) {
>         templates.value = []
>     } finally {
>         loadingTemplates.value = false
>     }
> }
>
> onMounted(loadTemplates)
> </script>
>
> <style scoped>
> .question-preview {
>     border: 1px solid #e5e7eb;
>     border-radius: 6px;
>     background: #f9fafb;
> }
> </style>
> ```

---

## Prompt 8 — Endpoint mínimo de plantillas (read-only) + corrección del bug `list_reply`

> En Sichat, hay que hacer dos cosas en este prompt:
>
> **Cambio A** — Crear un endpoint mínimo `GET /admin/survey-templates` que el SurveyForm consume. La Tanda 2 lo va a expandir a CRUD completo; por ahora basta el list.
>
> Crea `Backend/app/Http/Controllers/Admin/SurveyTemplateController.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Http\Controllers\Admin;
>
> use App\Http\Controllers\Controller;
> use App\Http\Helpers\ApiResponse;
> use App\Models\SurveyTemplate;
>
> class SurveyTemplateController extends Controller
> {
>     public function index()
>     {
>         $templates = SurveyTemplate::where('is_active', true)
>             ->orderBy('name')
>             ->get();
>
>         return ApiResponse::response('success', 'OK', $templates, 200);
>     }
> }
> ```
>
> Registra la ruta. Sichat tiene rutas admin en `Backend/routes/Admin/`. Crea `Backend/routes/Admin/RoutesSurveyTemplates.php`:
>
> ```php
> <?php
>
> use App\Http\Controllers\Admin\SurveyTemplateController;
> use Illuminate\Support\Facades\Route;
>
> Route::prefix('admin')->group(function () {
>     Route::get('/survey-templates', [SurveyTemplateController::class, 'index']);
> });
> ```
>
> **Importante**: en sichat los archivos `Routes*.php` de `Backend/routes/Admin/` NO se cargan automáticamente — se requieren explícitamente en `Backend/routes/api.php`. Abre ese archivo y, junto a las otras líneas `require __DIR__ . '/Admin/RoutesXxx.php';` (cerca de la línea 47, después de `RoutesMicrosipArticulos.php`), agrega:
>
> ```php
> require __DIR__ . '/Admin/RoutesSurveyTemplates.php';
> ```
>
> Verifica con: `php artisan route:list | grep survey-templates`. Debe aparecer `GET api/admin/survey-templates`.
>
> **Cambio B** — Corregir el bug del `list_reply` en `Backend/app/Http/Controllers/WhatsappWebhookController.php` línea ~301. El `elseif` actual procesa **tanto** `nfm_reply` como `list_reply` con el mismo código de `guardarRespuestaEncuesta`, pero los `list_reply` no son encuestas y eso ensucia la tabla.
>
> Localiza el bloque:
>
> ```php
> } elseif ($value['messages'][0]['interactive']['type'] == 'nfm_reply' || $value['messages'][0]['interactive']['type'] == 'list_reply') {
>     // Procesar respuestas a encuestas
>     ...
> }
> ```
>
> Reemplázalo por:
>
> ```php
> } elseif ($value['messages'][0]['interactive']['type'] == 'nfm_reply') {
>     // Procesar respuestas a encuestas (solo nfm_reply; list_reply ya se
>     // manejo arriba como seleccion de consultor, no como encuesta).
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
>
> El cambio es solo quitar `|| ... == 'list_reply'` de la condición.

---

## Prompt 9 — Refactor del `ReportesController::exportarEncuestas`

> En Sichat, el método `exportarEncuestas` en `Backend/app/Http/Controllers/ReportesController.php` tiene un array `$preguntas` hardcodeado con keys `screen_0__0` a `screen_4__0`. Hay que reemplazarlo por una lectura desde el `SurveyTemplate` asociado a cada `RespuestaEncuesta`.
>
> Localiza el método `public function exportarEncuestas(Request $request, $formato)`. Reemplázalo completo (todo el método, desde la firma hasta el cierre `}`):
>
> ```php
> public function exportarEncuestas(Request $request, $formato)
> {
>     $consultor = $request->usuario_id ? User::find($request->usuario_id) : null;
>     $fechaInicio = $request->fecha_inicio;
>     $fechaFin = $request->fecha_fin;
>
>     $query = RespuestaEncuesta::with(['surveyTemplate', 'contacto'])
>         ->whereDate('created_at', '>=', $fechaInicio)
>         ->whereDate('created_at', '<=', $fechaFin)
>         ->whereNotNull('respuesta_encuesta');
>
>     if (!$consultor) {
>         $query->whereNull('id_campaing');
>     } else {
>         $query->where('id_usuario', $request->usuario_id);
>     }
>
>     $encuestas = $query->get();
>
>     // Por cada encuesta, mapeamos su response_json contra el questions_schema
>     // de SU survey_template. Esto reemplaza el array $preguntas hardcoded.
>     $respuestas = [];
>     foreach ($encuestas as $encuesta) {
>         $respuesta = json_decode(json_decode($encuesta->respuesta_encuesta), true);
>         if (!is_array($respuesta)) {
>             continue;
>         }
>
>         // Esquema: del template asociado, o del legacy si no hay template.
>         $schema = $encuesta->surveyTemplate?->questions_schema
>             ?? \App\Models\SurveyTemplate::find(1)?->questions_schema
>             ?? [];
>         // Indexar por key para lookup O(1)
>         $schemaByKey = [];
>         foreach ($schema as $q) {
>             $schemaByKey[$q['key'] ?? ''] = $q;
>         }
>
>         $encuesta_data = new \stdClass;
>         $encuesta_data->nombre = $encuesta->contacto->name ?? '(sin nombre)';
>         $encuesta_data->fecha = $encuesta->created_at;
>         $encuesta_data->respuestas = [];
>
>         foreach ($respuesta as $clave => $valor) {
>             if ($clave === 'flow_token') continue; // descartar token
>             if (!isset($schemaByKey[$clave])) continue; // pregunta desconocida
>             $pregunta = $schemaByKey[$clave];
>             $type = $pregunta['type'] ?? 'text';
>
>             $value = new \stdClass;
>             $value->pregunta = $pregunta['text'] ?? $clave;
>
>             if ($type === 'radio' || $type === 'rating' || $type === 'text' || $type === 'number') {
>                 $value->respuesta = self::limpiarValor(is_array($valor) ? ($valor[0] ?? '') : $valor);
>             } elseif ($type === 'check') {
>                 // check: viene como array de seleccionados; mostramos el primero (compat legacy)
>                 $value->respuesta = self::limpiarValor(is_array($valor) ? ($valor[0] ?? '') : $valor);
>             } else {
>                 continue;
>             }
>
>             $encuesta_data->respuestas[] = $value;
>         }
>
>         $respuestas[] = $encuesta_data;
>     }
>
>     if ($formato === 'excel') {
>         return HelpersReportesController::exportarEncuestasExcel($consultor, $encuestas, $fechaInicio, $fechaFin);
>     } else {
>         return HelpersReportesController::exportarEncuestasPDF($consultor, $encuestas, $fechaInicio, $fechaFin);
>     }
> }
> ```
>
> **Importante**:
>
> - Mantiene la firma exacta y el `return` igual (Excel/PDF) para no romper los helpers `HelpersReportesController::exportarEncuestasExcel/PDF` ni los blade `encuestas_excel.blade.php` / `encuestas_pdf.blade.php`. Esos helpers reciben las mismas variables que antes.
> - Los blade siguen iterando los datos como antes; nada en la vista cambia. La encuesta legacy migrada por seeder hace que los reportes históricos sigan luciendo idénticos.
> - Si en el futuro quieres que los blade muestren preguntas de plantillas distintas (no solo la legacy), ahí sí toca actualizarlos. En esta tanda no.

---

## Prompt 10 — Catálogo del FlowBuilder

> En Sichat, el catálogo de nodos del FlowBuilder vive en `Backend/app/Http/Controllers/Admin/FlowBuilderController.php` (método `buildNodeCatalog`). Hoy, el nodo de encuesta se registra cerca de la línea 513 así:
>
> ```php
> ['type' => FlowNode::TYPE_SURVEY, 'label' => 'Encuesta', 'icon' => 'mdi-poll', 'defaultPayload' => ['template_name' => 'encuesta_sibot', 'questions' => []]],
> ```
>
> El `defaultPayload` está obsoleto (mete `template_name` y `questions`, que el handler nuevo ya no usa). Reemplaza esa línea por:
>
> ```php
> ['type' => FlowNode::TYPE_SURVEY, 'label' => 'Encuesta', 'icon' => 'mdi-poll', 'defaultPayload' => ['survey_template_id' => null]],
> ```
>
> Cuando el vendedor arrastre un nodo Encuesta nuevo, el `SurveyForm.vue` (Prompt 7) cargará las plantillas del backend y el vendedor selecciona la que quiere.

---

## Prompt 11 — Smoke test

> Verifica que la Tanda 1 quedó correcta:
>
> 1. `php artisan migrate` corrió sin errores, agregando `survey_templates` y las columnas nuevas a `respuestas_encuestas`.
> 2. `php artisan db:seed --class=Database\\Seeders\\SurveyTemplateLegacySeeder` inserta el template legacy con id=1, hace backfill en `respuestas_encuestas.survey_template_id`, y marca las contestadas como `completed`.
> 3. `php artisan tinker`:
>    ```php
>    \App\Models\SurveyTemplate::count();                                       // 1
>    \App\Models\SurveyTemplate::find(1)->questions_schema;                     // array con 5 preguntas
>    \App\Models\RespuestaEncuesta::whereNull('survey_template_id')->count();   // 0
>    \App\Models\RespuestaEncuesta::whereNotNull('respuesta_encuesta')->where('status', 'completed')->count(); // = total contestadas
>    ```
> 4. `php artisan route:list | grep survey-templates` muestra `GET /admin/survey-templates`.
> 5. Frontend: abre el FlowBuilder, arrastra un nodo "Encuesta". En el panel de propiedades debe aparecer el selector "Plantilla de encuesta" cargando "Encuesta de satisfacción (legacy)". Selecciónala. Al guardar el flow y volver a abrirlo, el nodo debe persistir `survey_template_id: 1`.
> 6. Frontend Reportes: abre `/reportes`, tab Encuesta, rango con fechas que cubran respuestas existentes, exporta a Excel y a PDF. Ambos deben verse IDÉNTICOS a antes del refactor (las preguntas siguen siendo las 5 del legacy).
> 7. Prueba end-to-end (si tienes ambiente con Meta): ejecuta un flow que llegue al nodo Encuesta. Revisa la BD: `respuestas_encuestas` debe tener una fila nueva con `flow_token` = UUID, `survey_template_id` = 1, `status` = 'pending'. Cuando el cliente responda, la misma fila debe pasar a `status` = 'completed' con `answered_at` y `respuesta_encuesta` llenos.
> 8. Verifica que las respuestas a interactive lists (selección de consultor, por ejemplo) ya NO se intentan guardar como encuesta. El log `respuesta_encuesta.sin_response_json` no debe aparecer cada vez que alguien aprieta un list_reply (debe ser raro o cero).

---

## Notas finales de la Tanda 1

- **Backward compatible**: ningún dato viejo se pierde. Las respuestas viejas quedan en `survey_template_id = 1` (legacy) y los reportes existentes lucen igual.
- **El `flow_token` UUID es el cambio más importante de robustez**: a partir de ahora, la correlación respuesta↔envío es 1:1 garantizada, no dependes del `context.id` que a veces falla.
- **La config legacy en `configs`** (`nameSurvey`, `lenguageSurvey`, `withImagen`, `imagenEncuesta`) ya no se usa para envío de encuestas nuevas — solo se leyó UNA vez en el seeder para crear el template legacy. Esas filas en `configs` pueden quedarse hasta la Tanda 2, donde el CRUD las hace obsoletas y se pueden borrar.
- **Las campañas siguen funcionando** porque el fallback por `context.id` cubre el caso `is_campign_messages`. Las campañas que ya creaban `RespuestaEncuesta` al enviar siguen funcionando idénticas.
- **Lo que viene en Tanda 2**: panel CRUD de plantillas (`/encuestas/plantillas`) para que el admin pueda crear plantillas nuevas, editar sus preguntas/opciones, y dejarlas listas para ser seleccionadas en el FlowBuilder.
- **Lo que viene en Tanda 3**: sección "Encuestas" en el sidebar con dashboard de KPIs + gráficas chart.js, listado de respuestas por plantilla, filtros y exportación.

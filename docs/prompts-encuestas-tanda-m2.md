# Tanda M2 — Segmentación por bot_phone

## Objetivo

Permitir filtrar el dashboard de encuestas por número de WhatsApp (bot_phone). En cuentas multi-número (ej. ventas y soporte), poder ver "¿cómo nos fue en cada uno?" por separado.

## Diseño aplicado (confirmado contigo)

- **Agregar columna `bot_phone_id`** a `respuestas_encuestas` (no derivar con JOIN cada vez).
- **Backfill desde `messages`** vía `fb_message_id_encuesta` → `messages.fb_message_id` → `messages.bot_phone_id`.
- **Sin FK formal** (siguiendo la convención del repo para `messages` que es tabla legacy, y por consistencia con `survey_template_id` que tampoco tiene FK).
- **Selector en la toolbar del dashboard**, oculto si solo hay un BotPhoneNumber (evita ruido).

---

## Prompt M2.1 — Migración: columna + backfill

> En Sichat, crea una migración aditiva sobre `respuestas_encuestas` que agrega la columna `bot_phone_id` y la rellena desde `messages` para los datos históricos.
>
> Crea `Backend/database/migrations/{timestamp}_add_bot_phone_id_to_respuestas_encuestas.php`:
>
> ```php
> <?php
>
> use Illuminate\Database\Migrations\Migration;
> use Illuminate\Database\Schema\Blueprint;
> use Illuminate\Support\Facades\DB;
> use Illuminate\Support\Facades\Schema;
>
> return new class extends Migration
> {
>     public function up(): void
>     {
>         Schema::table('respuestas_encuestas', function (Blueprint $t) {
>             // Sin FK por consistencia con survey_template_id (Tanda 1) y
>             // porque messages es tabla legacy sin migration create.
>             $t->unsignedBigInteger('bot_phone_id')->nullable()->after('survey_template_id');
>             $t->index(['bot_phone_id', 'survey_template_id'], 'respuestas_bot_template_idx');
>         });
>
>         // Backfill desde messages. La unica forma es matchear contra
>         // messages.fb_message_id usando el fb_message_id_encuesta que ya
>         // tenemos guardado en respuestas_encuestas.
>         //
>         // Una sola query con JOIN. respuestas_encuestas tipicamente tiene
>         // pocos miles de filas; messages tiene mas pero el WHERE limita.
>         DB::statement("
>             UPDATE respuestas_encuestas r
>             INNER JOIN messages m ON m.fb_message_id = r.fb_message_id_encuesta
>             SET r.bot_phone_id = m.bot_phone_id
>             WHERE r.bot_phone_id IS NULL
>               AND m.bot_phone_id IS NOT NULL
>         ");
>     }
>
>     public function down(): void
>     {
>         Schema::table('respuestas_encuestas', function (Blueprint $t) {
>             $t->dropIndex('respuestas_bot_template_idx');
>             $t->dropColumn('bot_phone_id');
>         });
>     }
> };
> ```
>
> Después corre:
>
> ```bash
> php artisan migrate
> ```
>
> El backfill es idempotente (`WHERE r.bot_phone_id IS NULL`). Si por alguna razón hay que re-correrlo, no duplica nada.
>
> **Si te preocupa el lock por tamaño de tabla** (improbable en producción típica con <50k respuestas), puedes alternar la query del backfill por una versión chunked. Avísame y te paso la variante.

---

## Prompt M2.2 — Actualizar modelo y handler

> En Sichat, dos cambios pequeños para que las respuestas NUEVAS lleven `bot_phone_id` desde el momento de creación.
>
> **Cambio 1** — `Backend/app/Models/RespuestaEncuesta.php`. Agrega `bot_phone_id` al `$fillable`. Ubicación: junto a `survey_template_id`:
>
> ```php
> protected $fillable = [
>     'id_contacto',
>     'id_usuario',
>     'id_campaing',
>     'survey_template_id',
>     'bot_phone_id',           // <-- nuevo
>     'flow_token',
>     'status',
>     'fb_message_id_encuesta',
>     'respuesta_encuesta',
>     'answered_at',
>     'created_at',
>     'updated_at',
> ];
> ```
>
> Y agrega la relación (opcional, útil para el modelo pero no se usa en backend ahora). Junto a las otras relaciones:
>
> ```php
> public function botPhone()
> {
>     return $this->belongsTo(\App\Models\BotPhoneNumber::class, 'bot_phone_id');
> }
> ```
>
> **Cambio 2** — `Backend/app/Services/Flow/Handlers/SurveyNodeHandler.php`. En el método `createSurveyResponse`, agrega `bot_phone_id` al array de creación. Localiza el bloque `RespuestaEncuesta::create([...])` y modifícalo así:
>
> ```php
> private function createSurveyResponse(FlowExecution $execution, string $messageId, int $templateId, string $flowToken): void
> {
>     $contact = $execution->contact;
>     if ($contact === null) {
>         return;
>     }
>
>     $userId = RegistroConversacion::obtenerUltimaConversacion($contact->id);
>     RespuestaEncuesta::create([
>         'id_contacto' => $contact->id,
>         'id_campaing' => null,
>         'id_usuario' => $userId,
>         'survey_template_id' => $templateId,
>         'bot_phone_id' => $execution->bot_phone_id,  // <-- nuevo
>         'flow_token' => $flowToken,
>         'status' => RespuestaEncuesta::STATUS_PENDING,
>         'fb_message_id_encuesta' => $messageId,
>         'respuesta_encuesta' => null,
>         'created_at' => now(),
>     ]);
> }
> ```
>
> `flow_executions.bot_phone_id` ya existe (lo confirmé en el código vigente, migración `2026_05_19_120001`). Si la ejecución no lo tiene (caso legacy), queda como null y el filtro del dashboard lo trata bien.

---

## Prompt M2.3 — Endpoints aceptan filtro `bot_phone_id`

> En Sichat, hay que actualizar:
>
> 1. El `SurveyAnalyticsService::buildDashboard` para que filtre por `bot_phone_id`.
> 2. Los endpoints `analytics` y `responses` del `SurveyTemplateController` para que acepten y pasen el parámetro.
>
> **Cambio 1** — `Backend/app/Services/Surveys/SurveyAnalyticsService.php`. Localiza la query base `$base` dentro de `buildDashboard`:
>
> ```php
> $base = RespuestaEncuesta::where('survey_template_id', $template->id)
>     ->whereBetween('created_at', [$from, $to])
>     ->when($userId, fn ($q) => $q->where('id_usuario', $userId));
> ```
>
> Reemplázala por (agrega el filtro `bot_phone_id`):
>
> ```php
> $botPhoneId = $filters['bot_phone_id'] ?? null;
>
> $base = RespuestaEncuesta::where('survey_template_id', $template->id)
>     ->whereBetween('created_at', [$from, $to])
>     ->when($userId, fn ($q) => $q->where('id_usuario', $userId))
>     ->when($botPhoneId, fn ($q) => $q->where('bot_phone_id', $botPhoneId));
> ```
>
> (La línea `$userId = $filters['user_id'] ?? null;` ya existe arriba; deja la del `botPhoneId` justo después.)
>
> **Cambio 2** — `Backend/app/Http/Controllers/Admin/SurveyTemplateController.php`. En el método `analytics`, agrega `bot_phone_id` a las validaciones:
>
> ```php
> $filters = $request->validate([
>     'from' => 'nullable|date',
>     'to' => 'nullable|date',
>     'user_id' => 'nullable|integer|exists:users,id',
>     'bot_phone_id' => 'nullable|integer|exists:bot_phone_numbers,id',  // <-- nuevo
> ]);
> ```
>
> Y en el método `responses`, agrega tanto la validación como el filtro al query builder:
>
> ```php
> $validated = $request->validate([
>     'from' => 'nullable|date',
>     'to' => 'nullable|date',
>     'user_id' => 'nullable|integer|exists:users,id',
>     'bot_phone_id' => 'nullable|integer|exists:bot_phone_numbers,id',  // <-- nuevo
>     'status' => 'nullable|string|in:pending,completed',
>     'page' => 'nullable|integer|min:1',
>     'per_page' => 'nullable|integer|min:1|max:100',
> ]);
> ```
>
> Y en el chain de `$query`, agrega el `when` junto a los otros (después del de `user_id`):
>
> ```php
> ->when(!empty($validated['bot_phone_id']), fn ($q) => $q->where('bot_phone_id', $validated['bot_phone_id']))
> ```

---

## Prompt M2.4 — Selector de BotPhone en el dashboard

> En Sichat (Frontend), edita `Frontend/src/views/Admin/Encuestas.vue`. Hay que:
>
> 1. Cargar la lista de bot_phones al montar.
> 2. Agregar selector en la toolbar (oculto si hay <=1 bot_phone).
> 3. Incluir `bot_phone_id` en los filtros enviados.
>
> **Cambio 1** — En el `<script setup>`, agrega un ref para los bot_phones y el filtro. Cerca de `consultores`:
>
> ```js
> const botPhones = ref([])
> ```
>
> Y agrega `bot_phone_id` a `dashFilters`:
>
> ```js
> const dashFilters = ref({
>     from: defaultFromDate(),
>     to: defaultToDate(),
>     user_id: null,
>     bot_phone_id: null,  // <-- nuevo
> })
> ```
>
> **Cambio 2** — Agrega función para cargar bot_phones. Junto a `loadConsultores`:
>
> ```js
> async function loadBotPhones() {
>     try {
>         const { data } = await axios.get('/admin/bot-phone-numbers')
>         // Este endpoint devuelve {data: [...]} (no usa ApiResponse::response).
>         botPhones.value = data.data ?? []
>     } catch (e) {
>         botPhones.value = []
>     }
> }
> ```
>
> Y en el `onMounted`, agrega la llamada:
>
> ```js
> onMounted(() => {
>     loadConsultores()
>     loadBotPhones()
> })
> ```
>
> **Cambio 3** — Agrega `bot_phone_id` al `watch` que dispara recargas. Localiza el watch existente:
>
> ```js
> watch([dashTemplateId, () => dashFilters.value.from, () => dashFilters.value.to, () => dashFilters.value.user_id], loadDashboard)
> ```
>
> Reemplázalo por:
>
> ```js
> watch([
>     dashTemplateId,
>     () => dashFilters.value.from,
>     () => dashFilters.value.to,
>     () => dashFilters.value.user_id,
>     () => dashFilters.value.bot_phone_id,
> ], loadDashboard)
> ```
>
> **Cambio 4** — Asegurar que el filtro va al backend. En las funciones `loadDashboard` y `loadResponses`, los `params` ya hacen spread de `dashFilters.value`, así que automáticamente incluyen `bot_phone_id`. Pero hay un detalle: hoy hacen `delete params.user_id` si está vacío para no mandar `null`. Hay que hacer lo mismo con `bot_phone_id`. Localiza y modifica:
>
> ```js
> // En loadDashboard
> const params = { ...dashFilters.value }
> if (!params.user_id) delete params.user_id
> if (!params.bot_phone_id) delete params.bot_phone_id  // <-- nuevo
> ```
>
> Mismo cambio en `loadResponses`:
>
> ```js
> const params = {
>     ...dashFilters.value,
>     page: responsesPage.value,
>     per_page: 20,
> }
> if (!params.user_id) delete params.user_id
> if (!params.bot_phone_id) delete params.bot_phone_id  // <-- nuevo
> ```
>
> **Cambio 5** — Agregar el selector en la toolbar del template. Localiza el `<v-autocomplete>` del consultor en la `<v-window-item value="dashboard">`:
>
> ```html
> <v-autocomplete
>     v-model="dashFilters.user_id"
>     :items="consultores"
>     ...
> />
> ```
>
> Y AGREGA INMEDIATAMENTE DESPUÉS, antes del `<v-spacer />`:
>
> ```html
> <v-autocomplete
>     v-if="botPhones.length > 1"
>     v-model="dashFilters.bot_phone_id"
>     :items="botPhones"
>     item-title="label"
>     item-value="id"
>     label="Número WhatsApp"
>     prepend-inner-icon="mdi-whatsapp"
>     variant="outlined"
>     density="comfortable"
>     rounded="lg"
>     hide-details
>     clearable
>     style="min-width: 200px"
> />
> ```
>
> El `v-if="botPhones.length > 1"` oculta el selector cuando hay solo un número (o ninguno), evitando UI ruidosa en cuentas single-tenant.
>
> **Cambio 6** — Pasar `bot_phone_id` al exportar Excel. Localiza la función `exportarExcel`:
>
> ```js
> function exportarExcel() {
>     if (!dashTemplate.value) return
>     const payload = {
>         fecha_inicio: dashFilters.value.from,
>         fecha_fin: dashFilters.value.to,
>         usuario_id: dashFilters.value.user_id || null,
>     }
>     ...
> }
> ```
>
> El endpoint legacy `/exportar/encuestas/excel` no acepta `bot_phone_id` (es código que viene de antes). **Por consistencia visual, deja el exportar como está**: el Excel del legacy filtra por consultor pero no por bot_phone. Es trade-off aceptable. Si en el futuro lo necesitas, hay que tocar `ReportesController::exportarEncuestas` para que también acepte el filtro.
>
> Si quieres que el exportar respete el filtro de bot_phone también, **avísame y te lo paso en un mini-parche al endpoint legacy** (es agregar un `->where('bot_phone_id', $request->bot_phone_id)` cuando viene).

---

## Prompt M2.5 — Smoke test M2

> Verifica que Tanda M2 quedó funcional:
>
> 1. **Migración aplicada**: `php artisan tinker`:
>    ```php
>    \Schema::hasColumn('respuestas_encuestas', 'bot_phone_id'); // true
>    ```
>
> 2. **Backfill funcionó**: tinker:
>    ```php
>    // Cuántas respuestas tienen bot_phone_id resuelto vs cuántas siguen null
>    \App\Models\RespuestaEncuesta::whereNotNull('bot_phone_id')->count();
>    \App\Models\RespuestaEncuesta::whereNull('bot_phone_id')->count();
>    ```
>    Las que quedan null son las que su `fb_message_id_encuesta` ya no tiene `Message` correspondiente (mensajes borrados o de antes de que existiera `messages.bot_phone_id`). Eso es esperado.
>
> 3. **Si tienes solo 1 BotPhoneNumber**: el selector NO debe aparecer en el dashboard. La UI queda como hoy.
>
> 4. **Crea un segundo BotPhoneNumber** (vía Configuración → Web Hook o vía tinker):
>    ```php
>    \App\Models\BotPhoneNumber::create([
>        'label' => 'Soporte (prueba)',
>        'phone_number_id' => 'fake_for_test',
>        'display_number' => '+52 1 555 0000',
>        'is_active' => false, // para no usarlo realmente
>    ]);
>    ```
>    Recarga el dashboard. **Ahora SÍ debe aparecer el selector "Número WhatsApp"**.
>
> 5. **Filtra por el número de pruebas** (con 0 respuestas). KPIs deben ir a cero, gráficas vacías, tabla vacía.
>
> 6. **Filtra por el número real** (donde están las respuestas históricas). Datos vuelven a aparecer.
>
> 7. **Limpia el filtro**. Vuelven todas las respuestas (de cualquier bot_phone, incluyendo null).
>
> 8. **Smoke test del handler** (si tienes un flow ejecutable con encuesta): dispara el flow desde el bot principal. Una respuesta nueva debe llegar a `respuestas_encuestas` con `bot_phone_id` poblado desde el `flow_executions.bot_phone_id`. Verifica:
>    ```php
>    \App\Models\RespuestaEncuesta::latest('id')->first()->bot_phone_id;
>    // Debe coincidir con \App\Models\Flow\FlowExecution::find(...)->bot_phone_id
>    ```
>
> 9. **Combina filtros**: bot_phone + consultor + rango de fechas. Todo debe componer correctamente (el `when()` del query builder garantiza que solo se aplican los que vienen no-vacíos).
>
> 10. **Borra el BotPhoneNumber de prueba** después del smoke (si lo creaste solo para esto).

---

## Notas finales Tanda M2

- **Backfill idempotente**: el `WHERE r.bot_phone_id IS NULL` garantiza que re-correr la migración no duplica nada.
- **Respuestas sin bot_phone**: si después del backfill quedan filas con `bot_phone_id = NULL`, es porque su `Message` correspondiente fue borrado o no tenía `bot_phone_id` poblado en su momento. Cuando el dashboard NO tiene filtro de bot_phone, esas filas aparecen normalmente. Cuando SÍ se filtra, quedan excluidas — comportamiento correcto.
- **Performance**: el `WHERE bot_phone_id = X AND survey_template_id = Y` usa el índice compuesto `respuestas_bot_template_idx` creado en la migración. Rápido incluso con millones de filas.
- **Sin breaking changes**: el filtro es opcional. Plantillas, dashboard y exportar siguen funcionando idénticos si el filtro no se manda.
- **Exportar Excel**: NO respeta el filtro de bot_phone en esta tanda (es código legacy). Si lo necesitas, te paso un mini-parche.
- **Lo que viene en Tanda M3**: comparar dos períodos lado a lado. La compatibilidad con M2 va a ser automática porque el `bot_phone_id` se pasa a ambas llamadas paralelas del analytics.

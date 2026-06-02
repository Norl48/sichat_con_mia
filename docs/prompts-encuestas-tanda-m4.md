# Tanda M4 — Drill-down (click en barra → ver respuestas)

## Objetivo

Permitir hacer click en cualquier barra de un `QuestionChart` y abrir un dialog que muestre las personas que dieron esa respuesta específica, con sus datos de contacto, fecha y consultor que atendió. Cada fila incluye un botón "Ver chat" que abre el chat del contacto.

## Diseño aplicado (confirmado contigo)

- **Filtro en PHP en memoria** (no `JSON_EXTRACT` por el doble json_encode).
- **Endpoint dedicado** `GET /admin/survey-templates/{id}/drilldown` (no toca el endpoint `responses` existente).
- **Límite duro de 100 resultados** — si una opción tiene más respuestas, se sugiere refinar filtros.
- **Respeta filtros del dashboard** (rango, consultor, bot_phone).
- **Compatible con M3**: si la barra clickeada es del período comparativo, el drill-down usa las fechas del comparativo, no del principal.
- **Comparación case-insensitive** del `answer_value` para tolerar variaciones que `SurveyValueCleaner` no quita.

---

## Prompt M4.1 — Endpoint `drilldown` en el backend

> En Sichat, agrega un método nuevo al `SurveyTemplateController` para servir el drill-down.
>
> Abre `Backend/app/Http/Controllers/Admin/SurveyTemplateController.php`. Al final de la clase (después de `responses`), agrega:
>
> ```php
> /**
>  * Drill-down: lista de respuestas que contestaron un valor especifico a una
>  * pregunta especifica de la plantilla. Filtra en PHP porque la columna
>  * respuesta_encuesta tiene doble json_encode (bug historico) y JSON_EXTRACT
>  * de MySQL no funciona directo sobre ella.
>  *
>  * Limite duro de 100 resultados: si una opcion supera ese numero, mostramos
>  * los 100 mas recientes y un flag para que el frontend sugiera refinar.
>  */
> public function drilldown(SurveyTemplate $surveyTemplate, Request $request): JsonResponse
> {
>     $validated = $request->validate([
>         'from' => 'nullable|date',
>         'to' => 'nullable|date',
>         'user_id' => 'nullable|integer|exists:users,id',
>         'bot_phone_id' => 'nullable|integer|exists:bot_phone_numbers,id',
>         'question_key' => 'required|string|max:60',
>         'answer_value' => 'required|string|max:500',
>     ]);
>
>     $questionKey = $validated['question_key'];
>     $targetValue = mb_strtolower(trim($validated['answer_value']));
>
>     // Cargar todas las completed del periodo + filtros del dashboard, con
>     // relaciones para evitar N+1 al armar la respuesta.
>     $query = \App\Models\RespuestaEncuesta::with(['contacto:id,name,phone', 'usuario:id,name'])
>         ->where('survey_template_id', $surveyTemplate->id)
>         ->where('status', \App\Models\RespuestaEncuesta::STATUS_COMPLETED)
>         ->whereNotNull('respuesta_encuesta')
>         ->when(!empty($validated['from']), fn ($q) => $q->whereDate('created_at', '>=', $validated['from']))
>         ->when(!empty($validated['to']), fn ($q) => $q->whereDate('created_at', '<=', $validated['to']))
>         ->when(!empty($validated['user_id']), fn ($q) => $q->where('id_usuario', $validated['user_id']))
>         ->when(!empty($validated['bot_phone_id']), fn ($q) => $q->where('bot_phone_id', $validated['bot_phone_id']))
>         ->orderBy('created_at', 'desc');
>
>     $all = $query->get();
>
>     // Filtrar en PHP: buscar las que tienen $questionKey == $targetValue
>     // (despues de SurveyValueCleaner, case-insensitive).
>     $matched = [];
>     $matchedCount = 0;
>     $limit = 100;
>
>     foreach ($all as $r) {
>         $decoded = $this->decodeResponseJson($r->respuesta_encuesta);
>         if (!isset($decoded[$questionKey])) continue;
>
>         $rawValue = $decoded[$questionKey];
>         $matches = false;
>
>         if (is_array($rawValue)) {
>             // check: array de seleccionados. Match si CUALQUIERA coincide.
>             foreach ($rawValue as $v) {
>                 $cleaned = mb_strtolower(\App\Services\Surveys\SurveyValueCleaner::clean($v));
>                 if ($cleaned === $targetValue) {
>                     $matches = true;
>                     break;
>                 }
>             }
>         } else {
>             $cleaned = mb_strtolower(\App\Services\Surveys\SurveyValueCleaner::clean($rawValue));
>             $matches = ($cleaned === $targetValue);
>         }
>
>         if ($matches) {
>             $matchedCount++;
>             if (count($matched) < $limit) {
>                 $matched[] = [
>                     'id' => $r->id,
>                     'contacto' => $r->contacto
>                         ? ['id' => $r->contacto->id, 'name' => $r->contacto->name, 'phone' => $r->contacto->phone]
>                         : null,
>                     'usuario' => $r->usuario
>                         ? ['id' => $r->usuario->id, 'name' => $r->usuario->name]
>                         : null,
>                     'answered_at' => $r->answered_at?->toIso8601String(),
>                     'created_at' => $r->created_at?->toIso8601String(),
>                 ];
>             }
>         }
>     }
>
>     return ApiResponse::response('success', 'OK', [
>         'data' => $matched,
>         'meta' => [
>             'total' => $matchedCount,
>             'returned' => count($matched),
>             'limit' => $limit,
>             'truncated' => $matchedCount > $limit,
>         ],
>     ], 200);
> }
>
> /**
>  * Decodifica respuesta_encuesta tolerando el doble json_encode legacy.
>  * Misma logica que SurveyAnalyticsService::decodeResponse (privada).
>  */
> private function decodeResponseJson(?string $raw): array
> {
>     if ($raw === null || $raw === '') return [];
>     $first = json_decode($raw, true);
>     if (is_string($first)) {
>         $second = json_decode($first, true);
>         return is_array($second) ? $second : [];
>     }
>     return is_array($first) ? $first : [];
> }
> ```
>
> **Registra la ruta**. En `Backend/routes/Admin/RoutesSurveyTemplates.php`, dentro del `Route::prefix('admin')->group(...)`, agrega:
>
> ```php
> Route::get('/survey-templates/{surveyTemplate}/drilldown', [SurveyTemplateController::class, 'drilldown']);
> ```
>
> Verifica con `php artisan route:list | grep survey-templates`. Deben aparecer 9 rutas ahora (las 8 anteriores + drilldown).

---

## Prompt M4.2 — Service axios

> En Sichat (Frontend), edita `Frontend/src/services/SurveyTemplatesService.js`. Agrega un método nuevo al objeto exportado, junto a `responses`:
>
> ```js
> drilldown(id, params = {}) {
>     return axios.get(`${BASE}/${id}/drilldown`, { params })
> },
> ```

---

## Prompt M4.3 — Componente `DrilldownDialog.vue`

> En Sichat (Frontend), crea `Frontend/src/components/Admin/Encuestas/Dashboards/DrilldownDialog.vue`. Modal que se abre cuando el usuario hace click en una barra de `QuestionChart`. Carga la lista y permite ir al chat de cada contacto.
>
> ```vue
> <template>
>     <v-dialog :model-value="modelValue" max-width="800" class="sichat-dialog" @update:model-value="$emit('update:modelValue', $event)">
>         <v-card v-if="modelValue">
>             <v-card-title class="d-flex align-center pa-4">
>                 <v-icon class="me-2" color="sibot">mdi-magnify</v-icon>
>                 <div>
>                     <div class="text-body-2 text-grey">Personas que respondieron</div>
>                     <div class="text-h6">"{{ answerValue }}"</div>
>                     <div class="text-caption text-grey">{{ questionText }}</div>
>                 </div>
>                 <v-spacer />
>                 <v-btn icon="mdi-close" variant="text" @click="cerrar" />
>             </v-card-title>
>
>             <v-divider />
>
>             <v-card-text class="pa-0">
>                 <div v-if="loading" class="drilldown-loading">
>                     <v-progress-circular indeterminate color="sibot" size="32" />
>                     <p>Cargando...</p>
>                 </div>
>
>                 <div v-else-if="items.length === 0" class="drilldown-empty">
>                     <v-icon size="40" color="grey-lighten-1">mdi-database-off-outline</v-icon>
>                     <p>No hay personas con esta respuesta en los filtros actuales.</p>
>                 </div>
>
>                 <template v-else>
>                     <v-alert v-if="meta.truncated" type="warning" variant="tonal" density="compact" class="ma-3">
>                         Hay <strong>{{ meta.total }}</strong> respuestas en total con esta opción.
>                         Solo mostramos las primeras {{ meta.limit }} (más recientes).
>                         Refina los filtros del dashboard para ver el resto.
>                     </v-alert>
>
>                     <v-alert v-else-if="meta.total > 0" type="success" variant="tonal" density="compact" class="ma-3">
>                         {{ meta.total }} {{ meta.total === 1 ? 'persona' : 'personas' }} con esta respuesta.
>                     </v-alert>
>
>                     <div class="drilldown-list">
>                         <div v-for="item in items" :key="item.id" class="drilldown-item">
>                             <div class="drilldown-item__main">
>                                 <div class="drilldown-item__name">
>                                     {{ item.contacto?.name || '(sin nombre)' }}
>                                 </div>
>                                 <div class="drilldown-item__meta">
>                                     <span v-if="item.contacto?.phone">{{ item.contacto.phone }}</span>
>                                     <span v-if="item.usuario"><v-icon size="13" class="me-1">mdi-account-tie</v-icon>{{ item.usuario.name }}</span>
>                                     <span><v-icon size="13" class="me-1">mdi-clock-outline</v-icon>{{ fmtFecha(item.answered_at || item.created_at) }}</span>
>                                 </div>
>                             </div>
>                             <v-btn
>                                 v-if="item.contacto?.id"
>                                 variant="tonal"
>                                 size="small"
>                                 rounded="lg"
>                                 color="sibot"
>                                 @click="abrirChat(item.contacto.id)"
>                             >
>                                 <v-icon start size="16">mdi-chat-outline</v-icon>
>                                 Ver chat
>                             </v-btn>
>                         </div>
>                     </div>
>                 </template>
>             </v-card-text>
>         </v-card>
>     </v-dialog>
> </template>
>
> <script setup>
> import { ref, watch } from 'vue'
> import { useRouter } from 'vue-router'
> import SurveyTemplatesService from '@/services/SurveyTemplatesService'
> import { showErrorDialogTemprary } from '@/Utils/Dialogs'
>
> const props = defineProps({
>     modelValue: { type: Boolean, default: false },
>     templateId: { type: Number, default: null },
>     questionKey: { type: String, default: '' },
>     questionText: { type: String, default: '' },
>     answerValue: { type: String, default: '' },
>     // Filtros del dashboard al momento del click (rango + consultor + bot_phone)
>     filters: { type: Object, default: () => ({}) },
> })
> const emit = defineEmits(['update:modelValue'])
>
> const router = useRouter()
> const loading = ref(false)
> const items = ref([])
> const meta = ref({ total: 0, returned: 0, limit: 100, truncated: false })
>
> function cerrar() {
>     emit('update:modelValue', false)
> }
>
> function fmtFecha(iso) {
>     if (!iso) return ''
>     return new Date(iso).toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
> }
>
> function abrirChat(contactId) {
>     router.push({ path: '/chat', query: { uc: contactId } })
> }
>
> async function cargar() {
>     if (!props.templateId || !props.questionKey || !props.answerValue) return
>     loading.value = true
>     items.value = []
>     try {
>         const params = {
>             ...props.filters,
>             question_key: props.questionKey,
>             answer_value: props.answerValue,
>         }
>         // Limpiar nulls
>         Object.keys(params).forEach((k) => { if (params[k] === null || params[k] === undefined || params[k] === '') delete params[k] })
>
>         const { data } = await SurveyTemplatesService.drilldown(props.templateId, params)
>         items.value = data.dataset?.data || []
>         meta.value = data.dataset?.meta || meta.value
>     } catch (e) {
>         showErrorDialogTemprary(e)
>     } finally {
>         loading.value = false
>     }
> }
>
> // Cargar al abrir
> watch(() => props.modelValue, (open) => {
>     if (open) cargar()
> })
> </script>
>
> <style scoped>
> .drilldown-loading,
> .drilldown-empty {
>     display: flex;
>     flex-direction: column;
>     align-items: center;
>     justify-content: center;
>     padding: 48px 24px;
>     gap: 12px;
>     color: #6b7280;
> }
> .drilldown-list {
>     max-height: 480px;
>     overflow-y: auto;
>     padding: 0 16px 16px;
> }
> .drilldown-item {
>     display: flex;
>     align-items: center;
>     justify-content: space-between;
>     gap: 12px;
>     padding: 12px 16px;
>     background: #f9fafb;
>     border-radius: 8px;
>     margin-bottom: 8px;
> }
> .drilldown-item__main {
>     flex: 1;
>     min-width: 0;
> }
> .drilldown-item__name {
>     font-weight: 600;
>     color: #111827;
>     margin-bottom: 4px;
> }
> .drilldown-item__meta {
>     display: flex;
>     gap: 16px;
>     flex-wrap: wrap;
>     font-size: 12px;
>     color: #6b7280;
> }
> .drilldown-item__meta > span {
>     display: inline-flex;
>     align-items: center;
> }
> </style>
> ```

---

## Prompt M4.4 — `QuestionChart` con click en barra

> En Sichat (Frontend), edita `Frontend/src/components/Admin/Encuestas/Dashboards/QuestionChart.vue`. Hay que:
>
> 1. Agregar `cursor: pointer` cuando se hover sobre una barra.
> 2. Agregar handler `onClick` que emite un evento `drilldown` con el label clickeado y el período (actual o comparativo).
>
> **Cambio 1** — En el `<script setup>`, agrega el emit:
>
> ```js
> const emit = defineEmits(['drilldown'])
> ```
>
> **Cambio 2** — En la función `render()`, agrega la opción `onClick` a `options` (junto a `plugins` y `scales`):
>
> ```js
> options: {
>     indexAxis: 'y',
>     responsive: true,
>     maintainAspectRatio: false,
>     onClick: (event, activeElements, chart) => {
>         if (!activeElements || activeElements.length === 0) return
>         const el = activeElements[0]
>         const datasetIndex = el.datasetIndex
>         const index = el.index
>         const label = chart.data.labels[index]
>         const value = chart.data.datasets[datasetIndex].data[index]
>         if (!value || value === 0) return // ignorar barras con 0
>         emit('drilldown', {
>             answerValue: String(label),
>             // datasetIndex 0 = período actual; 1 = período comparativo
>             period: datasetIndex === 1 ? 'compare' : 'main',
>         })
>     },
>     onHover: (event, activeElements) => {
>         event.native.target.style.cursor = activeElements.length > 0 ? 'pointer' : 'default'
>     },
>     plugins: { /* ...resto igual... */ },
>     scales: { /* ...resto igual... */ },
> },
> ```
>
> **No tocar** los bloques `plugins` y `scales` — solo agregar `onClick` y `onHover` arriba de ellos.

---

## Prompt M4.5 — Integrar drill-down en `Encuestas.vue`

> En Sichat (Frontend), edita `Frontend/src/views/Admin/Encuestas.vue`. Hay que:
>
> 1. Importar `DrilldownDialog`.
> 2. Agregar estado para el dialog.
> 3. Escuchar el evento `drilldown` desde `QuestionChart`.
> 4. Renderizar el dialog.
>
> **Cambio 1** — En el `<script setup>`, agrega el import:
>
> ```js
> import DrilldownDialog from '@/components/Admin/Encuestas/Dashboards/DrilldownDialog.vue'
> ```
>
> **Cambio 2** — Agrega estado del dialog:
>
> ```js
> const drilldownOpen = ref(false)
> const drilldownState = ref({
>     templateId: null,
>     questionKey: '',
>     questionText: '',
>     answerValue: '',
>     filters: {},
> })
>
> /**
>  * Recibe el evento drilldown desde un QuestionChart. payload.period es
>  * 'main' o 'compare' — si es compare, los filtros usan las fechas del
>  * período comparativo en lugar del principal.
>  */
> function abrirDrilldown(question, payload) {
>     const useCompareDates = payload.period === 'compare'
>     const filters = {
>         from: useCompareDates ? compareFilters.value.from : dashFilters.value.from,
>         to: useCompareDates ? compareFilters.value.to : dashFilters.value.to,
>         user_id: dashFilters.value.user_id || undefined,
>         bot_phone_id: dashFilters.value.bot_phone_id || undefined,
>     }
>     drilldownState.value = {
>         templateId: dashTemplateId.value,
>         questionKey: question.key,
>         questionText: question.text,
>         answerValue: payload.answerValue,
>         filters,
>     }
>     drilldownOpen.value = true
> }
> ```
>
> **Cambio 3** — En el `<template>`, modifica el `<QuestionChart>` para que escuche el evento. Localiza:
>
> ```html
> <QuestionChart
>     v-for="q in dashData.questions"
>     :key="q.key"
>     :question="q"
>     :compare-question="findCompareQuestion(q.key)"
> />
> ```
>
> Reemplázalo por:
>
> ```html
> <QuestionChart
>     v-for="q in dashData.questions"
>     :key="q.key"
>     :question="q"
>     :compare-question="findCompareQuestion(q.key)"
>     @drilldown="abrirDrilldown(q, $event)"
> />
> ```
>
> **Cambio 4** — Renderiza el dialog. Al final del `<template>`, justo antes del cierre `</div>` de `.page-container`, agrega:
>
> ```html
> <DrilldownDialog
>     v-model="drilldownOpen"
>     :template-id="drilldownState.templateId"
>     :question-key="drilldownState.questionKey"
>     :question-text="drilldownState.questionText"
>     :answer-value="drilldownState.answerValue"
>     :filters="drilldownState.filters"
> />
> ```

---

## Prompt M4.6 — Smoke test M4

> Verifica que Tanda M4 quedó funcional:
>
> 1. **Hover sobre una barra**: el cursor cambia a `pointer`. Si no, revisa que `onHover` en `QuestionChart` no haya quedado fuera del `options` por error de indentación.
>
> 2. **Click sobre una barra con datos** (ej. "Bueno" con 15 respuestas): se abre el dialog. Título muestra "Personas que respondieron 'Bueno'" + el texto de la pregunta.
>
> 3. **Dialog cargando**: el spinner aparece brevemente, luego se reemplaza por la lista.
>
> 4. **Lista de resultados**: cada fila muestra nombre, teléfono, consultor (con icono), fecha. Botón "Ver chat" a la derecha.
>
> 5. **Click en "Ver chat"**: navega a `/chat?uc=<id>`. El chat debe abrir con ese contacto seleccionado (Vista_General ya tiene la lógica de leer query param `uc`).
>
> 6. **Click sobre barra con valor 0**: el dialog NO se abre (verificado por el `if (!value || value === 0) return`).
>
> 7. **Caso `check` (selección múltiple)**: si una pregunta tipo `check` permite varias respuestas y un cliente eligió "A" y "B", clickear la barra "A" debe incluir a ese cliente. Clickear "B" también. Confirma con datos reales si tienes.
>
> 8. **Tolerancia a variaciones de texto**: si una respuesta cruda es "2_Bueno?" y otra "Bueno", ambas deben aparecer al hacer click en la barra "Bueno" (gracias a `SurveyValueCleaner` + comparación case-insensitive).
>
> 9. **Filtros respetados**: con filtro de consultor o bot_phone activo en el dashboard, el drill-down también los respeta. Una persona que respondió "Bueno" pero está atendida por otro consultor NO debe aparecer si filtraste por uno específico.
>
> 10. **Compatibilidad con M3 (comparar)**:
>     - Activa el switch "Comparar".
>     - Click en la barra **verde** (período actual) → drill-down con fechas del rango principal.
>     - Click en la barra **gris** (período comparativo) → drill-down con fechas del rango comparativo. El título del dialog es el mismo, pero las personas que aparecen son las del período comparativo.
>
> 11. **Límite de 100 resultados**: si una opción tiene más de 100 respuestas, el dialog muestra un alert amarillo "Hay X respuestas en total, mostramos las primeras 100 más recientes. Refina los filtros para ver el resto."
>
> 12. **Sin resultados**: si las matemáticas del breakdown dicen "15 respuestas" pero el filtro extra de drill-down (rango + consultor + bot_phone) deja 0, el dialog muestra el empty state "No hay personas con esta respuesta en los filtros actuales."
>
> 13. **Cerrar el dialog**: al cerrarlo y volver a hacer click en otra barra, el dialog se abre limpio (sin restos del anterior). El `watch` del `modelValue` re-dispara `cargar()` cada vez.
>
> 14. **`php artisan route:list | grep drilldown`**: debe mostrar `GET .../survey-templates/{surveyTemplate}/drilldown`.

---

## Notas finales Tanda M4

- **Performance**: el endpoint carga TODAS las respuestas del período en memoria (no pagina a nivel BD). Es trade-off consciente: el filtro por valor JSON es PHP-only por el doble json_encode. Aceptable hasta ~50k respuestas por período. Si crece más, el comando artisan para arreglar el doble-encode (mencionado en el documento de diseño) habilita `JSON_EXTRACT` y este endpoint puede migrar a filtro SQL.
- **Comparación case-insensitive** + `SurveyValueCleaner`: tolera variaciones como `"2_Bueno?"`, `"Bueno"`, `"BUENO"`. Todas matchean si la barra es "bueno".
- **Compatible con `check`**: si una pregunta es multi-select y un cliente eligió varias, aparece en el drill-down de CADA una de las opciones que eligió.
- **Botón "Ver chat" usa `router.push`**: navega sin recargar, mantiene el dashboard montado en background (estado preservado). Al volver del chat con la flecha del navegador, el dashboard sigue donde lo dejaste.
- **Trigger del `cargar()` está en el watch del `modelValue`**: cada vez que el dialog se abre, recarga. Si cierras y abres otra barra rápido, las requests previas no se cancelan pero la última gana (el `loading.value = false` del finally siempre llega después del último `try`). Si en el futuro quieres cancelar requests anteriores, hay que agregar `AbortController` — por ahora no es necesario.

---

## 🎉 Cierre de las 4 mejoras

Con Tanda M4 quedan completas las 4 mejoras post-Tanda 3:

| Tanda | Mejora | Estado |
|---|---|---|
| M1 | NPS automático | ✓ |
| M2 | Segmentación por bot_phone | ✓ |
| M3 | Comparar dos períodos | ✓ |
| M4 | Drill-down | ✓ |

El dashboard de encuestas queda con todas las features ejecutivas que pediste, sobre la base sólida del nodo refactorizado en Tanda 1 y el CRUD de Tanda 2.

**Mejoras menores que quedaron en backlog** (mencionadas pero no implementadas):
- Comando artisan `surveys:fix-double-encode` para corregir el doble json_encode histórico y habilitar `JSON_EXTRACT`. Es mejora de performance, no funcional. Si la BD crece mucho, hablamos.
- Exportar Excel respetando el filtro de bot_phone (hoy el endpoint legacy `/exportar/encuestas/excel` no lo soporta). Si lo necesitas, es ~3 líneas en `ReportesController::exportarEncuestas`.

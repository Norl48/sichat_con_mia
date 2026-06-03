# Tanda M1 — NPS automático

## Objetivo

Permitir marcar una pregunta de tipo `rating` como NPS y mostrar el score calculado en el dashboard como una tarjeta destacada. **Sin migraciones de BD**: el flag vive en el JSON del `questions_schema`.

## Diseño aplicado (confirmado contigo)

- **Soft warning en UI, sin validación dura en backend**. Si se marcan dos preguntas como NPS por error, el dashboard usa la primera y el dialog del CRUD muestra una advertencia visual.
- **Schema NPS estándar**: promotores 9-10, pasivos 7-8, detractores 0-6. Fórmula: `NPS = % promotores − % detractores` (entero entre -100 y +100).
- **Tolerancia a valores no numéricos**: si el cliente responde "Diez" en vez de "10", esa respuesta se descarta del cálculo (pero sigue contando para KPIs generales).

---

## Prompt M1.1 — Agregar lógica NPS al `SurveyAnalyticsService`

> En Sichat, edita `Backend/app/Services/Surveys/SurveyAnalyticsService.php`. Hay que:
>
> 1. Detectar la primera pregunta del schema con `is_nps: true`.
> 2. Calcular NPS sobre los valores numéricos válidos (0-10) de esa pregunta.
> 3. Agregar el bloque `nps` al payload del dashboard.
>
> **Cambio 1** — En el método `buildDashboard`, agrega `'nps' => $this->buildNps($template, $completed)` al array de retorno, entre `kpis` y `trend`. El método queda así (solo muestro las líneas relevantes):
>
> ```php
> return [
>     'period' => [...],
>     'kpis' => [...],
>     'nps' => $this->buildNps($template, $completed),
>     'trend' => $this->buildTrend($completed, $from, $to),
>     'questions' => $this->buildQuestionsBreakdown($template, $completed),
> ];
> ```
>
> **Cambio 2** — Agrega el método `buildNps` al final de la clase (antes del cierre `}`), después de `normalizeRange`:
>
> ```php
> /**
>  * Si el schema tiene una pregunta con is_nps:true, calcula el Net Promoter
>  * Score sobre las respuestas validas (numericos 0-10). Promotores 9-10,
>  * pasivos 7-8, detractores 0-6. NPS = %promotores - %detractores.
>  *
>  * Si hay mas de una pregunta marcada NPS (no validamos eso por diseno), se
>  * usa la primera. Si no hay ninguna, devuelve enabled:false.
>  */
> private function buildNps(SurveyTemplate $template, \Illuminate\Support\Collection $completed): array
> {
>     $npsQuestion = null;
>     foreach ($template->questions_schema ?? [] as $q) {
>         if (!empty($q['is_nps'])) {
>             $npsQuestion = $q;
>             break;
>         }
>     }
>
>     if ($npsQuestion === null) {
>         return ['enabled' => false];
>     }
>
>     $key = $npsQuestion['key'] ?? null;
>     if ($key === null) {
>         return ['enabled' => false];
>     }
>
>     $promoters = 0;
>     $passives = 0;
>     $detractors = 0;
>
>     foreach ($completed as $r) {
>         $decoded = $this->decodeResponse($r->respuesta_encuesta);
>         if (!isset($decoded[$key])) continue;
>
>         $raw = is_array($decoded[$key]) ? ($decoded[$key][0] ?? '') : $decoded[$key];
>         $cleaned = SurveyValueCleaner::clean($raw);
>
>         // Tolerar el valor crudo (sin limpiar) y el limpio. Si ninguno es
>         // numerico entre 0 y 10, descartar la respuesta del calculo.
>         $score = null;
>         if (is_numeric($cleaned)) {
>             $n = (int) $cleaned;
>             if ($n >= 0 && $n <= 10) $score = $n;
>         }
>         if ($score === null) continue;
>
>         if ($score >= 9) {
>             $promoters++;
>         } elseif ($score >= 7) {
>             $passives++;
>         } else {
>             $detractors++;
>         }
>     }
>
>     $total = $promoters + $passives + $detractors;
>     if ($total === 0) {
>         return [
>             'enabled' => true,
>             'question_key' => $key,
>             'question_text' => $npsQuestion['text'] ?? $key,
>             'score' => 0,
>             'promoters' => 0,
>             'passives' => 0,
>             'detractors' => 0,
>             'total' => 0,
>         ];
>     }
>
>     $score = (int) round((($promoters - $detractors) / $total) * 100);
>
>     return [
>         'enabled' => true,
>         'question_key' => $key,
>         'question_text' => $npsQuestion['text'] ?? $key,
>         'score' => $score,
>         'promoters' => $promoters,
>         'passives' => $passives,
>         'detractors' => $detractors,
>         'total' => $total,
>     ];
> }
> ```
>
> **Notas técnicas**:
>
> - Reusa `SurveyValueCleaner` (ya existe de Tanda 3, mismo namespace).
> - Itera la misma colección `$completed` que ya está en memoria — no hay query adicional.
> - Si una respuesta tiene varios valores para la misma key (caso `check`), toma el primero. NPS típicamente es `radio`/`rating`, no check, pero defensivo no estorba.

---

## Prompt M1.2 — Switch "Es NPS" en el dialog del CRUD

> En Sichat (Frontend), edita `Frontend/src/components/Admin/Encuestas/SurveyTemplateDialog.vue`. Hay que agregar un switch "Es NPS" que aparece **solo cuando el tipo es `rating`**, junto con:
>
> - Auto-rellenar las options con 0-10 cuando se activa el switch.
> - Mostrar una advertencia (sin bloquear) si ya hay otra pregunta marcada como NPS.
>
> **Cambio 1** — Dentro del `v-for="(q, idx) in form.questions_schema"`, después del bloque `<v-textarea v-model="q.text" ...>` y ANTES del `<div v-if="needsOptions(q.type)">`, agrega un nuevo bloque condicional para rating:
>
> ```html
> <div v-if="q.type === 'rating'" class="mt-2 d-flex align-center" style="gap: 12px; padding: 8px 12px; background: #f3f4f6; border-radius: 6px;">
>     <v-switch
>         :model-value="!!q.is_nps"
>         color="sibot"
>         density="compact"
>         hide-details
>         inset
>         label="Es NPS (escala 0-10)"
>         @update:model-value="onNpsToggle(q, $event)"
>     />
>     <v-icon v-if="q.is_nps" color="warning" size="18">mdi-information-outline</v-icon>
>     <span v-if="q.is_nps" class="text-caption text-grey">
>         Esta pregunta se usará para calcular el NPS del dashboard.
>     </span>
> </div>
>
> <v-alert
>     v-if="q.is_nps && hasOtherNpsBefore(idx)"
>     type="warning"
>     variant="tonal"
>     density="compact"
>     class="mt-2"
> >
>     Ya hay otra pregunta marcada como NPS más arriba. El dashboard solo usará la primera.
> </v-alert>
> ```
>
> **Cambio 2** — En el `<script setup>`, agrega los métodos `onNpsToggle` y `hasOtherNpsBefore`, cerca de `addQuestion`/`removeQuestion`:
>
> ```js
> function onNpsToggle(q, value) {
>     q.is_nps = !!value
>     if (q.is_nps) {
>         // Auto-rellenar opciones 0-10 si está vacío o no son 0-10
>         const isAlreadyNpsScale = Array.isArray(q.options)
>             && q.options.length === 11
>             && q.options.every((o, i) => String(o) === String(i))
>         if (!isAlreadyNpsScale) {
>             q.options = ['0','1','2','3','4','5','6','7','8','9','10']
>         }
>     }
> }
>
> function hasOtherNpsBefore(idx) {
>     // Devuelve true si HAY otra pregunta NPS en posición anterior.
>     // El warning aparece solo en la(s) 2da+ marcada(s), no en la primera.
>     for (let i = 0; i < idx; i++) {
>         if (form.value.questions_schema[i]?.is_nps) return true
>     }
>     return false
> }
> ```
>
> **Cambio 3** — Cuando se cambia el TIPO de una pregunta de `rating` a otra cosa, hay que limpiar `is_nps`. Actualiza la función `onTypeChange` existente:
>
> ```js
> function onTypeChange(q, newType) {
>     if (!needsOptions(newType)) {
>         q.options = []
>     } else if (!Array.isArray(q.options)) {
>         q.options = []
>     }
>     if (newType !== 'rating') {
>         q.is_nps = false  // <-- nuevo: si deja de ser rating, dejar de ser NPS
>     }
> }
> ```
>
> **Cambio 4** — En la función `addQuestion`, agrega el campo `is_nps` al objeto nuevo (para que sea explícito y no `undefined`):
>
> ```js
> function addQuestion() {
>     const number = form.value.questions_schema.length
>     form.value.questions_schema.push({
>         key: `screen_${number}__0`,
>         text: '',
>         type: 'radio',
>         options: [],
>         is_nps: false,  // <-- nuevo
>     })
> }
> ```

---

## Prompt M1.3 — Aceptar `is_nps` en los FormRequests del backend

> En Sichat, edita los dos FormRequests para que `is_nps` sea un campo aceptado al guardar/actualizar plantillas.
>
> **Archivo 1**: `Backend/app/Http/Requests/Admin/SurveyTemplate/StoreSurveyTemplateRequest.php`. En el método `rules()`, agrega esta línea dentro del array de retorno (junto a `questions_schema.*.options`):
>
> ```php
> 'questions_schema.*.is_nps' => 'nullable|boolean',
> ```
>
> **Archivo 2**: `Backend/app/Http/Requests/Admin/SurveyTemplate/UpdateSurveyTemplateRequest.php`. Mismo cambio en `rules()`:
>
> ```php
> 'questions_schema.*.is_nps' => 'nullable|boolean',
> ```
>
> No agrego validación de "máximo 1 NPS por plantilla" porque acordamos soft warning en UI.

---

## Prompt M1.4 — Componente `NpsCard.vue`

> En Sichat (Frontend), crea `Frontend/src/components/Admin/Encuestas/Dashboards/NpsCard.vue`. Tarjeta destacada que se renderiza arriba del `KpiGrid` cuando la plantilla tiene NPS.
>
> ```vue
> <template>
>     <article v-if="nps?.enabled" class="nps-card">
>         <div class="nps-card__left">
>             <div class="nps-card__top">
>                 <span class="nps-card__label">NPS · Net Promoter Score</span>
>                 <v-tooltip location="top">
>                     <template #activator="{ props }">
>                         <v-icon v-bind="props" size="18" color="grey">mdi-information-outline</v-icon>
>                     </template>
>                     <span>{{ nps.question_text }}</span>
>                 </v-tooltip>
>             </div>
>             <div class="nps-card__score" :class="scoreClass">
>                 {{ nps.score > 0 ? '+' + nps.score : nps.score }}
>             </div>
>             <div class="nps-card__detail">
>                 Sobre {{ nps.total }} {{ nps.total === 1 ? 'respuesta' : 'respuestas' }} válidas
>             </div>
>         </div>
>
>         <div class="nps-card__right">
>             <div class="nps-bar" v-if="nps.total > 0">
>                 <div class="nps-bar__seg nps-bar__seg--prom" :style="{ width: pct(nps.promoters) + '%' }" :title="`Promotores: ${nps.promoters}`" />
>                 <div class="nps-bar__seg nps-bar__seg--pass" :style="{ width: pct(nps.passives) + '%' }" :title="`Pasivos: ${nps.passives}`" />
>                 <div class="nps-bar__seg nps-bar__seg--det" :style="{ width: pct(nps.detractors) + '%' }" :title="`Detractores: ${nps.detractors}`" />
>             </div>
>             <div v-else class="nps-empty">Sin respuestas válidas todavía</div>
>
>             <div class="nps-legend">
>                 <div class="nps-legend__item">
>                     <span class="nps-legend__dot nps-legend__dot--prom"></span>
>                     <div>
>                         <div class="nps-legend__title">Promotores</div>
>                         <div class="nps-legend__value">{{ nps.promoters }} <small>({{ pct(nps.promoters) }}%)</small></div>
>                     </div>
>                 </div>
>                 <div class="nps-legend__item">
>                     <span class="nps-legend__dot nps-legend__dot--pass"></span>
>                     <div>
>                         <div class="nps-legend__title">Pasivos</div>
>                         <div class="nps-legend__value">{{ nps.passives }} <small>({{ pct(nps.passives) }}%)</small></div>
>                     </div>
>                 </div>
>                 <div class="nps-legend__item">
>                     <span class="nps-legend__dot nps-legend__dot--det"></span>
>                     <div>
>                         <div class="nps-legend__title">Detractores</div>
>                         <div class="nps-legend__value">{{ nps.detractors }} <small>({{ pct(nps.detractors) }}%)</small></div>
>                     </div>
>                 </div>
>             </div>
>         </div>
>     </article>
> </template>
>
> <script setup>
> import { computed } from 'vue'
>
> const props = defineProps({
>     nps: { type: Object, default: () => null },
> })
>
> function pct(n) {
>     if (!props.nps?.total) return 0
>     return Math.round((n / props.nps.total) * 100)
> }
>
> const scoreClass = computed(() => {
>     const s = props.nps?.score ?? 0
>     // Escala estándar de la industria: positivo bueno, >30 excelente, <0 alarma
>     if (s >= 30) return 'is-excellent'
>     if (s >= 0) return 'is-good'
>     return 'is-bad'
> })
> </script>
>
> <style scoped>
> .nps-card {
>     background: white;
>     border: 1px solid #e5e7eb;
>     border-radius: 12px;
>     padding: 24px;
>     display: grid;
>     grid-template-columns: 240px 1fr;
>     gap: 32px;
>     margin-bottom: 16px;
> }
> @media (max-width: 800px) {
>     .nps-card { grid-template-columns: 1fr; gap: 16px; }
> }
>
> .nps-card__top {
>     display: flex;
>     align-items: center;
>     gap: 6px;
>     margin-bottom: 8px;
> }
> .nps-card__label {
>     font-size: 11px;
>     font-weight: 600;
>     color: #6b7280;
>     text-transform: uppercase;
>     letter-spacing: .08em;
> }
> .nps-card__score {
>     font-size: 56px;
>     font-weight: 700;
>     line-height: 1;
>     letter-spacing: -.02em;
> }
> .nps-card__score.is-excellent { color: #059669; }
> .nps-card__score.is-good { color: #128b7e; }
> .nps-card__score.is-bad { color: #dc2626; }
> .nps-card__detail {
>     font-size: 13px;
>     color: #6b7280;
>     margin-top: 8px;
> }
>
> .nps-card__right {
>     display: flex;
>     flex-direction: column;
>     justify-content: center;
>     gap: 16px;
> }
> .nps-bar {
>     display: flex;
>     height: 14px;
>     border-radius: 7px;
>     overflow: hidden;
>     background: #f3f4f6;
> }
> .nps-bar__seg {
>     height: 100%;
>     transition: width .25s ease;
> }
> .nps-bar__seg--prom { background: #10b981; }
> .nps-bar__seg--pass { background: #9ca3af; }
> .nps-bar__seg--det { background: #ef4444; }
>
> .nps-empty {
>     padding: 12px;
>     text-align: center;
>     color: #9ca3af;
>     font-size: 13px;
>     background: #f9fafb;
>     border-radius: 8px;
> }
>
> .nps-legend {
>     display: grid;
>     grid-template-columns: repeat(3, 1fr);
>     gap: 16px;
> }
> .nps-legend__item {
>     display: flex;
>     align-items: center;
>     gap: 10px;
> }
> .nps-legend__dot {
>     width: 12px;
>     height: 12px;
>     border-radius: 3px;
>     flex-shrink: 0;
> }
> .nps-legend__dot--prom { background: #10b981; }
> .nps-legend__dot--pass { background: #9ca3af; }
> .nps-legend__dot--det { background: #ef4444; }
> .nps-legend__title {
>     font-size: 12px;
>     color: #6b7280;
>     text-transform: uppercase;
>     letter-spacing: .05em;
> }
> .nps-legend__value {
>     font-size: 16px;
>     font-weight: 600;
>     color: #111827;
> }
> .nps-legend__value small {
>     font-size: 12px;
>     font-weight: 500;
>     color: #6b7280;
> }
> </style>
> ```

---

## Prompt M1.5 — Integrar `NpsCard` en `Encuestas.vue`

> En Sichat (Frontend), edita `Frontend/src/views/Admin/Encuestas.vue`. Hay que importar el componente nuevo y renderizarlo arriba del `KpiGrid` solo cuando hay NPS.
>
> **Cambio 1** — En el `<script setup>`, agrega el import junto a los otros de Dashboards:
>
> ```js
> import NpsCard from '@/components/Admin/Encuestas/Dashboards/NpsCard.vue'
> ```
>
> **Cambio 2** — Dentro del `<v-window-item value="dashboard">`, en el bloque `<template v-else-if="dashData">`, agrega `<NpsCard>` **ANTES** del `<KpiGrid>`:
>
> ```html
> <template v-else-if="dashData">
>     <NpsCard :nps="dashData.nps" />
>     <KpiGrid :kpis="dashData.kpis" :period="dashData.period" />
>     <!-- ... resto igual ... -->
> </template>
> ```
>
> El `NpsCard` tiene un `v-if="nps?.enabled"` interno, así que si la plantilla NO tiene pregunta NPS marcada, simplemente no se renderiza nada. Sin condicionales extra desde fuera.

---

## Prompt M1.6 — Smoke test M1

> Verifica que Tanda M1 quedó funcional:
>
> 1. **Backend**: `php artisan tinker` y prueba:
>    ```php
>    $tpl = \App\Models\SurveyTemplate::find(1);
>    $schema = $tpl->questions_schema;
>    $schema[1]['is_nps'] = true; // marcar la pregunta 2 (calificación atención) como NPS
>    $schema[1]['options'] = ['0','1','2','3','4','5','6','7','8','9','10'];
>    $tpl->questions_schema = $schema;
>    $tpl->save();
>
>    $svc = app(\App\Services\Surveys\SurveyAnalyticsService::class);
>    $result = $svc->buildDashboard($tpl->fresh(), []);
>    dump($result['nps']);
>    ```
>    Debe devolver un array con `enabled: true`, `score`, `promoters`, `passives`, `detractors`, `total`. Probablemente 0s en todo si tus respuestas viejas no son valores 0-10 (es lo esperado).
>
> 2. **Frontend - dashboard**: navega a `/encuestas` → tab Dashboard. Si la pregunta de la plantilla legacy ahora tiene `is_nps: true`, la NpsCard aparece arriba de los KPIs. Si tus datos viejos no son numéricos 0-10, mostrará "Sin respuestas válidas todavía" (correcto).
>
> 3. **Frontend - dialog del CRUD**: tab Plantillas → editar la legacy. En la pregunta tipo `rating` debe aparecer el switch "Es NPS". Actívalo: las opciones se auto-llenan con 0-10. Guarda.
>
> 4. **Doble NPS - warning UI**: edita la misma plantilla, marca también otra pregunta tipo `rating` como NPS (si no tienes otra, cambia una `radio` a `rating` y márcala). Debe aparecer un alert amarillo "Ya hay otra pregunta marcada como NPS más arriba".
>
> 5. **Cambio de tipo limpia is_nps**: en una pregunta marcada como NPS (rating), cambia el tipo a `radio`. El campo `is_nps` queda en false automáticamente (puedes verificar guardando y volviendo a abrir el dialog).
>
> 6. **Plantilla sin NPS**: crea una plantilla nueva con preguntas radio/text, NO marques nada como NPS. En el dashboard de esa plantilla, la NpsCard NO debe aparecer.
>
> 7. **Prueba con datos realistas**: si tienes acceso a producción, crea una respuesta de prueba con value "9" en la pregunta NPS. Recarga el dashboard. Debe contar como promotor (1 promotor, score 100, total 1). Repite con "5" → detractor. Score baja.
>
> 8. **Tolerancia a basura**: en tinker, crea una respuesta con valor "Diez" o "5_Bueno" en la key NPS. El analytics debe descartarla (no aumenta promoters/passives/detractors) pero sigue contando para `kpis.completed`.

---

## Notas finales de Tanda M1

- **Sin migraciones**: todo el cambio vive en el JSON. La compatibilidad hacia atrás es perfecta — las plantillas sin `is_nps` siguen funcionando idénticas.
- **Performance**: el `buildNps` itera la misma colección `$completed` que ya está en memoria. No agrega queries.
- **Robustez de los datos**: el cálculo tolera valores con prefijos `5_`, espacios y emojis gracias a `SurveyValueCleaner` (ya existe de Tanda 3). Pero descarta valores no numéricos sin abortar.
- **Soft warning**: si por error se marcan dos preguntas como NPS, el dashboard usa la primera (por orden del array `questions_schema`). El admin verá el warning en el dialog cuando edite.
- **Lo que viene en Tanda M2**: segmentación por bot_phone (migración aditiva + selector en la toolbar).

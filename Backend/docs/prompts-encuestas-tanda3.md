# Tanda 3 — Dashboard ejecutivo de resultados

## Objetivo

Reemplazar el placeholder de la tab "Dashboard" en `/encuestas` con un dashboard funcional que muestre KPIs, gráficas por pregunta, tendencia diaria, y un listado paginado de respuestas con filtros y exportación.

## Lo que entrega esta tanda

**Backend:**
- Helper `SurveyAnalyticsService`: centraliza la lógica de agregación (KPIs, breakdowns por pregunta, tendencia diaria).
- Endpoint `GET /admin/survey-templates/{id}/analytics?from&to&user_id`: devuelve KPIs + tendencia + breakdown por pregunta, en un solo response.
- Endpoint `GET /admin/survey-templates/{id}/responses?from&to&user_id&page&per_page`: tabla paginada de respuestas individuales.
- Helper `SurveyValueCleaner` (nuevo, en `App\Services\Surveys\`): extrae la lógica de `ReportesController::limpiarValor` (que es privada) para reusarla en el service de analytics.

**Frontend:**
- Service axios `SurveyAnalyticsService.js`.
- Componentes:
  - `Dashboards/KpiGrid.vue` — las 4 tarjetas KPI principales.
  - `Dashboards/QuestionChart.vue` — una gráfica por pregunta (auto-decide barras / pie / lista según el `type`).
  - `Dashboards/TrendChart.vue` — gráfica de línea con tendencia diaria de respuestas.
  - `Dashboards/ResponsesTable.vue` — tabla paginada de respuestas individuales con expand para ver el JSON completo.
- Vista `Encuestas.vue` actualizada: el tab "Dashboard" deja de ser placeholder y se conecta al analytics. Se agrega selector de plantilla y filtros de fecha/consultor arriba.

## Decisión clave de diseño

- **Una plantilla a la vez**: el dashboard muestra una sola plantilla a la vez (seleccionada en un dropdown arriba). Tiene sentido porque cada plantilla tiene su propio esquema de preguntas. Una vista cross-plantilla solo daría conteos triviales.
- **Filtros**: rango de fechas (default últimos 30 días) y consultor opcional. Se aplican a TODO (KPIs, gráficas, tabla).
- **Exportar**: se reusa el endpoint legacy `/exportar/encuestas/:formato`. NO hay que crear nada nuevo.

---

## Prompt 1 — Extraer `limpiarValor` a un helper reusable

> En Sichat, hay una función `limpiarValor` privada en `Backend/app/Http/Controllers/ReportesController.php` (línea ~221). Hace 5 transformaciones que el código nuevo del dashboard va a necesitar exactamente igual: prefijo `2_` → quitarlo, guiones bajos, saltos de línea, emojis fuera de BMP, signos de interrogación, espacios.
>
> Hay que extraerla a un helper reusable sin cambiar nada de `ReportesController` (sigue funcionando idéntico, solo delega al helper).
>
> **Paso 1** — Crea `Backend/app/Services/Surveys/SurveyValueCleaner.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Services\Surveys;
>
> /**
>  * Limpia el texto crudo de una respuesta de WhatsApp Flow.
>  *
>  * Meta envia valores como "2_Muy bueno?\n" con prefijos numericos, guiones,
>  * signos de interrogacion y saltos. Esta limpieza permite agrupar respuestas
>  * iguales en analytics (sin esto, "2_Bueno" y "Bueno" se cuentan como dos).
>  *
>  * Replica EXACTAMENTE las 5 transformaciones de
>  * ReportesController::limpiarValor (privada, no se puede reusar tal cual).
>  */
> class SurveyValueCleaner
> {
>     public static function clean(mixed $value): string
>     {
>         if ($value === null) return '';
>         if (is_array($value)) {
>             $value = $value[0] ?? '';
>         }
>         $value = (string) $value;
>
>         // Elimina prefijos como "2_"
>         $value = preg_replace('/^\d+_/', '', $value);
>         // Elimina guiones bajos
>         $value = str_replace('_', '', $value);
>         // Elimina saltos de linea y retornos de carro
>         $value = str_replace(["\n", "\r"], '', $value);
>         // Elimina emojis (fuera del BMP)
>         $value = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $value);
>         // Elimina cualquier signo de interrogacion
>         $value = str_replace('?', '', $value);
>         // Limpieza final de espacios
>         return trim(preg_replace('/\s+/', ' ', $value));
>     }
> }
> ```
>
> **Paso 2** — En `Backend/app/Http/Controllers/ReportesController.php`, reemplaza el método privado `limpiarValor` por uno que delega al helper. Esto preserva la compatibilidad con el código existente (las llamadas `self::limpiarValor` siguen funcionando).
>
> Localiza el método actual:
>
> ```php
> private static function limpiarValor($valor)
> {
>     // ... 5 transformaciones ...
> }
> ```
>
> Reemplázalo por:
>
> ```php
> private static function limpiarValor($valor)
> {
>     return \App\Services\Surveys\SurveyValueCleaner::clean($valor);
> }
> ```
>
> No cambies nada más en ese controller.

---

## Prompt 2 — Servicio de analytics

> En Sichat, crea el servicio que centraliza toda la lógica de agregación para el dashboard.
>
> Crea `Backend/app/Services/Surveys/SurveyAnalyticsService.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Services\Surveys;
>
> use App\Models\RespuestaEncuesta;
> use App\Models\SurveyTemplate;
> use Carbon\Carbon;
> use Illuminate\Support\Collection;
>
> class SurveyAnalyticsService
> {
>     /**
>      * Devuelve el payload completo del dashboard para una plantilla.
>      *
>      * @param SurveyTemplate $template
>      * @param array $filters {from?: string|null, to?: string|null, user_id?: int|null}
>      * @return array
>      */
>     public function buildDashboard(SurveyTemplate $template, array $filters): array
>     {
>         [$from, $to] = $this->normalizeRange($filters);
>         $userId = $filters['user_id'] ?? null;
>
>         $base = RespuestaEncuesta::where('survey_template_id', $template->id)
>             ->whereBetween('created_at', [$from, $to])
>             ->when($userId, fn ($q) => $q->where('id_usuario', $userId));
>
>         $sentCount = (clone $base)->count();
>         $completed = (clone $base)->where('status', RespuestaEncuesta::STATUS_COMPLETED)->get();
>         $completedCount = $completed->count();
>         $completionRate = $sentCount > 0 ? round(($completedCount / $sentCount) * 100, 1) : 0.0;
>
>         return [
>             'period' => [
>                 'from' => $from->toDateString(),
>                 'to' => $to->toDateString(),
>                 'days' => $from->diffInDays($to) + 1,
>             ],
>             'kpis' => [
>                 'sent' => $sentCount,
>                 'completed' => $completedCount,
>                 'pending' => max(0, $sentCount - $completedCount),
>                 'completion_rate' => $completionRate,
>             ],
>             'trend' => $this->buildTrend($completed, $from, $to),
>             'questions' => $this->buildQuestionsBreakdown($template, $completed),
>         ];
>     }
>
>     /**
>      * Tendencia diaria de respuestas completadas en el rango.
>      *
>      * @return array<int, array{date: string, count: int}>
>      */
>     private function buildTrend(Collection $completed, Carbon $from, Carbon $to): array
>     {
>         // Bucket por dia
>         $byDay = [];
>         foreach ($completed as $r) {
>             $day = ($r->answered_at ?? $r->created_at)->toDateString();
>             $byDay[$day] = ($byDay[$day] ?? 0) + 1;
>         }
>
>         // Rellenar dias sin respuestas con 0
>         $result = [];
>         $cursor = $from->copy()->startOfDay();
>         $end = $to->copy()->startOfDay();
>         while ($cursor <= $end) {
>             $day = $cursor->toDateString();
>             $result[] = ['date' => $day, 'count' => $byDay[$day] ?? 0];
>             $cursor->addDay();
>         }
>         return $result;
>     }
>
>     /**
>      * Por cada pregunta del schema, agrupa las respuestas y devuelve breakdowns
>      * listos para graficar.
>      *
>      * @return array<int, array{key:string, text:string, type:string, breakdown?:array, samples?:array, total:int}>
>      */
>     private function buildQuestionsBreakdown(SurveyTemplate $template, Collection $completed): array
>     {
>         $schema = $template->questions_schema ?? [];
>         $result = [];
>
>         foreach ($schema as $q) {
>             $key = $q['key'] ?? null;
>             if ($key === null) continue;
>
>             $type = $q['type'] ?? 'text';
>             $entry = [
>                 'key' => $key,
>                 'text' => $q['text'] ?? $key,
>                 'type' => $type,
>                 'total' => 0,
>             ];
>
>             // Recolectar todos los valores para esta pregunta
>             $values = [];
>             foreach ($completed as $r) {
>                 $decoded = $this->decodeResponse($r->respuesta_encuesta);
>                 if (!isset($decoded[$key])) continue;
>
>                 if ($type === 'check' && is_array($decoded[$key])) {
>                     // check puede traer multiples seleccionados
>                     foreach ($decoded[$key] as $v) {
>                         $values[] = SurveyValueCleaner::clean($v);
>                     }
>                 } else {
>                     $values[] = SurveyValueCleaner::clean($decoded[$key]);
>                 }
>             }
>
>             // Filtrar vacios
>             $values = array_values(array_filter($values, fn ($v) => $v !== ''));
>             $entry['total'] = count($values);
>
>             if (in_array($type, ['radio', 'check', 'rating'], true)) {
>                 // Breakdown por opcion: count por valor distinto
>                 $counts = [];
>                 foreach ($values as $v) {
>                     $counts[$v] = ($counts[$v] ?? 0) + 1;
>                 }
>                 arsort($counts);
>                 // Si hay options definidas, asegurar que aparezcan TODAS aunque tengan 0.
>                 // Esto vuelve el grafico legible (no aparecen mas opciones de las definidas).
>                 if (!empty($q['options']) && is_array($q['options'])) {
>                     $ordered = [];
>                     foreach ($q['options'] as $opt) {
>                         $ordered[(string) $opt] = $counts[(string) $opt] ?? 0;
>                     }
>                     // Agregar opciones que aparezcan en datos pero no en el schema (raro pero posible)
>                     foreach ($counts as $k => $c) {
>                         if (!array_key_exists((string) $k, $ordered)) {
>                             $ordered[(string) $k] = $c;
>                         }
>                     }
>                     $counts = $ordered;
>                 }
>                 $entry['breakdown'] = $counts;
>             } else {
>                 // text / number: solo guardamos hasta 10 muestras (para vista)
>                 $entry['samples'] = array_slice($values, 0, 10);
>                 if ($type === 'number') {
>                     $nums = array_map('floatval', array_filter($values, fn ($v) => is_numeric($v)));
>                     if (!empty($nums)) {
>                         $entry['stats'] = [
>                             'avg' => round(array_sum($nums) / count($nums), 2),
>                             'min' => min($nums),
>                             'max' => max($nums),
>                         ];
>                     }
>                 }
>             }
>
>             $result[] = $entry;
>         }
>
>         return $result;
>     }
>
>     /**
>      * La columna respuesta_encuesta tiene doble json_encode (bug historico).
>      * Devuelve un array asociativo de la respuesta.
>      */
>     private function decodeResponse(?string $raw): array
>     {
>         if ($raw === null || $raw === '') return [];
>         $first = json_decode($raw, true);
>         if (is_string($first)) {
>             $second = json_decode($first, true);
>             return is_array($second) ? $second : [];
>         }
>         return is_array($first) ? $first : [];
>     }
>
>     /**
>      * Normaliza el rango de fechas. Default: ultimos 30 dias.
>      * @return array{0: Carbon, 1: Carbon}
>      */
>     private function normalizeRange(array $filters): array
>     {
>         $to = !empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : Carbon::today()->endOfDay();
>         $from = !empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : $to->copy()->subDays(29)->startOfDay();
>         if ($from > $to) {
>             [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
>         }
>         return [$from, $to];
>     }
> }
> ```
>
> **Notas técnicas**:
>
> - **N+1 protection**: la query base se ejecuta UNA vez (`get()` al inicio). Las dos pasadas sobre `$completed` son iteraciones en memoria, no queries adicionales. Esto escala bien hasta decenas de miles de respuestas.
> - **Doble json_encode**: el método `decodeResponse` maneja el bug histórico (Meta devuelve un string que se hace `json_encode` ANTES de guardar — ver `RespuestaEncuesta::guardarRespuestaEncuesta`). Es por eso que el reporte legacy hace `json_decode(json_decode(...))`. Aquí lo hacemos defensivo: si solo hay un encode, también funciona.
> - **Limit de 10 muestras** para texto libre: evitamos cargar miles de respuestas largas en el frontend. Si quieres ver todas, ve a la tabla de respuestas individuales.

---

## Prompt 3 — Endpoints de analytics y respuestas

> En Sichat, agrega dos métodos al `SurveyTemplateController` para servir el dashboard.
>
> Abre `Backend/app/Http/Controllers/Admin/SurveyTemplateController.php`. Al final de la clase (antes del `}` final, después de `uniqueSlug`), agrega:
>
> ```php
> /**
>  * Payload del dashboard: KPIs, tendencia, breakdown por pregunta.
>  */
> public function analytics(SurveyTemplate $surveyTemplate, Request $request, \App\Services\Surveys\SurveyAnalyticsService $service): JsonResponse
> {
>     $filters = $request->validate([
>         'from' => 'nullable|date',
>         'to' => 'nullable|date',
>         'user_id' => 'nullable|integer|exists:users,id',
>     ]);
>
>     $data = $service->buildDashboard($surveyTemplate, $filters);
>     return ApiResponse::response('success', 'OK', $data, 200);
> }
>
> /**
>  * Listado paginado de respuestas individuales (para la tabla del dashboard).
>  * Filtros: from, to, user_id, status. Paginacion: page, per_page.
>  */
> public function responses(SurveyTemplate $surveyTemplate, Request $request): JsonResponse
> {
>     $validated = $request->validate([
>         'from' => 'nullable|date',
>         'to' => 'nullable|date',
>         'user_id' => 'nullable|integer|exists:users,id',
>         'status' => 'nullable|string|in:pending,completed',
>         'page' => 'nullable|integer|min:1',
>         'per_page' => 'nullable|integer|min:1|max:100',
>     ]);
>
>     $perPage = (int) ($validated['per_page'] ?? 20);
>
>     $query = \App\Models\RespuestaEncuesta::with(['contacto:id,name,phone', 'usuario:id,name'])
>         ->where('survey_template_id', $surveyTemplate->id)
>         ->when(!empty($validated['from']), fn ($q) => $q->whereDate('created_at', '>=', $validated['from']))
>         ->when(!empty($validated['to']), fn ($q) => $q->whereDate('created_at', '<=', $validated['to']))
>         ->when(!empty($validated['user_id']), fn ($q) => $q->where('id_usuario', $validated['user_id']))
>         ->when(!empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
>         ->orderBy('created_at', 'desc');
>
>     $paginated = $query->paginate($perPage);
>
>     // Decodificar respuesta_encuesta (doble json_encode) para que el frontend
>     // reciba un objeto, no un string anidado.
>     $items = $paginated->getCollection()->map(function ($r) {
>         $decoded = null;
>         if ($r->respuesta_encuesta) {
>             $first = json_decode($r->respuesta_encuesta, true);
>             $decoded = is_string($first) ? json_decode($first, true) : $first;
>         }
>         return [
>             'id' => $r->id,
>             'status' => $r->status,
>             'flow_token' => $r->flow_token,
>             'contacto' => $r->contacto ? ['id' => $r->contacto->id, 'name' => $r->contacto->name, 'phone' => $r->contacto->phone] : null,
>             'usuario' => $r->usuario ? ['id' => $r->usuario->id, 'name' => $r->usuario->name] : null,
>             'response' => $decoded ?: null,
>             'created_at' => $r->created_at?->toIso8601String(),
>             'answered_at' => $r->answered_at?->toIso8601String(),
>         ];
>     });
>
>     return ApiResponse::response('success', 'OK', [
>         'data' => $items,
>         'meta' => [
>             'current_page' => $paginated->currentPage(),
>             'last_page' => $paginated->lastPage(),
>             'per_page' => $paginated->perPage(),
>             'total' => $paginated->total(),
>         ],
>     ], 200);
> }
> ```
>
> Asegúrate de tener el `use Illuminate\Http\Request;` arriba (probablemente ya está).
>
> **Y registra las rutas**: en `Backend/routes/Admin/RoutesSurveyTemplates.php`, dentro del `Route::prefix('admin')->group(...)`, agrega:
>
> ```php
> Route::get('/survey-templates/{surveyTemplate}/analytics', [SurveyTemplateController::class, 'analytics']);
> Route::get('/survey-templates/{surveyTemplate}/responses', [SurveyTemplateController::class, 'responses']);
> ```
>
> Verifica con `php artisan route:list | grep survey-templates`. Deben aparecer 8 rutas (las 6 anteriores + 2 nuevas).

---

## Prompt 4 — Service axios del frontend

> En Sichat (Frontend), edita `Frontend/src/services/SurveyTemplatesService.js`. Agrega dos métodos nuevos al objeto exportado:
>
> ```js
> analytics(id, params = {}) {
>     return axios.get(`${BASE}/${id}/analytics`, { params })
> },
> responses(id, params = {}) {
>     return axios.get(`${BASE}/${id}/responses`, { params })
> },
> ```
>
> El service queda así:
>
> ```js
> import axios from 'axios'
>
> const BASE = '/admin/survey-templates'
>
> export default {
>     list(params = {}) {
>         return axios.get(BASE, { params })
>     },
>     show(id) {
>         return axios.get(`${BASE}/${id}`)
>     },
>     create(data) {
>         return axios.post(BASE, data)
>     },
>     update(id, data) {
>         return axios.put(`${BASE}/${id}`, data)
>     },
>     remove(id) {
>         return axios.delete(`${BASE}/${id}`)
>     },
>     toggleActive(id) {
>         return axios.post(`${BASE}/${id}/toggle-active`)
>     },
>     analytics(id, params = {}) {
>         return axios.get(`${BASE}/${id}/analytics`, { params })
>     },
>     responses(id, params = {}) {
>         return axios.get(`${BASE}/${id}/responses`, { params })
>     },
> }
> ```

---

## Prompt 5 — Componente `KpiGrid.vue`

> En Sichat (Frontend), crea `Frontend/src/components/Admin/Encuestas/Dashboards/KpiGrid.vue`. Es la grilla de 4 tarjetas KPI que se muestra arriba del dashboard.
>
> Crea la carpeta `Frontend/src/components/Admin/Encuestas/Dashboards/` si no existe.
>
> ```vue
> <template>
>     <div class="kpi-grid">
>         <article class="kpi-card kpi-card--primary">
>             <div class="kpi-card__top">
>                 <span class="kpi-card__title">Enviadas</span>
>                 <div class="kpi-card__icon kpi-card__icon--sent">
>                     <v-icon size="20">mdi-send-outline</v-icon>
>                 </div>
>             </div>
>             <div class="kpi-card__value">{{ kpis.sent ?? 0 }}</div>
>             <div class="kpi-card__detail">en el período seleccionado</div>
>         </article>
>
>         <article class="kpi-card">
>             <div class="kpi-card__top">
>                 <span class="kpi-card__title">Contestadas</span>
>                 <div class="kpi-card__icon kpi-card__icon--completed">
>                     <v-icon size="20">mdi-check-circle-outline</v-icon>
>                 </div>
>             </div>
>             <div class="kpi-card__value">{{ kpis.completed ?? 0 }}</div>
>             <div class="kpi-card__detail">{{ kpis.pending ?? 0 }} aún pendientes</div>
>         </article>
>
>         <article class="kpi-card">
>             <div class="kpi-card__top">
>                 <span class="kpi-card__title">Tasa de respuesta</span>
>                 <div class="kpi-card__icon kpi-card__icon--rate">
>                     <v-icon size="20">mdi-percent-outline</v-icon>
>                 </div>
>             </div>
>             <div class="kpi-card__value">{{ kpis.completion_rate ?? 0 }}%</div>
>             <div class="kpi-card__detail">contestadas / enviadas</div>
>         </article>
>
>         <article class="kpi-card">
>             <div class="kpi-card__top">
>                 <span class="kpi-card__title">Período</span>
>                 <div class="kpi-card__icon kpi-card__icon--period">
>                     <v-icon size="20">mdi-calendar-range</v-icon>
>                 </div>
>             </div>
>             <div class="kpi-card__value">{{ period?.days ?? 0 }} días</div>
>             <div class="kpi-card__detail">{{ formatRange(period) }}</div>
>         </article>
>     </div>
> </template>
>
> <script setup>
> defineProps({
>     kpis: { type: Object, default: () => ({}) },
>     period: { type: Object, default: () => ({}) },
> })
>
> function formatRange(p) {
>     if (!p?.from || !p?.to) return ''
>     const from = new Date(p.from).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })
>     const to = new Date(p.to).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })
>     return `${from} → ${to}`
> }
> </script>
>
> <style scoped>
> .kpi-grid {
>     display: grid;
>     gap: 16px;
>     grid-template-columns: repeat(4, 1fr);
>     margin-bottom: 24px;
> }
> @media (max-width: 1100px) {
>     .kpi-grid { grid-template-columns: repeat(2, 1fr); }
> }
> @media (max-width: 600px) {
>     .kpi-grid { grid-template-columns: 1fr; }
> }
>
> .kpi-card {
>     background: white;
>     border: 1px solid #e5e7eb;
>     border-radius: 12px;
>     padding: 20px;
>     display: flex;
>     flex-direction: column;
>     gap: 8px;
>     transition: box-shadow .15s ease;
> }
> .kpi-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,.04); }
> .kpi-card--primary {
>     background: linear-gradient(135deg, #128b7e 0%, #0a6e63 100%);
>     border: none;
>     color: white;
> }
> .kpi-card--primary .kpi-card__title,
> .kpi-card--primary .kpi-card__detail { color: rgba(255,255,255,.85); }
> .kpi-card--primary .kpi-card__icon { background: rgba(255,255,255,.18); color: white; }
>
> .kpi-card__top {
>     display: flex;
>     align-items: center;
>     justify-content: space-between;
> }
> .kpi-card__title {
>     font-size: 13px;
>     font-weight: 500;
>     color: #6b7280;
>     text-transform: uppercase;
>     letter-spacing: .03em;
> }
> .kpi-card__icon {
>     width: 36px;
>     height: 36px;
>     border-radius: 9px;
>     display: flex;
>     align-items: center;
>     justify-content: center;
>     background: #f3f4f6;
>     color: #6b7280;
> }
> .kpi-card__icon--sent { background: rgba(255,255,255,.18); }
> .kpi-card__icon--completed { background: #d1fae5; color: #065f46; }
> .kpi-card__icon--rate { background: #fef3c7; color: #92400e; }
> .kpi-card__icon--period { background: #e0e7ff; color: #3730a3; }
> .kpi-card__value {
>     font-size: 32px;
>     font-weight: 700;
>     line-height: 1;
> }
> .kpi-card__detail {
>     font-size: 13px;
>     color: #6b7280;
> }
> </style>
> ```

---

## Prompt 6 — Componente `TrendChart.vue`

> En Sichat (Frontend), crea `Frontend/src/components/Admin/Encuestas/Dashboards/TrendChart.vue`. Gráfica de línea con la tendencia diaria de respuestas. Usa chart.js (ya está como dependencia de sichat).
>
> ```vue
> <template>
>     <article class="chart-card">
>         <header class="chart-card__header">
>             <p class="chart-card__label">Actividad</p>
>             <h2>Respuestas por día</h2>
>         </header>
>         <div class="chart-card__body">
>             <canvas ref="canvasRef"></canvas>
>             <div v-if="!hasData" class="chart-empty">
>                 <v-icon size="32" color="grey-lighten-1">mdi-chart-line</v-icon>
>                 <span>Sin respuestas en el período</span>
>             </div>
>         </div>
>     </article>
> </template>
>
> <script setup>
> import { ref, onMounted, watch, onBeforeUnmount, nextTick, computed } from 'vue'
> import { Chart, registerables } from 'chart.js'
>
> Chart.register(...registerables)
>
> const props = defineProps({
>     trend: { type: Array, default: () => [] },
> })
>
> const canvasRef = ref(null)
> let chart = null
>
> const hasData = computed(() => props.trend.some((p) => p.count > 0))
>
> function render() {
>     if (chart) {
>         chart.destroy()
>         chart = null
>     }
>     if (!canvasRef.value || !props.trend.length) return
>
>     const ctx = canvasRef.value.getContext('2d')
>     chart = new Chart(ctx, {
>         type: 'line',
>         data: {
>             labels: props.trend.map((p) => {
>                 const d = new Date(p.date + 'T00:00:00')
>                 return d.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })
>             }),
>             datasets: [{
>                 label: 'Respuestas',
>                 data: props.trend.map((p) => p.count),
>                 borderColor: '#128b7e',
>                 backgroundColor: 'rgba(18,139,126,.12)',
>                 fill: true,
>                 tension: 0.3,
>                 pointRadius: 3,
>                 pointBackgroundColor: '#128b7e',
>             }],
>         },
>         options: {
>             responsive: true,
>             maintainAspectRatio: false,
>             plugins: {
>                 legend: { display: false },
>                 tooltip: { mode: 'index', intersect: false },
>             },
>             scales: {
>                 y: { beginAtZero: true, ticks: { precision: 0 } },
>                 x: { ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
>             },
>         },
>     })
> }
>
> watch(() => props.trend, async () => { await nextTick(); render() }, { deep: true })
> onMounted(() => { nextTick(render) })
> onBeforeUnmount(() => chart?.destroy())
> </script>
>
> <style scoped>
> .chart-card {
>     background: white;
>     border: 1px solid #e5e7eb;
>     border-radius: 12px;
>     padding: 20px;
> }
> .chart-card__header { margin-bottom: 16px; }
> .chart-card__label {
>     font-size: 11px;
>     font-weight: 600;
>     color: #128b7e;
>     text-transform: uppercase;
>     letter-spacing: .08em;
>     margin: 0 0 4px;
> }
> .chart-card__header h2 {
>     font-size: 17px;
>     font-weight: 600;
>     margin: 0;
> }
> .chart-card__body {
>     position: relative;
>     height: 280px;
> }
> .chart-empty {
>     position: absolute;
>     inset: 0;
>     display: flex;
>     align-items: center;
>     justify-content: center;
>     flex-direction: column;
>     gap: 8px;
>     color: #9ca3af;
>     background: white;
> }
> </style>
> ```

---

## Prompt 7 — Componente `QuestionChart.vue`

> En Sichat (Frontend), crea `Frontend/src/components/Admin/Encuestas/Dashboards/QuestionChart.vue`. Componente que recibe UNA pregunta del breakdown y decide cómo graficarla según su tipo: `radio` y `rating` → barras horizontales, `check` → barras horizontales, `text`/`number` → lista de muestras (sin gráfica).
>
> ```vue
> <template>
>     <article class="qchart-card">
>         <header class="qchart-card__header">
>             <div>
>                 <span class="qchart-card__type">{{ typeLabel(question.type) }}</span>
>                 <h3 class="qchart-card__title">{{ question.text }}</h3>
>             </div>
>             <v-chip size="x-small" variant="tonal" color="primary">{{ question.total }} respuestas</v-chip>
>         </header>
>
>         <div v-if="isChartable" class="qchart-card__body">
>             <canvas ref="canvasRef" :style="{ height: chartHeight + 'px' }"></canvas>
>         </div>
>
>         <div v-else-if="question.samples?.length" class="qchart-samples">
>             <div v-if="question.stats" class="qchart-stats">
>                 <div><span>Promedio</span><strong>{{ question.stats.avg }}</strong></div>
>                 <div><span>Mínimo</span><strong>{{ question.stats.min }}</strong></div>
>                 <div><span>Máximo</span><strong>{{ question.stats.max }}</strong></div>
>             </div>
>             <p class="qchart-samples__label">Muestras recientes:</p>
>             <ul class="qchart-samples__list">
>                 <li v-for="(s, i) in question.samples" :key="i">{{ s }}</li>
>             </ul>
>         </div>
>
>         <div v-else class="qchart-empty">
>             <v-icon size="24" color="grey-lighten-1">mdi-database-off-outline</v-icon>
>             <span>Sin respuestas para esta pregunta</span>
>         </div>
>     </article>
> </template>
>
> <script setup>
> import { ref, onMounted, watch, onBeforeUnmount, nextTick, computed } from 'vue'
> import { Chart, registerables } from 'chart.js'
>
> Chart.register(...registerables)
>
> const props = defineProps({
>     question: { type: Object, required: true },
> })
>
> const canvasRef = ref(null)
> let chart = null
>
> const isChartable = computed(() => {
>     return ['radio', 'check', 'rating'].includes(props.question.type)
>         && props.question.breakdown
>         && Object.keys(props.question.breakdown).length > 0
> })
>
> const chartHeight = computed(() => {
>     const n = Object.keys(props.question.breakdown ?? {}).length
>     // Altura adaptativa: 36px por barra, mínimo 140, máximo 480.
>     return Math.max(140, Math.min(480, 60 + n * 36))
> })
>
> function typeLabel(t) {
>     return { radio: 'Selección única', check: 'Selección múltiple', rating: 'Calificación', text: 'Texto libre', number: 'Número' }[t] || t
> }
>
> function render() {
>     if (chart) {
>         chart.destroy()
>         chart = null
>     }
>     if (!isChartable.value || !canvasRef.value) return
>
>     const labels = Object.keys(props.question.breakdown)
>     const data = Object.values(props.question.breakdown)
>     const ctx = canvasRef.value.getContext('2d')
>
>     chart = new Chart(ctx, {
>         type: 'bar',
>         data: {
>             labels,
>             datasets: [{
>                 label: 'Respuestas',
>                 data,
>                 backgroundColor: '#128b7e',
>                 borderRadius: 6,
>                 maxBarThickness: 28,
>             }],
>         },
>         options: {
>             indexAxis: 'y',
>             responsive: true,
>             maintainAspectRatio: false,
>             plugins: {
>                 legend: { display: false },
>                 tooltip: {
>                     callbacks: {
>                         label: (ctx) => {
>                             const total = data.reduce((a, b) => a + b, 0)
>                             const pct = total > 0 ? Math.round((ctx.parsed.x / total) * 100) : 0
>                             return `${ctx.parsed.x} respuestas (${pct}%)`
>                         },
>                     },
>                 },
>             },
>             scales: {
>                 x: { beginAtZero: true, ticks: { precision: 0 } },
>                 y: { ticks: { autoSkip: false } },
>             },
>         },
>     })
> }
>
> watch(() => props.question, async () => { await nextTick(); render() }, { deep: true })
> onMounted(() => { nextTick(render) })
> onBeforeUnmount(() => chart?.destroy())
> </script>
>
> <style scoped>
> .qchart-card {
>     background: white;
>     border: 1px solid #e5e7eb;
>     border-radius: 12px;
>     padding: 20px;
> }
> .qchart-card__header {
>     display: flex;
>     align-items: flex-start;
>     justify-content: space-between;
>     gap: 12px;
>     margin-bottom: 16px;
> }
> .qchart-card__type {
>     font-size: 11px;
>     font-weight: 600;
>     color: #128b7e;
>     text-transform: uppercase;
>     letter-spacing: .08em;
> }
> .qchart-card__title {
>     font-size: 16px;
>     font-weight: 600;
>     margin: 4px 0 0;
>     color: #111827;
> }
> .qchart-card__body { position: relative; }
> .qchart-samples__label {
>     font-size: 12px;
>     color: #6b7280;
>     margin: 8px 0;
>     text-transform: uppercase;
>     letter-spacing: .05em;
>     font-weight: 600;
> }
> .qchart-samples__list {
>     list-style: none;
>     padding: 0;
>     margin: 0;
> }
> .qchart-samples__list li {
>     padding: 8px 12px;
>     background: #f9fafb;
>     border-radius: 6px;
>     margin-bottom: 6px;
>     font-size: 14px;
> }
> .qchart-stats {
>     display: grid;
>     grid-template-columns: repeat(3, 1fr);
>     gap: 12px;
>     margin-bottom: 12px;
> }
> .qchart-stats > div {
>     background: #f9fafb;
>     padding: 12px;
>     border-radius: 8px;
>     text-align: center;
> }
> .qchart-stats > div span {
>     display: block;
>     font-size: 11px;
>     color: #6b7280;
>     text-transform: uppercase;
>     letter-spacing: .05em;
>     margin-bottom: 4px;
> }
> .qchart-stats > div strong {
>     font-size: 18px;
>     color: #111827;
> }
> .qchart-empty {
>     display: flex;
>     align-items: center;
>     justify-content: center;
>     gap: 8px;
>     padding: 24px;
>     color: #9ca3af;
> }
> </style>
> ```

---

## Prompt 8 — Componente `ResponsesTable.vue`

> En Sichat (Frontend), crea `Frontend/src/components/Admin/Encuestas/Dashboards/ResponsesTable.vue`. Tabla paginada de respuestas individuales con expand para ver el JSON completo de la respuesta.
>
> ```vue
> <template>
>     <article class="responses-card">
>         <header class="responses-card__header">
>             <div>
>                 <p class="responses-card__label">Detalle</p>
>                 <h2>Respuestas individuales</h2>
>             </div>
>         </header>
>
>         <v-data-table
>             :headers="headers"
>             :items="items"
>             :loading="loading"
>             density="comfortable"
>             :items-per-page="meta.per_page || 20"
>             hide-default-footer
>             no-data-text="No hay respuestas en este período."
>             show-expand
>             v-model:expanded="expanded"
>         >
>             <template #item.contacto="{ item }">
>                 <div v-if="item.contacto">
>                     <div class="font-weight-medium">{{ item.contacto.name || '(sin nombre)' }}</div>
>                     <div class="text-caption text-grey">{{ item.contacto.phone }}</div>
>                 </div>
>                 <span v-else class="text-grey">—</span>
>             </template>
>
>             <template #item.usuario="{ item }">
>                 <span v-if="item.usuario">{{ item.usuario.name }}</span>
>                 <span v-else class="text-grey">—</span>
>             </template>
>
>             <template #item.status="{ item }">
>                 <v-chip
>                     :color="item.status === 'completed' ? 'success' : 'warning'"
>                     size="x-small"
>                     variant="tonal"
>                 >{{ item.status }}</v-chip>
>             </template>
>
>             <template #item.answered_at="{ item }">
>                 <span v-if="item.answered_at">{{ fmtFecha(item.answered_at) }}</span>
>                 <span v-else class="text-grey">—</span>
>             </template>
>
>             <template #expanded-row="{ columns, item }">
>                 <tr>
>                     <td :colspan="columns.length" class="expanded-cell">
>                         <div v-if="item.response">
>                             <div class="text-caption text-grey mb-2">Respuesta completa:</div>
>                             <ul class="response-list">
>                                 <li v-for="(value, key) in cleanResponse(item.response)" :key="key">
>                                     <strong>{{ findQuestionText(key) }}</strong>
>                                     <span>{{ formatValue(value) }}</span>
>                                 </li>
>                             </ul>
>                         </div>
>                         <div v-else class="text-caption text-grey">Sin respuesta aún.</div>
>                     </td>
>                 </tr>
>             </template>
>         </v-data-table>
>
>         <div class="responses-card__pager">
>             <v-btn size="small" variant="tonal" :disabled="meta.current_page <= 1" @click="$emit('page', meta.current_page - 1)">
>                 <v-icon start>mdi-chevron-left</v-icon> Anterior
>             </v-btn>
>             <span class="responses-card__pager-info">
>                 Página {{ meta.current_page }} de {{ meta.last_page }} · {{ meta.total }} respuestas
>             </span>
>             <v-btn size="small" variant="tonal" :disabled="meta.current_page >= meta.last_page" @click="$emit('page', meta.current_page + 1)">
>                 Siguiente <v-icon end>mdi-chevron-right</v-icon>
>             </v-btn>
>         </div>
>     </article>
> </template>
>
> <script setup>
> import { ref } from 'vue'
>
> const props = defineProps({
>     items: { type: Array, default: () => [] },
>     meta: { type: Object, default: () => ({ current_page: 1, last_page: 1, per_page: 20, total: 0 }) },
>     loading: { type: Boolean, default: false },
>     questionsSchema: { type: Array, default: () => [] },
> })
> defineEmits(['page'])
>
> const expanded = ref([])
>
> const headers = [
>     { title: 'Contacto', key: 'contacto', sortable: false },
>     { title: 'Atendido por', key: 'usuario', sortable: false },
>     { title: 'Estado', key: 'status', align: 'center', width: '110px' },
>     { title: 'Contestada', key: 'answered_at', width: '160px' },
>     { title: '', key: 'data-table-expand', sortable: false },
> ]
>
> function fmtFecha(iso) {
>     if (!iso) return ''
>     return new Date(iso).toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
> }
>
> function findQuestionText(key) {
>     const q = props.questionsSchema.find((q) => q.key === key)
>     return q?.text || key
> }
>
> function cleanResponse(response) {
>     // Quitar flow_token del objeto al iterar
>     const out = {}
>     for (const [k, v] of Object.entries(response || {})) {
>         if (k === 'flow_token') continue
>         out[k] = v
>     }
>     return out
> }
>
> function formatValue(v) {
>     if (Array.isArray(v)) return v.join(', ')
>     return String(v ?? '')
> }
> </script>
>
> <style scoped>
> .responses-card {
>     background: white;
>     border: 1px solid #e5e7eb;
>     border-radius: 12px;
>     padding: 20px;
> }
> .responses-card__header { margin-bottom: 16px; }
> .responses-card__label {
>     font-size: 11px;
>     font-weight: 600;
>     color: #128b7e;
>     text-transform: uppercase;
>     letter-spacing: .08em;
>     margin: 0 0 4px;
> }
> .responses-card__header h2 {
>     font-size: 17px;
>     font-weight: 600;
>     margin: 0;
> }
> .responses-card__pager {
>     display: flex;
>     align-items: center;
>     justify-content: space-between;
>     padding-top: 16px;
>     gap: 12px;
> }
> .responses-card__pager-info {
>     font-size: 13px;
>     color: #6b7280;
> }
> .expanded-cell {
>     padding: 16px !important;
>     background: #f9fafb !important;
> }
> .response-list {
>     list-style: none;
>     padding: 0;
>     margin: 0;
> }
> .response-list li {
>     padding: 8px 0;
>     border-bottom: 1px dashed #e5e7eb;
>     display: flex;
>     justify-content: space-between;
>     gap: 16px;
> }
> .response-list li:last-child { border-bottom: none; }
> .response-list strong { color: #374151; }
> .response-list span { color: #6b7280; text-align: right; }
> </style>
> ```

---

## Prompt 9 — Conectar el dashboard en `Encuestas.vue`

> En Sichat (Frontend), edita `Frontend/src/views/Admin/Encuestas.vue`. El tab "Dashboard" hoy es un placeholder. Reemplázalo por un dashboard real con: selector de plantilla, filtros (rango + consultor), KPIs, tendencia, gráficas por pregunta, tabla de respuestas, exportar.
>
> Cambios completos:
>
> **1. En el `<script setup>`**, agrega imports y estado:
>
> ```js
> import KpiGrid from '@/components/Admin/Encuestas/Dashboards/KpiGrid.vue'
> import TrendChart from '@/components/Admin/Encuestas/Dashboards/TrendChart.vue'
> import QuestionChart from '@/components/Admin/Encuestas/Dashboards/QuestionChart.vue'
> import ResponsesTable from '@/components/Admin/Encuestas/Dashboards/ResponsesTable.vue'
> import ConsultorService from '@/services/ConsultorService'
> import axios from 'axios'
>
> // Dashboard state
> const dashTemplateId = ref(null)
> const dashFilters = ref({
>     from: defaultFromDate(),
>     to: defaultToDate(),
>     user_id: null,
> })
> const dashLoading = ref(false)
> const dashData = ref(null) // { period, kpis, trend, questions }
> const responsesData = ref({ items: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } })
> const responsesLoading = ref(false)
> const responsesPage = ref(1)
> const consultores = ref([])
>
> function defaultFromDate() {
>     const d = new Date()
>     d.setDate(d.getDate() - 29)
>     return d.toISOString().slice(0, 10)
> }
> function defaultToDate() {
>     return new Date().toISOString().slice(0, 10)
> }
>
> // Plantilla seleccionada por defecto al cargar
> const dashTemplate = computed(() =>
>     plantillas.value.find((p) => p.id === dashTemplateId.value) || null
> )
>
> async function loadDashboard() {
>     if (!dashTemplateId.value) {
>         dashData.value = null
>         return
>     }
>     dashLoading.value = true
>     try {
>         const params = { ...dashFilters.value }
>         if (!params.user_id) delete params.user_id
>         const { data } = await SurveyTemplatesService.analytics(dashTemplateId.value, params)
>         dashData.value = data.dataset
>         // También cargar respuestas (página 1)
>         responsesPage.value = 1
>         await loadResponses()
>     } catch (e) {
>         showErrorDialogTemprary(e)
>     } finally {
>         dashLoading.value = false
>     }
> }
>
> async function loadResponses() {
>     if (!dashTemplateId.value) return
>     responsesLoading.value = true
>     try {
>         const params = {
>             ...dashFilters.value,
>             page: responsesPage.value,
>             per_page: 20,
>         }
>         if (!params.user_id) delete params.user_id
>         const { data } = await SurveyTemplatesService.responses(dashTemplateId.value, params)
>         responsesData.value = {
>             items: data.dataset?.data || [],
>             meta: data.dataset?.meta || responsesData.value.meta,
>         }
>     } catch (e) {
>         showErrorDialogTemprary(e)
>     } finally {
>         responsesLoading.value = false
>     }
> }
>
> async function loadConsultores() {
>     try {
>         const { data } = await ConsultorService.get()
>         consultores.value = data.dataset ?? data.data ?? []
>     } catch (e) {
>         consultores.value = []
>     }
> }
>
> function onPageChange(page) {
>     responsesPage.value = page
>     loadResponses()
> }
>
> function exportarExcel() {
>     if (!dashTemplate.value) return
>     const payload = {
>         fecha_inicio: dashFilters.value.from,
>         fecha_fin: dashFilters.value.to,
>         usuario_id: dashFilters.value.user_id || null,
>     }
>     axios.post('/exportar/encuestas/excel', payload, { responseType: 'blob' })
>         .then((res) => {
>             const url = window.URL.createObjectURL(new Blob([res.data]))
>             const link = document.createElement('a')
>             link.href = url
>             link.setAttribute('download', `encuestas-${dashTemplate.value.slug}.xlsx`)
>             document.body.appendChild(link)
>             link.click()
>             link.remove()
>         })
>         .catch((e) => showErrorDialogTemprary(e))
> }
>
> // Cuando se carga la lista de plantillas, seleccionar la primera activa por default
> watch(plantillas, (newList) => {
>     if (!dashTemplateId.value && newList.length) {
>         const firstActive = newList.find((p) => p.is_active) || newList[0]
>         dashTemplateId.value = firstActive.id
>         loadDashboard()
>     }
> })
>
> // Al cambiar template o filtros, recargar
> watch([dashTemplateId, () => dashFilters.value.from, () => dashFilters.value.to, () => dashFilters.value.user_id], loadDashboard)
>
> onMounted(() => {
>     loadConsultores()
> })
> ```
>
> Asegúrate de tener `watch` en el import desde 'vue' al inicio del script:
>
> ```js
> import { ref, computed, onMounted, watch } from 'vue'
> ```
>
> **2. En el `<template>`**, reemplaza COMPLETO el `<v-window-item value="dashboard">` (el placeholder) por:
>
> ```html
> <v-window-item value="dashboard">
>     <!-- Toolbar: selector de plantilla + filtros -->
>     <div class="dash-toolbar">
>         <v-select
>             v-model="dashTemplateId"
>             :items="plantillas"
>             item-title="name"
>             item-value="id"
>             label="Plantilla"
>             prepend-inner-icon="mdi-poll"
>             variant="outlined"
>             density="comfortable"
>             rounded="lg"
>             hide-details
>             style="min-width: 280px"
>         />
>         <v-text-field
>             v-model="dashFilters.from"
>             type="date"
>             label="Desde"
>             prepend-inner-icon="mdi-calendar-start"
>             variant="outlined"
>             density="comfortable"
>             rounded="lg"
>             hide-details
>             style="max-width: 180px"
>         />
>         <v-text-field
>             v-model="dashFilters.to"
>             type="date"
>             label="Hasta"
>             prepend-inner-icon="mdi-calendar-end"
>             variant="outlined"
>             density="comfortable"
>             rounded="lg"
>             hide-details
>             style="max-width: 180px"
>         />
>         <v-autocomplete
>             v-model="dashFilters.user_id"
>             :items="consultores"
>             item-title="name"
>             item-value="id"
>             label="Consultor (opcional)"
>             prepend-inner-icon="mdi-account-outline"
>             variant="outlined"
>             density="comfortable"
>             rounded="lg"
>             hide-details
>             clearable
>             style="min-width: 220px"
>         />
>         <v-spacer />
>         <v-btn variant="tonal" color="sibot" rounded="lg" :disabled="!dashTemplate" @click="exportarExcel">
>             <v-icon start>mdi-microsoft-excel</v-icon> Exportar Excel
>         </v-btn>
>     </div>
>
>     <!-- Loading state -->
>     <div v-if="dashLoading && !dashData" class="dash-loading">
>         <v-progress-circular indeterminate color="sibot" size="48" />
>         <p>Cargando dashboard…</p>
>     </div>
>
>     <!-- Empty state -->
>     <div v-else-if="!dashTemplateId" class="empty-state" style="padding: 64px 24px; text-align: center;">
>         <v-icon size="48" color="grey-lighten-1">mdi-poll</v-icon>
>         <h2 style="margin-top: 12px;">Selecciona una plantilla</h2>
>         <p style="color: #6b7280; margin-top: 8px;">
>             Elige una plantilla del selector para ver sus resultados.
>         </p>
>     </div>
>
>     <!-- Dashboard real -->
>     <template v-else-if="dashData">
>         <KpiGrid :kpis="dashData.kpis" :period="dashData.period" />
>
>         <div class="dash-grid">
>             <TrendChart :trend="dashData.trend" />
>             <div class="dash-questions">
>                 <QuestionChart
>                     v-for="q in dashData.questions"
>                     :key="q.key"
>                     :question="q"
>                 />
>             </div>
>         </div>
>
>         <div class="mt-4">
>             <ResponsesTable
>                 :items="responsesData.items"
>                 :meta="responsesData.meta"
>                 :loading="responsesLoading"
>                 :questions-schema="dashTemplate?.questions_schema || []"
>                 @page="onPageChange"
>             />
>         </div>
>     </template>
> </v-window-item>
> ```
>
> **3. En el `<style scoped>`** (o agrégalas al existente), añade los estilos del dashboard:
>
> ```css
> .dash-toolbar {
>     display: flex;
>     gap: 12px;
>     flex-wrap: wrap;
>     align-items: center;
>     margin-bottom: 20px;
>     padding: 16px;
>     background: white;
>     border: 1px solid #e5e7eb;
>     border-radius: 12px;
> }
> .dash-loading {
>     display: flex;
>     flex-direction: column;
>     align-items: center;
>     justify-content: center;
>     padding: 64px 24px;
>     gap: 16px;
>     color: #6b7280;
> }
> .dash-grid {
>     display: grid;
>     grid-template-columns: 1fr;
>     gap: 16px;
>     margin-bottom: 16px;
> }
> .dash-questions {
>     display: grid;
>     grid-template-columns: repeat(2, 1fr);
>     gap: 16px;
> }
> @media (max-width: 900px) {
>     .dash-questions { grid-template-columns: 1fr; }
> }
> ```
>
> **4. (Opcional)** Si quieres que el tab dashboard arranque seleccionado ahora que sí tiene contenido, deja `const tab = ref('dashboard')` como está. Si lo cambiaste a `'plantillas'` mientras hacías Tanda 2, ya puedes volverlo a `'dashboard'`.

---

## Prompt 10 — Smoke test del dashboard

> Verifica que Tanda 3 quedó funcional:
>
> 1. Backend: `php artisan route:list | grep survey-templates` muestra 8 rutas (las 6 anteriores + `analytics` + `responses`).
>
> 2. Backend tinker — endpoint de analytics responde:
>    ```bash
>    php artisan tinker
>    >>> $svc = app(\App\Services\Surveys\SurveyAnalyticsService::class);
>    >>> $tpl = \App\Models\SurveyTemplate::find(1);
>    >>> dump($svc->buildDashboard($tpl, []));
>    ```
>    Debe devolver un array con keys `period`, `kpis`, `trend`, `questions`. Ninguna excepción.
>
> 3. Frontend: navega a `/encuestas`. El tab "Dashboard" ya NO muestra el placeholder. En la toolbar:
>    - El selector "Plantilla" carga las plantillas y selecciona la primera activa automáticamente.
>    - "Desde" y "Hasta" vienen pre-llenados con los últimos 30 días.
>    - El consultor está vacío (opcional).
>
> 4. Los KPIs aparecen: Enviadas, Contestadas, Tasa de respuesta, Período. Si tu BD tiene datos viejos (después del backfill de Tanda 1), deben verse números coherentes.
>
> 5. La gráfica "Respuestas por día" se renderiza. Si hay datos, líneas con puntos. Si no, el empty state "Sin respuestas en el período".
>
> 6. Por cada pregunta del schema legacy aparece una QuestionChart:
>    - Las 4 preguntas tipo `radio` muestran barras horizontales con las respuestas reales agrupadas.
>    - La pregunta tipo `check` también muestra barras.
>    - Hover sobre una barra muestra tooltip con `N respuestas (XX%)`.
>
> 7. Tabla de respuestas individuales abajo: muestra hasta 20 por página. Click en la flecha de expand muestra el JSON completo con preguntas-respuestas legibles (no el JSON crudo).
>
> 8. Cambia el rango de fechas. Todo se recarga (KPIs, gráficas, tabla).
>
> 9. Selecciona un consultor. Todo se filtra por ese consultor. Limpia el filtro: vuelven todos los datos.
>
> 10. Cambia de plantilla (si tienes más de una creada en Tanda 2). El dashboard se recarga con las preguntas y datos de la nueva plantilla.
>
> 11. Aprieta "Exportar Excel". Debe descargar un archivo `encuestas-<slug>.xlsx`. Como reusa el endpoint legacy `/exportar/encuestas/excel`, la estructura del Excel es la misma que ya tienes (con las preguntas resueltas del template gracias al refactor de Tanda 1).
>
> 12. Cambia a tab "Plantillas" y de vuelta a "Dashboard". Las gráficas se re-renderizan correctamente (los `onBeforeUnmount` destruyen los Chart correctamente). No deben aparecer warnings de canvas reusado en la consola.

---

## Notas finales Tanda 3

- **Performance**: el `buildDashboard` carga todas las respuestas en memoria con `get()`. Está bien hasta ~50k respuestas por plantilla por período. Si crece más, usar `chunk()` o agregar en SQL con `selectRaw`. Por ahora la versión simple gana en legibilidad.
- **Exportar a Excel**: reusa el endpoint legacy `/exportar/encuestas/excel`. Como ese endpoint en Tanda 1 ya quedó leyendo las preguntas del `SurveyTemplate`, automáticamente funciona para cualquier plantilla. PDF también funciona si lo necesitas (cambia el parámetro `formato`).
- **`flow_token` se descarta** en el listado de respuestas individuales (líneas `cleanResponse` y filtro en `decodeResponse`). El usuario no necesita verlo, ya cumplió su función al correlacionar webhook con envío.
- **Tipos `text` y `number`** no se grafican (no tiene sentido). Se muestran como lista de muestras recientes (hasta 10). Para `number` además se calculan `avg`/`min`/`max`. Si quieres ver TODAS las muestras de texto, ve a la tabla de respuestas individuales y expande la fila.
- **Mejoras futuras posibles** (no incluidas en esta tanda): segmentación por bot_phone, comparación entre dos períodos, NPS calculado automáticamente (si una pregunta tipo `rating` se marca como NPS), drill-down en una barra para ver las respuestas que la generaron. Todo eso es trabajo adicional sobre la base que esta tanda deja.

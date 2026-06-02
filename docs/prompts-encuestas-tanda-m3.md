# Tanda M3 — Comparar dos períodos lado a lado

## Objetivo

Permitir activar un modo "comparativo" en el dashboard: el usuario elige un período secundario y todo el dashboard (KPIs, NPS, tendencia, gráficas por pregunta) muestra ambos lado a lado con indicadores de variación.

## Diseño aplicado (confirmado en el documento de diseño)

- **Sin migración**: el endpoint `analytics` no cambia, el frontend lo llama DOS veces con rangos distintos y mezcla en una estructura `compare`.
- **Switch en la toolbar** "Comparar con período anterior". Al activarse, se calcula automáticamente el rango comparativo como los N días inmediatamente anteriores. El usuario puede editar.
- **KPI cards** muestran variación con flecha `↑ +12%` (verde si subió, rojo si bajó).
- **Tendencia** muestra dos líneas (actual sólida verde, comparativa punteada gris).
- **Gráficas por pregunta** muestran barras agrupadas (actual verde, comparativa gris).
- **NPS** muestra "score actual vs score comparativo" en una línea adicional.
- **Tabla de respuestas individuales NO se duplica** — sigue mostrando solo el período actual.
- **Filtros respetados**: el comparativo hereda los mismos `bot_phone_id` y `user_id`, solo cambian las fechas.

---

## Prompt M3.1 — Lógica del modo comparar en `Encuestas.vue`

> En Sichat (Frontend), edita `Frontend/src/views/Admin/Encuestas.vue`. Hay que agregar:
>
> 1. Estado para el modo comparar (switch + fechas comparativas).
> 2. Función auxiliar que sugiere fechas comparativas automáticas.
> 3. Llamada paralela al endpoint `analytics` cuando el comparativo está activo.
> 4. UI: switch + dos inputs de fecha (visibles solo si el switch está activo).
>
> **Cambio 1** — En el `<script setup>`, agrega estado nuevo. Cerca de `dashFilters`:
>
> ```js
> const compareEnabled = ref(false)
> const compareFilters = ref({
>     from: null,
>     to: null,
> })
> ```
>
> **Cambio 2** — Función helper que sugiere fechas comparativas. Cerca de `defaultFromDate`/`defaultToDate`:
>
> ```js
> /**
>  * Sugiere un rango comparativo: los mismos N días inmediatamente anteriores.
>  * Si "Desde-Hasta" es del 1 al 31 de mayo (31 dias), sugiere del 31 de marzo
>  * al 30 de abril.
>  */
> function suggestCompareDates(from, to) {
>     if (!from || !to) return { from: null, to: null }
>     const f = new Date(from + 'T00:00:00')
>     const t = new Date(to + 'T00:00:00')
>     const days = Math.round((t - f) / 86400000) + 1
>     const compareTo = new Date(f)
>     compareTo.setDate(compareTo.getDate() - 1)
>     const compareFrom = new Date(compareTo)
>     compareFrom.setDate(compareFrom.getDate() - (days - 1))
>     const fmt = (d) => d.toISOString().slice(0, 10)
>     return { from: fmt(compareFrom), to: fmt(compareTo) }
> }
> ```
>
> **Cambio 3** — Cuando se activa el switch, sugerir fechas. Y cuando cambia el rango principal con el switch activo, re-sugerir (para no quedar con fechas comparativas "estancadas"). Agrega DOS watches:
>
> ```js
> // Al activar el switch: sugerir fechas si vienen vacías
> watch(compareEnabled, (enabled) => {
>     if (enabled && !compareFilters.value.from && !compareFilters.value.to) {
>         const suggested = suggestCompareDates(dashFilters.value.from, dashFilters.value.to)
>         compareFilters.value.from = suggested.from
>         compareFilters.value.to = suggested.to
>     }
>     // Disparar recarga aunque solo cambie el switch
>     loadDashboard()
> })
>
> // Al cambiar el rango principal con el switch encendido, re-sugerir el
> // comparativo. Esto evita que las fechas comparativas queden "estancadas"
> // de un rango anterior. El usuario puede editar manualmente después.
> watch([() => dashFilters.value.from, () => dashFilters.value.to], () => {
>     if (compareEnabled.value) {
>         const suggested = suggestCompareDates(dashFilters.value.from, dashFilters.value.to)
>         compareFilters.value.from = suggested.from
>         compareFilters.value.to = suggested.to
>     }
> })
> ```
>
> Y agrega los inputs comparativos al watch de recarga:
>
> ```js
> watch([
>     dashTemplateId,
>     () => dashFilters.value.from,
>     () => dashFilters.value.to,
>     () => dashFilters.value.user_id,
>     () => dashFilters.value.bot_phone_id,
>     () => compareFilters.value.from,
>     () => compareFilters.value.to,
> ], loadDashboard)
> ```
>
> **Cambio 4** — Modifica `loadDashboard` para que haga DOS llamadas en paralelo cuando el comparativo está activo. Reemplaza la función completa:
>
> ```js
> async function loadDashboard() {
>     if (!dashTemplateId.value) {
>         dashData.value = null
>         return
>     }
>     dashLoading.value = true
>     try {
>         const baseParams = { ...dashFilters.value }
>         if (!baseParams.user_id) delete baseParams.user_id
>         if (!baseParams.bot_phone_id) delete baseParams.bot_phone_id
>
>         // Llamada principal (período actual)
>         const mainCall = SurveyTemplatesService.analytics(dashTemplateId.value, baseParams)
>
>         // Llamada comparativa (período secundario) en paralelo si aplica
>         const useCompare = compareEnabled.value && compareFilters.value.from && compareFilters.value.to
>         const compareCall = useCompare
>             ? SurveyTemplatesService.analytics(dashTemplateId.value, {
>                 ...baseParams,
>                 from: compareFilters.value.from,
>                 to: compareFilters.value.to,
>             })
>             : Promise.resolve(null)
>
>         const [main, compare] = await Promise.all([mainCall, compareCall])
>         dashData.value = main.data.dataset
>         dashData.value.compare = compare ? compare.data.dataset : null
>
>         responsesPage.value = 1
>         await loadResponses() // tabla solo del período actual
>     } catch (e) {
>         showErrorDialogTemprary(e)
>     } finally {
>         dashLoading.value = false
>     }
> }
> ```
>
> **Cambio 5** — En el `<template>`, dentro de la `<v-window-item value="dashboard">`, MODIFICA la toolbar para agregar el switch y los inputs comparativos.
>
> Justo después del input "Hasta" del período principal, antes del `<v-autocomplete>` del consultor, agrega:
>
> ```html
> <v-switch
>     v-model="compareEnabled"
>     label="Comparar"
>     color="sibot"
>     density="compact"
>     hide-details
>     inset
>     class="ms-2"
> />
>
> <template v-if="compareEnabled">
>     <v-text-field
>         v-model="compareFilters.from"
>         type="date"
>         label="Comp. desde"
>         prepend-inner-icon="mdi-calendar-start"
>         variant="outlined"
>         density="comfortable"
>         rounded="lg"
>         hide-details
>         style="max-width: 170px"
>     />
>     <v-text-field
>         v-model="compareFilters.to"
>         type="date"
>         label="Comp. hasta"
>         prepend-inner-icon="mdi-calendar-end"
>         variant="outlined"
>         density="comfortable"
>         rounded="lg"
>         hide-details
>         style="max-width: 170px"
>     />
> </template>
> ```

---

## Prompt M3.2 — `KpiGrid` con indicadores de variación

> En Sichat (Frontend), edita `Frontend/src/components/Admin/Encuestas/Dashboards/KpiGrid.vue`. Hay que agregar un prop `compare` opcional, y cuando exista, mostrar un mini-indicador de variación abajo de cada KPI.
>
> **Cambio 1** — En el `<script setup>`, agrega el prop nuevo:
>
> ```js
> defineProps({
>     kpis: { type: Object, default: () => ({}) },
>     period: { type: Object, default: () => ({}) },
>     compare: { type: Object, default: () => null },  // <-- nuevo
> })
>
> // Helper de variación: devuelve {pct, direction, label} o null si no hay comparativo válido
> function delta(current, previous) {
>     if (previous === undefined || previous === null) return null
>     if (previous === 0 && current === 0) return { pct: 0, direction: 'flat', label: '0%' }
>     if (previous === 0) return { pct: null, direction: 'up', label: 'Nuevo' }
>     const change = ((current - previous) / previous) * 100
>     const direction = change > 0.5 ? 'up' : (change < -0.5 ? 'down' : 'flat')
>     const sign = change > 0 ? '+' : ''
>     return { pct: Math.round(change), direction, label: `${sign}${Math.round(change)}%` }
> }
> </script>
> ```
>
> **Cambio 2** — En el `<template>`, después del `<div class="kpi-card__detail">` de cada card, agrega un bloque de variación. Como hay 4 cards, repetimos el patrón. Para no duplicar mucho, te paso el patrón y lo aplicas a las cards "Enviadas", "Contestadas" y "Tasa de respuesta" (la card "Período" no necesita variación, su detail ya describe el rango).
>
> Para la card de **Enviadas** (la primera, primary), después de su `<div class="kpi-card__detail">`:
>
> ```html
> <div v-if="compare" class="kpi-card__delta" :class="`is-${delta(kpis.sent, compare.kpis?.sent)?.direction}`">
>     <v-icon size="14">{{ deltaIcon(delta(kpis.sent, compare.kpis?.sent)?.direction) }}</v-icon>
>     <span>{{ delta(kpis.sent, compare.kpis?.sent)?.label }}</span>
>     <span class="kpi-card__delta-prev">vs {{ compare.kpis?.sent ?? 0 }}</span>
> </div>
> ```
>
> Para **Contestadas**:
>
> ```html
> <div v-if="compare" class="kpi-card__delta" :class="`is-${delta(kpis.completed, compare.kpis?.completed)?.direction}`">
>     <v-icon size="14">{{ deltaIcon(delta(kpis.completed, compare.kpis?.completed)?.direction) }}</v-icon>
>     <span>{{ delta(kpis.completed, compare.kpis?.completed)?.label }}</span>
>     <span class="kpi-card__delta-prev">vs {{ compare.kpis?.completed ?? 0 }}</span>
> </div>
> ```
>
> Para **Tasa de respuesta**:
>
> ```html
> <div v-if="compare" class="kpi-card__delta" :class="`is-${delta(kpis.completion_rate, compare.kpis?.completion_rate)?.direction}`">
>     <v-icon size="14">{{ deltaIcon(delta(kpis.completion_rate, compare.kpis?.completion_rate)?.direction) }}</v-icon>
>     <span>{{ delta(kpis.completion_rate, compare.kpis?.completion_rate)?.label }}</span>
>     <span class="kpi-card__delta-prev">vs {{ compare.kpis?.completion_rate ?? 0 }}%</span>
> </div>
> ```
>
> **Cambio 3** — Agrega la función `deltaIcon` al `<script setup>`:
>
> ```js
> function deltaIcon(direction) {
>     return { up: 'mdi-arrow-up', down: 'mdi-arrow-down', flat: 'mdi-minus' }[direction] || 'mdi-minus'
> }
> ```
>
> **Cambio 4** — Agrega estilos al `<style scoped>`:
>
> ```css
> .kpi-card__delta {
>     display: flex;
>     align-items: center;
>     gap: 4px;
>     font-size: 12px;
>     font-weight: 600;
>     margin-top: 8px;
>     padding-top: 8px;
>     border-top: 1px dashed #e5e7eb;
> }
> .kpi-card__delta.is-up { color: #059669; }
> .kpi-card__delta.is-down { color: #dc2626; }
> .kpi-card__delta.is-flat { color: #6b7280; }
> .kpi-card__delta-prev {
>     margin-left: auto;
>     font-size: 11px;
>     font-weight: 500;
>     color: #9ca3af;
> }
> .kpi-card--primary .kpi-card__delta { border-top-color: rgba(255,255,255,.2); }
> .kpi-card--primary .kpi-card__delta.is-up { color: #6ee7b7; }
> .kpi-card--primary .kpi-card__delta.is-down { color: #fca5a5; }
> .kpi-card--primary .kpi-card__delta-prev { color: rgba(255,255,255,.7); }
> ```
>
> **Cambio 5** — En `Encuestas.vue`, pasar el prop `compare` al KpiGrid. Localiza:
>
> ```html
> <KpiGrid :kpis="dashData.kpis" :period="dashData.period" />
> ```
>
> Reemplázalo por:
>
> ```html
> <KpiGrid :kpis="dashData.kpis" :period="dashData.period" :compare="dashData.compare" />
> ```

---

## Prompt M3.3 — `NpsCard` con comparación

> En Sichat (Frontend), edita `Frontend/src/components/Admin/Encuestas/Dashboards/NpsCard.vue`. Hay que agregar un prop `comparenps` opcional, y cuando exista, mostrar el delta junto al score.
>
> **Cambio 1** — En el `<script setup>`, agrega el prop:
>
> ```js
> const props = defineProps({
>     nps: { type: Object, default: () => null },
>     comparenps: { type: Object, default: () => null },  // <-- nuevo
> })
> ```
>
> Y un computed para el delta del score (NPS no es proporcional, así que la "variación" es la diferencia absoluta de puntos, no porcentual):
>
> ```js
> const npsDelta = computed(() => {
>     if (!props.comparenps?.enabled) return null
>     if (props.comparenps.total === 0) return null
>     const diff = props.nps.score - props.comparenps.score
>     return {
>         value: diff,
>         label: (diff >= 0 ? '+' : '') + diff,
>         direction: diff > 0 ? 'up' : (diff < 0 ? 'down' : 'flat'),
>         prev: props.comparenps.score,
>     }
> })
> ```
>
> **Cambio 2** — En el `<template>`, debajo del `<div class="nps-card__detail">`, agrega el bloque de comparación:
>
> ```html
> <div v-if="npsDelta" class="nps-card__compare" :class="`is-${npsDelta.direction}`">
>     <v-icon size="14">{{ npsDelta.direction === 'up' ? 'mdi-arrow-up' : (npsDelta.direction === 'down' ? 'mdi-arrow-down' : 'mdi-minus') }}</v-icon>
>     <span>{{ npsDelta.label }} puntos vs {{ npsDelta.prev > 0 ? '+' : '' }}{{ npsDelta.prev }}</span>
> </div>
> ```
>
> **Cambio 3** — Estilos al `<style scoped>`:
>
> ```css
> .nps-card__compare {
>     display: inline-flex;
>     align-items: center;
>     gap: 4px;
>     font-size: 12px;
>     font-weight: 600;
>     margin-top: 8px;
>     padding: 4px 10px;
>     border-radius: 12px;
>     background: #f3f4f6;
> }
> .nps-card__compare.is-up { background: #d1fae5; color: #065f46; }
> .nps-card__compare.is-down { background: #fee2e2; color: #991b1b; }
> .nps-card__compare.is-flat { background: #f3f4f6; color: #6b7280; }
> ```
>
> **Cambio 4** — En `Encuestas.vue`, pasar el prop. Localiza:
>
> ```html
> <NpsCard :nps="dashData.nps" />
> ```
>
> Reemplázalo por:
>
> ```html
> <NpsCard :nps="dashData.nps" :comparenps="dashData.compare?.nps" />
> ```

---

## Prompt M3.4 — `TrendChart` con dos líneas

> En Sichat (Frontend), edita `Frontend/src/components/Admin/Encuestas/Dashboards/TrendChart.vue`. Hay que agregar un prop `compareTrend` opcional con la tendencia comparativa, y dibujar dos líneas.
>
> **Cambio 1** — En el `<script setup>`, agrega el prop:
>
> ```js
> const props = defineProps({
>     trend: { type: Array, default: () => [] },
>     compareTrend: { type: Array, default: () => null },  // <-- nuevo
> })
> ```
>
> **Cambio 2** — Reemplaza la función `render()` completa para que arme datasets condicionales:
>
> ```js
> function render() {
>     if (chart) {
>         chart.destroy()
>         chart = null
>     }
>     if (!canvasRef.value || !props.trend.length) return
>
>     const ctx = canvasRef.value.getContext('2d')
>
>     // Labels: del período actual (las dos series usan los mismos slots
>     // visuales aunque sean fechas distintas; etiquetamos "día 1, día 2..." en
>     // tooltip para que sea claro).
>     const labels = props.trend.map((p) => {
>         const d = new Date(p.date + 'T00:00:00')
>         return d.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })
>     })
>
>     const datasets = [{
>         label: 'Período actual',
>         data: props.trend.map((p) => p.count),
>         borderColor: '#128b7e',
>         backgroundColor: 'rgba(18,139,126,.12)',
>         fill: true,
>         tension: 0.3,
>         pointRadius: 3,
>         pointBackgroundColor: '#128b7e',
>     }]
>
>     if (props.compareTrend && props.compareTrend.length) {
>         // Si el comparativo tiene distinto número de días, alineamos por
>         // índice (día 1 vs día 1). Tooltip mostrará la fecha real de cada uno.
>         const len = Math.min(props.trend.length, props.compareTrend.length)
>         datasets.push({
>             label: 'Período comparativo',
>             data: props.compareTrend.slice(0, len).map((p) => p.count),
>             borderColor: '#9ca3af',
>             backgroundColor: 'transparent',
>             fill: false,
>             tension: 0.3,
>             borderDash: [6, 4],
>             pointRadius: 2,
>             pointBackgroundColor: '#9ca3af',
>             // Para tooltip: guardamos las fechas reales del comparativo
>             _compareDates: props.compareTrend.slice(0, len).map((p) => p.date),
>         })
>     }
>
>     chart = new Chart(ctx, {
>         type: 'line',
>         data: { labels, datasets },
>         options: {
>             responsive: true,
>             maintainAspectRatio: false,
>             plugins: {
>                 legend: { display: props.compareTrend ? true : false, position: 'top', align: 'end', labels: { boxWidth: 12, font: { size: 11 } } },
>                 tooltip: {
>                     mode: 'index',
>                     intersect: false,
>                     callbacks: {
>                         title: (items) => {
>                             // Para línea comparativa, mostrar también su fecha real
>                             if (items.length === 0) return ''
>                             let title = items[0].label
>                             const compareItem = items.find((it) => it.datasetIndex === 1)
>                             if (compareItem) {
>                                 const compareDate = datasets[1]._compareDates?.[compareItem.dataIndex]
>                                 if (compareDate) {
>                                     const d = new Date(compareDate + 'T00:00:00')
>                                     title += `  ·  comp: ${d.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })}`
>                                 }
>                             }
>                             return title
>                         },
>                     },
>                 },
>             },
>             scales: {
>                 y: { beginAtZero: true, ticks: { precision: 0 } },
>                 x: { ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
>             },
>         },
>     })
> }
> ```
>
> **Cambio 3** — Actualiza el watch para que reaccione también a `compareTrend`:
>
> ```js
> watch(() => [props.trend, props.compareTrend], async () => { await nextTick(); render() }, { deep: true })
> ```
>
> **Cambio 4** — En `Encuestas.vue`, pasa el prop. Localiza:
>
> ```html
> <TrendChart :trend="dashData.trend" />
> ```
>
> Reemplázalo por:
>
> ```html
> <TrendChart :trend="dashData.trend" :compare-trend="dashData.compare?.trend" />
> ```

---

## Prompt M3.5 — `QuestionChart` con barras agrupadas

> En Sichat (Frontend), edita `Frontend/src/components/Admin/Encuestas/Dashboards/QuestionChart.vue`. Hay que agregar un prop `compareQuestion` opcional con el breakdown del período comparativo de la misma pregunta, y dibujar barras agrupadas.
>
> **Cambio 1** — En el `<script setup>`, agrega el prop:
>
> ```js
> const props = defineProps({
>     question: { type: Object, required: true },
>     compareQuestion: { type: Object, default: () => null },  // <-- nuevo
> })
> ```
>
> **Cambio 2** — Reemplaza la función `render()` completa. La principal diferencia es que cuando hay `compareQuestion`, agregamos un segundo dataset usando las MISMAS labels (las labels son las options/valores del período actual). Si una opción aparece solo en el comparativo, se ignora.
>
> ```js
> function render() {
>     if (chart) {
>         chart.destroy()
>         chart = null
>     }
>     if (!isChartable.value || !canvasRef.value) return
>
>     const labels = Object.keys(props.question.breakdown)
>     const dataMain = Object.values(props.question.breakdown)
>     const totalMain = dataMain.reduce((a, b) => a + b, 0)
>
>     const datasets = [{
>         label: 'Período actual',
>         data: dataMain,
>         backgroundColor: '#128b7e',
>         borderRadius: 6,
>         maxBarThickness: 28,
>     }]
>
>     // Comparativo: mismas labels (alineamos por valor de opción)
>     if (props.compareQuestion?.breakdown) {
>         const compareBreakdown = props.compareQuestion.breakdown
>         const dataCompare = labels.map((label) => compareBreakdown[label] ?? 0)
>         const totalCompare = dataCompare.reduce((a, b) => a + b, 0)
>         datasets.push({
>             label: 'Período comparativo',
>             data: dataCompare,
>             backgroundColor: '#9ca3af',
>             borderRadius: 6,
>             maxBarThickness: 28,
>             _total: totalCompare,
>         })
>         datasets[0]._total = totalMain
>     }
>
>     const ctx = canvasRef.value.getContext('2d')
>     chart = new Chart(ctx, {
>         type: 'bar',
>         data: { labels, datasets },
>         options: {
>             indexAxis: 'y',
>             responsive: true,
>             maintainAspectRatio: false,
>             plugins: {
>                 legend: { display: !!props.compareQuestion, position: 'top', align: 'end', labels: { boxWidth: 12, font: { size: 11 } } },
>                 tooltip: {
>                     callbacks: {
>                         label: (ctx) => {
>                             const ds = ctx.dataset
>                             const total = ds._total || ds.data.reduce((a, b) => a + b, 0)
>                             const pct = total > 0 ? Math.round((ctx.parsed.x / total) * 100) : 0
>                             const prefix = props.compareQuestion ? `${ds.label}: ` : ''
>                             return `${prefix}${ctx.parsed.x} respuestas (${pct}%)`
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
> ```
>
> **Cambio 3** — Actualiza el watch:
>
> ```js
> watch(() => [props.question, props.compareQuestion], async () => { await nextTick(); render() }, { deep: true })
> ```
>
> **Cambio 4** — En `Encuestas.vue`, pasa el prop comparativo. Localiza el bloque:
>
> ```html
> <QuestionChart
>     v-for="q in dashData.questions"
>     :key="q.key"
>     :question="q"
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
> />
> ```
>
> **Cambio 5** — Agrega la función auxiliar `findCompareQuestion` al `<script setup>` de `Encuestas.vue`:
>
> ```js
> function findCompareQuestion(key) {
>     return dashData.value?.compare?.questions?.find((q) => q.key === key) || null
> }
> ```

---

## Prompt M3.6 — Smoke test M3

> Verifica que Tanda M3 quedó funcional:
>
> 1. **Switch comparar OFF (default)**: dashboard luce idéntico a M2. Sin cambios visuales.
>
> 2. **Activar switch**: aparecen los inputs "Comp. desde" y "Comp. hasta". Se auto-rellenan con los N días inmediatamente anteriores al período principal.
>
> 3. **KPI cards con delta**: cada card (excepto "Período") muestra una línea inferior con flecha y porcentaje. La card primary (Enviadas) usa la versión clara de los colores.
>
> 4. **Caso especial — período comparativo sin datos**: si el período comparativo no tiene respuestas (todos los kpis en 0), las flechas muestran "Nuevo" para los KPIs con datos actuales (porque no se puede calcular % desde 0).
>
> 5. **Caso especial — período igual**: si pones las mismas fechas en ambos rangos, todos los deltas deben mostrar `0%` con icono `flat` (gris).
>
> 6. **NPS comparativo**: si la plantilla tiene NPS, la NpsCard muestra "+5 puntos vs +37" debajo del detail. Color verde si subió, rojo si bajó.
>
> 7. **TrendChart con dos líneas**: la línea verde sólida es el período actual, la gris punteada el comparativo. Aparece leyenda arriba a la derecha. Tooltip al pasar el mouse muestra ambos valores y la fecha real del comparativo.
>
> 8. **QuestionChart con barras agrupadas**: cada barra horizontal se divide en dos (verde actual + gris comparativo). Leyenda arriba. Tooltip muestra "Período actual: 12 respuestas (40%)" y "Período comparativo: 8 respuestas (32%)".
>
> 9. **Opción que solo aparece en uno de los períodos**: si en el comparativo hubo una opción que en el actual no existe (o viceversa), la barra del que no la tiene se muestra como 0. Esto es por diseño — alineamos por labels del período actual.
>
> 10. **Tabla de respuestas SOLO muestra el actual**. La tabla NO se duplica. Solo la fila comparativa de KPIs y gráficas refleja el comparativo.
>
> 11. **Cambiar de plantilla con compare activo**: el comparativo se recarga automáticamente con la plantilla nueva.
>
> 12. **Re-sugerir comparativo al cambiar fechas principales**: con el switch encendido, cambia "Desde-Hasta" del principal. Las fechas comparativas DEBEN actualizarse solas a los nuevos N días anteriores. Si quieres mes vs mes (mismas posiciones, no N días anteriores), edita manualmente después.
>
> 13. **Apagar el switch**: dashboard vuelve al estado normal sin reload completo.
>
> 14. **Filtros combinados**: activa comparar + selecciona consultor + selecciona bot_phone. Todo debe componer correctamente — el comparativo hereda los mismos filtros de consultor/bot_phone, solo cambia las fechas.
>
> 15. **Performance**: con el switch encendido, debes ver DOS requests a `/admin/survey-templates/N/analytics` en la red. Ambos en paralelo (no secuencial). Tiempo total ≈ tiempo del más lento de los dos, no la suma.

---

## Notas finales Tanda M3

- **Sin migraciones, sin endpoints nuevos**: el comparar es enteramente frontend. La carga es el doble pero ambas llamadas van en `Promise.all`.
- **Filtros heredados**: el período comparativo respeta el filtro de `bot_phone_id` y `user_id` del principal — eso preserva la coherencia analítica ("este mes en ventas vs el mes pasado en ventas", no contra otra cosa).
- **Alineación visual de gráficas**: cuando los dos períodos tienen distinto número de días, alineamos por índice ("día 1 del rango actual vs día 1 del rango comparativo"). El tooltip aclara la fecha real de cada uno.
- **NPS variación es absoluta, no porcentual**: porque NPS ya es un valor entre -100 y +100, decir "subió 50%" es engañoso (¿desde -20 a +50?). Mostramos diferencia absoluta de puntos.
- **Variaciones menores a 0.5% se consideran `flat`** para evitar ruido visual con cambios estadísticamente insignificantes.
- **Lo que viene en Tanda M4**: drill-down. Click en barra de un QuestionChart → abre dialog con la lista de personas que dieron esa respuesta. Como ya tienes el sistema de comparar, M4 va a integrarse limpiamente.

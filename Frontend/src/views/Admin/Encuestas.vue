<template>
    <div class="page-container">
        <header class="page-header">
            <span class="sichat-brand-pill">
                <v-icon size="14" class="me-1">mdi-poll</v-icon>
                Encuestas
            </span>
            <h1 class="page-header-title">Encuestas</h1>
            <p class="page-header-subtitle">Administra plantillas y consulta resultados de las encuestas enviadas por WhatsApp.</p>
        </header>

        <v-tabs v-model="tab" color="sibot" class="mb-4">
            <v-tab value="dashboard"><v-icon start>mdi-view-dashboard-outline</v-icon> Dashboard</v-tab>
            <v-tab value="plantillas"><v-icon start>mdi-file-document-multiple-outline</v-icon> Plantillas</v-tab>
        </v-tabs>

        <v-window v-model="tab">
            <!-- TAB DASHBOARD -->
            <v-window-item value="dashboard">
                <!-- Toolbar: selector de plantilla + filtros -->
                <div class="dash-toolbar">
                    <!-- Fila 1: selector de plantilla (ancho completo) -->
                    <v-select
                        v-model="dashTemplateId"
                        :items="plantillas"
                        item-title="name"
                        item-value="id"
                        label="Plantilla"
                        prepend-inner-icon="mdi-poll"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                        style="max-width: 480px"
                    />

                    <!-- Fila 2: fechas + comparación -->
                    <div class="dash-toolbar-row">
                        <!-- Periodo principal -->
                        <div class="dash-date-group">
                            <v-text-field
                                v-model="dashFilters.from"
                                type="date"
                                label="Desde"
                                prepend-inner-icon="mdi-calendar-start"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                hide-details
                                class="date-field"
                            />
                            <v-text-field
                                v-model="dashFilters.to"
                                type="date"
                                label="Hasta"
                                prepend-inner-icon="mdi-calendar-end"
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                hide-details
                                class="date-field"
                            />
                            <v-chip
                                size="small"
                                :color="rangeDays >= MAX_RANGE_DAYS ? 'warning' : 'default'"
                                variant="tonal"
                                class="align-self-center flex-shrink-0"
                            >
                                {{ rangeDays }} días{{ rangeDays >= MAX_RANGE_DAYS ? ' (máx)' : '' }}
                            </v-chip>
                        </div>

                        <v-divider vertical class="align-self-center mx-1" style="height:28px" />

                        <!-- Switch + periodo comparativo -->
                        <div class="dash-date-group">
                            <v-switch
                                v-model="compareEnabled"
                                label="Comparar"
                                color="sibot"
                                density="compact"
                                hide-details
                                inset
                                class="flex-shrink-0"
                            />
                            <template v-if="compareEnabled">
                                <v-text-field
                                    v-model="compareFilters.from"
                                    type="date"
                                    label="Comp. desde"
                                    prepend-inner-icon="mdi-calendar-start"
                                    variant="outlined"
                                    density="comfortable"
                                    rounded="lg"
                                    hide-details
                                    class="date-field"
                                />
                                <v-text-field
                                    v-model="compareFilters.to"
                                    type="date"
                                    label="Comp. hasta"
                                    prepend-inner-icon="mdi-calendar-end"
                                    variant="outlined"
                                    density="comfortable"
                                    rounded="lg"
                                    hide-details
                                    class="date-field"
                                />
                            </template>
                        </div>
                    </div>

                    <!-- Fila 2: filtros secundarios + acción -->
                    <div class="dash-toolbar-row">
                        <v-autocomplete
                            v-model="dashFilters.user_id"
                            :items="consultores"
                            item-title="name"
                            item-value="id"
                            label="Consultor (opcional)"
                            prepend-inner-icon="mdi-account-outline"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            hide-details
                            clearable
                            style="min-width: 220px; max-width: 300px"
                        />
                        <v-autocomplete
                            v-if="botPhones.length > 1"
                            v-model="dashFilters.bot_phone_id"
                            :items="botPhones"
                            item-title="label"
                            item-value="id"
                            label="Número WhatsApp"
                            prepend-inner-icon="mdi-whatsapp"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            hide-details
                            clearable
                            style="min-width: 200px; max-width: 280px"
                        />
                        <v-spacer />
                        <v-btn variant="tonal" color="sibot" rounded="lg" :disabled="!dashTemplate" @click="exportarExcel">
                            <v-icon start>mdi-microsoft-excel</v-icon> Exportar Excel
                        </v-btn>
                    </div>
                </div>

                <!-- Loading state -->
                <div v-if="dashLoading && !dashData" class="dash-loading">
                    <v-progress-circular indeterminate color="sibot" size="48" />
                    <p>Cargando dashboard…</p>
                </div>

                <!-- Empty state -->
                <div v-else-if="!dashTemplateId" class="data-card empty-state" style="padding: 64px 24px; text-align: center;">
                    <v-icon size="48" color="grey-lighten-1">mdi-poll</v-icon>
                    <h2 style="margin-top: 12px;">Selecciona una plantilla</h2>
                    <p style="color: #6b7280; margin-top: 8px;">
                        Elige una plantilla del selector para ver sus resultados.
                    </p>
                </div>

                <!-- Dashboard real -->
                <template v-else-if="dashData">
                    <NpsCard :nps="dashData.nps" :comparenps="dashData.compare?.nps" />
                    <KpiGrid :kpis="dashData.kpis" :period="dashData.period" :compare="dashData.compare" />

                    <div class="dash-grid">
                        <TrendChart :trend="dashData.trend" :compare-trend="dashData.compare?.trend" />
                        <div class="dash-questions">
                            <QuestionChart
                                v-for="q in dashData.questions"
                                :key="q.key"
                                :question="q"
                                :compare-question="findCompareQuestion(q.key)"
                                @drilldown="abrirDrilldown(q, $event)"
                            />
                        </div>
                    </div>

                    <div class="mt-4">
                        <ResponsesTable
                            :items="responsesData.items"
                            :meta="responsesData.meta"
                            :loading="responsesLoading"
                            :questions-schema="dashTemplate?.questions_schema || []"
                            @page="onPageChange"
                        />
                    </div>
                </template>
            </v-window-item>

            <!-- TAB PLANTILLAS: CRUD -->
            <v-window-item value="plantillas">
                <div class="d-flex align-center mb-3">
                    <v-text-field
                        v-model="filtroBusqueda"
                        placeholder="Buscar por nombre o slug…"
                        prepend-inner-icon="mdi-magnify"
                        variant="outlined"
                        density="compact"
                        hide-details
                        rounded="lg"
                        clearable
                        style="max-width: 360px"
                    />
                    <v-checkbox v-model="soloActivas" label="Solo activas" hide-details density="compact" color="sibot" class="ms-3" />
                    <v-spacer />
                    <v-btn class="sichat-primary-action" rounded="lg" elevation="0" @click="abrirCrear">
                        <v-icon start>mdi-plus</v-icon>
                        Nueva plantilla
                    </v-btn>
                </div>

                <v-data-table
                    :headers="headers"
                    :items="plantillasFiltradas"
                    :loading="loading"
                    density="comfortable"
                    class="data-card"
                    no-data-text="No hay plantillas. Crea la primera con el botón de arriba."
                >
                    <template #item.name="{ item }">
                        <div>
                            <div class="font-weight-medium">{{ item.name }}</div>
                            <div class="text-caption text-grey">{{ item.slug }}</div>
                        </div>
                    </template>

                    <template #item.template_name="{ item }">
                        <v-chip size="x-small" variant="tonal">{{ item.template_name }}</v-chip>
                        <span class="ms-2 text-caption text-grey">{{ item.language_code }}</span>
                    </template>

                    <template #item.questions_count="{ item }">
                        {{ (item.questions_schema || []).length }}
                    </template>

                    <template #item.responses_completed="{ item }">
                        <v-chip size="x-small" variant="tonal" color="success">{{ item.responses_completed }}</v-chip>
                        <span class="ms-1 text-caption text-grey">/ {{ item.responses_total }}</span>
                    </template>

                    <template #item.is_active="{ item }">
                        <v-chip
                            :color="item.is_active ? 'success' : 'grey'"
                            size="x-small"
                            variant="tonal"
                            style="cursor: pointer"
                            @click="toggleActiva(item)"
                        >
                            {{ item.is_active ? 'Activa' : 'Inactiva' }}
                        </v-chip>
                    </template>

                    <template #item.acciones="{ item }">
                        <v-btn icon="mdi-pencil-outline" size="x-small" variant="text" @click="abrirEditar(item)" />
                        <v-btn
                            icon="mdi-delete-outline"
                            size="x-small"
                            variant="text"
                            color="error"
                            :disabled="item.slug === 'satisfaccion_legacy' || item.responses_total > 0"
                            :title="item.slug === 'satisfaccion_legacy' ? 'La legacy no se puede eliminar' : (item.responses_total > 0 ? 'Tiene respuestas asociadas; desactívala en su lugar' : '')"
                            @click="eliminar(item)"
                        />
                    </template>
                </v-data-table>
            </v-window-item>
        </v-window>

        <SurveyTemplateDialog
            v-model="dialogOpen"
            :template="plantillaSeleccionada"
            @saved="cargar"
        />

        <DrilldownDialog
            v-model="drilldownOpen"
            :template-id="drilldownState.templateId"
            :question-key="drilldownState.questionKey"
            :question-text="drilldownState.questionText"
            :answer-value="drilldownState.answerValue"
            :filters="drilldownState.filters"
        />
    </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import axios from 'axios'
import SurveyTemplatesService from '@/services/SurveyTemplatesService'
import SurveyTemplateDialog from '@/components/Admin/Encuestas/SurveyTemplateDialog.vue'
import KpiGrid from '@/components/Admin/Encuestas/Dashboards/KpiGrid.vue'
import TrendChart from '@/components/Admin/Encuestas/Dashboards/TrendChart.vue'
import QuestionChart from '@/components/Admin/Encuestas/Dashboards/QuestionChart.vue'
import ResponsesTable from '@/components/Admin/Encuestas/Dashboards/ResponsesTable.vue'
import NpsCard from '@/components/Admin/Encuestas/Dashboards/NpsCard.vue'
import DrilldownDialog from '@/components/Admin/Encuestas/Dashboards/DrilldownDialog.vue'
import ConsultorService from '@/services/ConsultorService'
import { showErrorDialogTemprary, showSuccessDialog, showConfirmDialog } from '@/Utils/Dialogs'

// ── Layout ──────────────────────────────────────────────────────────────────
const tab = ref('dashboard')

// ── Plantillas (CRUD) ────────────────────────────────────────────────────────
const loading           = ref(false)
const plantillas        = ref([])
const filtroBusqueda    = ref('')
const soloActivas       = ref(false)
const dialogOpen        = ref(false)
const plantillaSeleccionada = ref(null)

const headers = [
    { title: 'Nombre / slug',  key: 'name' },
    { title: 'Template Meta',  key: 'template_name' },
    { title: 'Preguntas',      key: 'questions_count',     align: 'center', width: '110px' },
    { title: 'Respuestas',     key: 'responses_completed', align: 'center', width: '130px' },
    { title: 'Estado',         key: 'is_active',           align: 'center', width: '110px' },
    { title: 'Acciones',       key: 'acciones',            align: 'end',    sortable: false, width: '120px' },
]

const plantillasFiltradas = computed(() => {
    let arr = plantillas.value
    if (soloActivas.value) arr = arr.filter((p) => p.is_active)
    const q = (filtroBusqueda.value || '').toLowerCase().trim()
    if (q) arr = arr.filter((p) => (p.name || '').toLowerCase().includes(q) || (p.slug || '').toLowerCase().includes(q))
    return arr
})

async function cargar() {
    loading.value = true
    try {
        const { data } = await SurveyTemplatesService.list()
        plantillas.value = data.dataset ?? data.data ?? []
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

function abrirCrear() {
    plantillaSeleccionada.value = null
    dialogOpen.value = true
}

function abrirEditar(item) {
    plantillaSeleccionada.value = item
    dialogOpen.value = true
}

async function toggleActiva(item) {
    try {
        await SurveyTemplatesService.toggleActive(item.id)
        await cargar()
    } catch (e) {
        showErrorDialogTemprary(e)
    }
}

async function eliminar(item) {
    const ok = await showConfirmDialog(`¿Eliminar la plantilla "${item.name}"? Esta acción no se puede deshacer.`)
    if (!ok) return
    try {
        await SurveyTemplatesService.remove(item.id)
        showSuccessDialog('Plantilla eliminada')
        await cargar()
    } catch (e) {
        showErrorDialogTemprary(e)
    }
}

// ── Dashboard ────────────────────────────────────────────────────────────────
const MAX_RANGE_DAYS = 90

const dashTemplateId  = ref(null)
const dashFilters     = ref({ from: defaultFromDate(), to: defaultToDate(), user_id: null, bot_phone_id: null })
const compareEnabled  = ref(false)
const compareFilters  = ref({ from: null, to: null })
const dashLoading     = ref(false)
const dashData        = ref(null)
const responsesData   = ref({ items: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } })
const responsesLoading = ref(false)
const responsesPage   = ref(1)
const consultores     = ref([])
const botPhones       = ref([])

/**
 * Sugiere un rango comparativo: los mismos N días inmediatamente anteriores.
 */
function suggestCompareDates(from, to) {
    if (!from || !to) return { from: null, to: null }
    const f = new Date(from + 'T00:00:00')
    const t = new Date(to   + 'T00:00:00')
    const days = Math.round((t - f) / 86400000) + 1
    const compareTo = new Date(f)
    compareTo.setDate(compareTo.getDate() - 1)
    const compareFrom = new Date(compareTo)
    compareFrom.setDate(compareFrom.getDate() - (days - 1))
    const fmt = (d) => d.toISOString().slice(0, 10)
    return { from: fmt(compareFrom), to: fmt(compareTo) }
}

function defaultFromDate() {
    const d = new Date()
    d.setDate(d.getDate() - 29)
    return d.toISOString().slice(0, 10)
}
function defaultToDate() {
    return new Date().toISOString().slice(0, 10)
}

// Días seleccionados en el rango actual
const rangeDays = computed(() => {
    if (!dashFilters.value.from || !dashFilters.value.to) return 0
    const diff = new Date(dashFilters.value.to) - new Date(dashFilters.value.from)
    return Math.round(diff / 86400000) + 1
})

// Si el usuario cambia "from" y el rango supera 90 días, recorta "to"
watch(() => dashFilters.value.from, (newFrom) => {
    if (!newFrom) return
    const to = new Date(dashFilters.value.to)
    const from = new Date(newFrom)
    if ((to - from) / 86400000 > MAX_RANGE_DAYS - 1) {
        const capped = new Date(from)
        capped.setDate(capped.getDate() + MAX_RANGE_DAYS - 1)
        dashFilters.value.to = capped.toISOString().slice(0, 10)
    }
})

// Si el usuario cambia "to" a un valor que supera 90 días desde "from", recorta "from"
watch(() => dashFilters.value.to, (newTo) => {
    if (!newTo) return
    const to = new Date(newTo)
    const from = new Date(dashFilters.value.from)
    if ((to - from) / 86400000 > MAX_RANGE_DAYS - 1) {
        const capped = new Date(to)
        capped.setDate(capped.getDate() - (MAX_RANGE_DAYS - 1))
        dashFilters.value.from = capped.toISOString().slice(0, 10)
    }
})

const dashTemplate = computed(() =>
    plantillas.value.find((p) => p.id === dashTemplateId.value) || null
)

async function loadDashboard() {
    if (!dashTemplateId.value) {
        dashData.value = null
        return
    }
    dashLoading.value = true
    try {
        const baseParams = { ...dashFilters.value }
        if (!baseParams.user_id)      delete baseParams.user_id
        if (!baseParams.bot_phone_id) delete baseParams.bot_phone_id

        const mainCall = SurveyTemplatesService.analytics(dashTemplateId.value, baseParams)

        const useCompare = compareEnabled.value && compareFilters.value.from && compareFilters.value.to
        const compareCall = useCompare
            ? SurveyTemplatesService.analytics(dashTemplateId.value, {
                ...baseParams,
                from: compareFilters.value.from,
                to:   compareFilters.value.to,
            })
            : Promise.resolve(null)

        const [main, compare] = await Promise.all([mainCall, compareCall])
        dashData.value = main.data.dataset
        dashData.value.compare = compare ? compare.data.dataset : null

        responsesPage.value = 1
        await loadResponses()
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        dashLoading.value = false
    }
}

async function loadResponses() {
    if (!dashTemplateId.value) return
    responsesLoading.value = true
    try {
        const params = { ...dashFilters.value, page: responsesPage.value, per_page: 20 }
        if (!params.user_id)      delete params.user_id
        if (!params.bot_phone_id) delete params.bot_phone_id
        const { data } = await SurveyTemplatesService.responses(dashTemplateId.value, params)
        responsesData.value = {
            items: data.dataset?.data || [],
            meta:  data.dataset?.meta || responsesData.value.meta,
        }
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        responsesLoading.value = false
    }
}

async function loadBotPhones() {
    try {
        const { data } = await axios.get('/admin/bot-phone-numbers')
        botPhones.value = data.data ?? []
    } catch (e) {
        botPhones.value = []
    }
}

async function loadConsultores() {
    try {
        const { data } = await ConsultorService.get()
        consultores.value = data.dataset ?? data.data ?? []
    } catch (e) {
        consultores.value = []
    }
}

function findCompareQuestion(key) {
    return dashData.value?.compare?.questions?.find((q) => q.key === key) || null
}

// ── Drill-down ────────────────────────────────────────────────────────────────
const drilldownOpen  = ref(false)
const drilldownState = ref({ templateId: null, questionKey: '', questionText: '', answerValue: '', filters: {} })

function abrirDrilldown(question, payload) {
    const useCompareDates = payload.period === 'compare'
    drilldownState.value = {
        templateId:   dashTemplateId.value,
        questionKey:  question.key,
        questionText: question.text,
        answerValue:  payload.answerValue,
        filters: {
            from:         useCompareDates ? compareFilters.value.from : dashFilters.value.from,
            to:           useCompareDates ? compareFilters.value.to   : dashFilters.value.to,
            user_id:      dashFilters.value.user_id      || undefined,
            bot_phone_id: dashFilters.value.bot_phone_id || undefined,
        },
    }
    drilldownOpen.value = true
}

function onPageChange(page) {
    responsesPage.value = page
    loadResponses()
}

function exportarExcel() {
    if (!dashTemplate.value) return
    const payload = {
        fecha_inicio: dashFilters.value.from,
        fecha_fin:    dashFilters.value.to,
        usuario_id:   dashFilters.value.user_id || null,
    }
    axios.post('/exportar/encuestas/excel', payload, { responseType: 'blob' })
        .then((res) => {
            const url  = window.URL.createObjectURL(new Blob([res.data]))
            const link = document.createElement('a')
            link.href  = url
            link.setAttribute('download', `encuestas-${dashTemplate.value.slug}.xlsx`)
            document.body.appendChild(link)
            link.click()
            link.remove()
        })
        .catch((e) => showErrorDialogTemprary(e))
}

// Seleccionar la primera plantilla activa automáticamente al cargar la lista
watch(plantillas, (newList) => {
    if (!dashTemplateId.value && newList.length) {
        const firstActive = newList.find((p) => p.is_active) || newList[0]
        dashTemplateId.value = firstActive.id
        loadDashboard()
    }
})

// Recargar el dashboard al cambiar plantilla o filtros
// Al activar el switch: sugerir fechas si vienen vacías
watch(compareEnabled, (enabled) => {
    if (enabled && !compareFilters.value.from && !compareFilters.value.to) {
        const s = suggestCompareDates(dashFilters.value.from, dashFilters.value.to)
        compareFilters.value.from = s.from
        compareFilters.value.to   = s.to
    }
    loadDashboard()
})

// Al cambiar el rango principal con el switch encendido, re-sugerir comparativo
watch([() => dashFilters.value.from, () => dashFilters.value.to], () => {
    if (compareEnabled.value) {
        const s = suggestCompareDates(dashFilters.value.from, dashFilters.value.to)
        compareFilters.value.from = s.from
        compareFilters.value.to   = s.to
    }
})

watch(
    [
        dashTemplateId,
        () => dashFilters.value.from,
        () => dashFilters.value.to,
        () => dashFilters.value.user_id,
        () => dashFilters.value.bot_phone_id,
        () => compareFilters.value.from,
        () => compareFilters.value.to,
    ],
    loadDashboard,
)

onMounted(() => {
    cargar()
    loadConsultores()
    loadBotPhones()
})
</script>

<style scoped>
.page-container {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}
.page-header { margin-bottom: 24px; }
.page-header-title {
    font-size: 28px;
    font-weight: 700;
    margin: 8px 0 4px;
}
.page-header-subtitle {
    color: #6b7280;
    margin: 0;
}
.data-card {
    background: white;
    border-radius: 12px;
    border: 1px solid #e5e7eb;
}
.empty-state h2 {
    font-size: 20px;
    font-weight: 600;
}

/* Dashboard */
.dash-toolbar {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-bottom: 20px;
    padding: 16px;
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
}
.dash-toolbar-row {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}
.date-field {
    width: 190px;
    flex-shrink: 0;
}
.dash-date-group {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: nowrap;
    flex-shrink: 0;
}
.dash-loading {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 64px 24px;
    gap: 16px;
    color: #6b7280;
}
.dash-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
    margin-bottom: 16px;
}
.dash-questions {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}
@media (max-width: 900px) {
    .dash-questions { grid-template-columns: 1fr; }
}
</style>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService'
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs.js'

const router = useRouter()

const flows = ref([])
const total = ref(0)
const page = ref(1)
const perPage = ref(20)
const loading = ref(false)
const search = ref('')
const searchTimer = ref(null)
const filters = reactive({ purpose: null, is_active: null })
const purposeOptions = ref([])

const activeOptions = [
    { title: 'Todos', value: null },
    { title: 'Activos', value: 'true' },
    { title: 'Inactivos', value: 'false' },
]

const headers = [
    { title: 'Nombre', key: 'name' },
    { title: 'Proposito', key: 'purpose' },
    { title: 'Estado', key: 'is_active' },
    { title: 'Nodos', key: 'nodes_count', align: 'end' },
    { title: 'Triggers', key: 'triggers_count', align: 'end' },
    { title: 'Actualizado', key: 'updated_at' },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
]

const createDialog = reactive({
    open: false,
    name: '',
    description: '',
    purpose: 'general',
    saving: false,
})

const deleteDialog = reactive({
    open: false,
    item: null,
    saving: false,
})

const aiDialog = reactive({
    open: false,
    description: '',
    loading: false,
    error: null,
})

async function loadPurposes() {
    const { data } = await FlowBuilderService.getPurposes()
    purposeOptions.value = data.data.map(item => ({ title: item.label, value: item.value }))
}

async function loadList() {
    loading.value = true
    try {
        const { data } = await FlowBuilderService.listFlows({
            page: page.value,
            per_page: perPage.value,
            search: search.value || undefined,
            purpose: filters.purpose || undefined,
            is_active: filters.is_active ?? undefined,
        })

        flows.value = data.data
        total.value = data.meta?.total || data.data.length
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

function debouncedSearch() {
    if (searchTimer.value) clearTimeout(searchTimer.value)
    searchTimer.value = setTimeout(() => {
        page.value = 1
        loadList()
    }, 350)
}

function openCreateDialog() {
    createDialog.name = ''
    createDialog.description = ''
    createDialog.purpose = 'general'
    createDialog.open = true
}

async function createFlow() {
    if (!createDialog.name.trim()) return

    createDialog.saving = true
    try {
        const { data } = await FlowBuilderService.createFlow({
            name: createDialog.name.trim(),
            description: createDialog.description || null,
            purpose: createDialog.purpose || 'general',
        })

        createDialog.open = false
        router.push({ name: 'admin-flow-builder-editor', params: { id: data.data.id } })
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        createDialog.saving = false
    }
}

function openEditor(id) {
    router.push({ name: 'admin-flow-builder-editor', params: { id } })
}

async function toggleActive(item) {
    try {
        await FlowBuilderService.toggleActive(item.id)
        await loadList()
        showSuccessDialog(item.is_active ? 'Flujo desactivado' : 'Flujo activado')
    } catch (e) {
        showErrorDialogTemprary(e)
    }
}

function confirmDelete(item) {
    deleteDialog.item = item
    deleteDialog.open = true
}

async function doDelete() {
    if (!deleteDialog.item) return

    deleteDialog.saving = true
    try {
        await FlowBuilderService.deleteFlow(deleteDialog.item.id)
        deleteDialog.open = false
        await loadList()
        showSuccessDialog('Flujo eliminado')
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        deleteDialog.saving = false
    }
}

async function generateAi() {
    if (!aiDialog.description || aiDialog.description.trim().length < 10) return

    aiDialog.loading = true
    aiDialog.error = null
    try {
        const { data } = await FlowBuilderService.aiGenerate(aiDialog.description.trim())
        aiDialog.open = false
        aiDialog.description = ''
        router.push({ name: 'admin-flow-builder-editor', params: { id: data.data.id } })
    } catch (e) {
        aiDialog.error = e.response?.data?.message || 'Error al generar flujo'
    } finally {
        aiDialog.loading = false
    }
}

function onPageChange(value) {
    page.value = value
    loadList()
}

function onPerPageChange(value) {
    perPage.value = value
    page.value = 1
    loadList()
}

function formatDate(value) {
    if (!value) return '-'
    return new Intl.DateTimeFormat('es-MX', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value))
}

function purposeLabel(value) {
    return purposeOptions.value.find(item => item.value === value)?.title || value || '-'
}

onMounted(async () => {
    await loadPurposes()
    await loadList()
})
</script>

<template>
    <div class="page-shell">
        <header class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-graph-outline</v-icon>
                    Automatizacion
                </span>
                <h1>Flujos del bot</h1>
                <p class="page-header-subtitle">Administra los flujos visuales que ejecuta FlowMaker.</p>
            </div>
            <div class="page-header-actions">
                <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="loadList">
                    <v-icon start>mdi-refresh</v-icon>
                    Actualizar
                </v-btn>
                <v-btn variant="tonal" color="purple-darken-2" rounded="lg" size="large" @click="aiDialog.open = true">
                    <v-icon start>mdi-creation</v-icon>
                    Generar con IA
                </v-btn>
                <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="openCreateDialog">
                    <v-icon start>mdi-plus</v-icon>
                    Nuevo flujo
                </v-btn>
            </div>
        </header>

        <section class="data-card">
            <div class="data-card__toolbar">
                <div class="data-card__toolbar-left flow-filters">
                    <v-select
                        v-model="filters.purpose"
                        :items="purposeOptions"
                        placeholder="Proposito"
                        variant="outlined"
                        density="compact"
                        hide-details
                        clearable
                        @update:model-value="loadList"
                    />
                    <v-select
                        v-model="filters.is_active"
                        :items="activeOptions"
                        placeholder="Estado"
                        variant="outlined"
                        density="compact"
                        hide-details
                        clearable
                        @update:model-value="loadList"
                    />
                </div>
                <div class="data-card__toolbar-right">
                    <v-text-field
                        v-model="search"
                        prepend-inner-icon="mdi-magnify"
                        placeholder="Buscar flujo..."
                        variant="outlined"
                        density="compact"
                        hide-details
                        clearable
                        @update:model-value="debouncedSearch"
                    />
                </div>
            </div>

            <v-data-table-server
                :headers="headers"
                :items="flows"
                :items-length="total"
                :items-per-page="perPage"
                :page="page"
                :loading="loading"
                :mobile="$vuetify.display.mobile"
                @update:page="onPageChange"
                @update:items-per-page="onPerPageChange"
            >
                <template #item.is_active="{ item }">
                    <v-chip :color="item.is_active ? 'success' : 'grey'" size="small" variant="tonal">
                        {{ item.is_active ? 'Activo' : 'Inactivo' }}
                    </v-chip>
                </template>

                <template #item.purpose="{ item }">
                    {{ purposeLabel(item.purpose) }}
                </template>

                <template #item.updated_at="{ item }">
                    {{ formatDate(item.updated_at) }}
                </template>

                <template #item.actions="{ item }">
                    <button class="action-btn action-btn--edit" type="button" @click="openEditor(item.id)" aria-label="Editar">
                        <v-icon size="18">mdi-pencil-outline</v-icon>
                    </button>
                    <button
                        class="action-btn"
                        :class="item.is_active ? 'action-btn--warning' : 'action-btn--success'"
                        type="button"
                        @click="toggleActive(item)"
                        :aria-label="item.is_active ? 'Desactivar' : 'Activar'"
                    >
                        <v-icon size="18">{{ item.is_active ? 'mdi-pause' : 'mdi-play' }}</v-icon>
                    </button>
                    <button class="action-btn action-btn--danger" type="button" @click="confirmDelete(item)" aria-label="Eliminar">
                        <v-icon size="18">mdi-delete-outline</v-icon>
                    </button>
                </template>

                <template #no-data>
                    <div class="empty-state">
                        <v-icon size="32" color="surface-variant">mdi-graph-outline</v-icon>
                        <span>No hay flujos registrados.</span>
                    </div>
                </template>
            </v-data-table-server>
        </section>

        <v-dialog v-model="createDialog.open" max-width="520">
            <v-card>
                <v-card-title>Nuevo flujo</v-card-title>
                <v-card-text>
                    <v-text-field v-model="createDialog.name" label="Nombre" variant="outlined" />
                    <v-textarea v-model="createDialog.description" label="Descripcion" rows="3" variant="outlined" />
                    <v-select v-model="createDialog.purpose" :items="purposeOptions" label="Proposito" variant="outlined" />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="createDialog.open = false">Cancelar</v-btn>
                    <v-btn color="sibot" :loading="createDialog.saving" @click="createFlow">Crear</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="deleteDialog.open" max-width="420">
            <v-card>
                <v-card-title>Eliminar flujo</v-card-title>
                <v-card-text>
                    Seguro que quieres eliminar <strong>{{ deleteDialog.item?.name }}</strong>.
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="deleteDialog.open = false">Cancelar</v-btn>
                    <v-btn color="error" :loading="deleteDialog.saving" @click="doDelete">Eliminar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="aiDialog.open" max-width="700" persistent>
            <v-card>
                <v-card-title class="d-flex align-center">
                    <v-icon icon="mdi-creation" color="purple-darken-2" class="mr-2" />
                    Generar flujo con IA
                </v-card-title>
                <v-card-text>
                    <v-textarea
                        v-model="aiDialog.description"
                        label="Que flujo quieres crear?"
                        placeholder="Cuando un cliente escriba precio, saludarlo, preguntar que articulo busca, mostrar opciones y ofrecer hablar con asesor."
                        rows="8"
                        auto-grow
                        density="compact"
                        variant="outlined"
                        :disabled="aiDialog.loading"
                    />

                    <v-alert v-if="aiDialog.error" type="error" variant="tonal" class="mt-3" closable>
                        {{ aiDialog.error }}
                    </v-alert>
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" :disabled="aiDialog.loading" @click="aiDialog.open = false">
                        Cancelar
                    </v-btn>
                    <v-btn
                        color="purple-darken-2"
                        :loading="aiDialog.loading"
                        prepend-icon="mdi-creation"
                        :disabled="!aiDialog.description || aiDialog.description.length < 10"
                        @click="generateAi"
                    >
                        Generar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.flow-filters {
    display: grid;
    grid-template-columns: minmax(160px, 220px) minmax(140px, 180px);
    gap: 10px;
}

.action-btn--warning {
    color: #b45309;
    background: #fffbeb;
}

@media (max-width: 860px) {
    .flow-filters {
        grid-template-columns: 1fr;
        width: 100%;
    }
}
</style>

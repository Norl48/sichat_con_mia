<script setup>
import { onMounted, ref } from 'vue'
import MicrosipGruposService from '@/services/MicrosipGruposService'
import {
    showDataTableDeleteConfirmDialog,
    showDataTableStatusConfirmDialog,
    showErrorDialog,
    showSuccessDialog,
} from '@/Utils/Dialogs'

// ── Tab activo ───────────────────────────────────────────────────────────────
const tab = ref('grupos')

// ═════════════════════════════════════════════════════════════════════════════
// GRUPOS
// ═════════════════════════════════════════════════════════════════════════════

const grupos        = ref([])
const gruposLoading = ref(false)
const gruposMeta    = ref({ current_page: 1, last_page: 1, total: 0 })
const gruposPage    = ref(1)
const gruposBusqueda = ref('')

// Autorizadores disponibles para el selector del formulario de grupo
const autorizadoresDisponibles = ref([])

async function cargarGrupos() {
    gruposLoading.value = true
    try {
        const params = { page: gruposPage.value, per_page: 50 }
        if (gruposBusqueda.value) params.q = gruposBusqueda.value
        const { data } = await MicrosipGruposService.listGrupos(params)
        grupos.value    = data.data
        gruposMeta.value = data.meta
    } finally {
        gruposLoading.value = false
    }
}

async function cargarAutorizadoresDisponibles() {
    try {
        const { data } = await MicrosipGruposService.autorizadoresDisponibles()
        autorizadoresDisponibles.value = data.data
    } catch { /* no crítico */ }
}

function buscarGrupos() { gruposPage.value = 1; cargarGrupos() }

function cambiarPaginaGrupos(delta) {
    const next = gruposPage.value + delta
    if (next >= 1 && next <= gruposMeta.value.last_page) { gruposPage.value = next; cargarGrupos() }
}

// ── Formulario de grupo ───────────────────────────────────────────────────────
const grupoDialogOpen  = ref(false)
const grupoEditando    = ref(false)
const grupoFormLoading = ref(false)
const grupoFormErrors  = ref({})

const grupoFormVacio = () => ({
    id: null,
    nombre: '',
    descripcion: '',
    activo: true,
    authorizer_ids: [],
})
const grupoForm = ref(grupoFormVacio())

function abrirCrearGrupo() {
    grupoForm.value       = grupoFormVacio()
    grupoFormErrors.value = {}
    grupoEditando.value   = false
    grupoDialogOpen.value = true
    cargarAutorizadoresDisponibles()
}

function abrirEditarGrupo(item) {
    grupoForm.value = {
        id:             item.id,
        nombre:         item.nombre,
        descripcion:    item.descripcion || '',
        activo:         item.activo,
        authorizer_ids: (item.authorizers || []).map(a => a.id),
    }
    grupoFormErrors.value = {}
    grupoEditando.value   = true
    grupoDialogOpen.value = true
    cargarAutorizadoresDisponibles()
}

async function guardarGrupo() {
    grupoFormErrors.value = {}
    grupoFormLoading.value = true
    try {
        const payload = { ...grupoForm.value }
        if (grupoEditando.value) {
            await MicrosipGruposService.updateGrupo(grupoForm.value.id, payload)
        } else {
            await MicrosipGruposService.createGrupo(payload)
        }
        grupoDialogOpen.value = false
        showSuccessDialog(grupoEditando.value ? 'Grupo actualizado.' : 'Grupo creado.')
        await cargarGrupos()
    } catch (e) {
        grupoFormErrors.value = e.response?.data?.errors ?? {}
        if (!Object.keys(grupoFormErrors.value).length) {
            grupoFormErrors.value._general = e.response?.data?.message || 'Error al guardar.'
        }
    } finally {
        grupoFormLoading.value = false
    }
}

// ── Toggle / Eliminar grupo ──────────────────────────────────────────────────
const grupoToggleLoading   = ref(null)
const grupoEliminarLoading = ref(null)

async function toggleGrupo(item) {
    const ok = await showDataTableStatusConfirmDialog(item.activo)
    if (!ok) return
    grupoToggleLoading.value = item.id
    try {
        await MicrosipGruposService.toggleGrupo(item.id)
        await cargarGrupos()
    } catch (e) { showErrorDialog(e) }
    finally { grupoToggleLoading.value = null }
}

async function eliminarGrupo(item) {
    const ok = await showDataTableDeleteConfirmDialog()
    if (!ok) return
    grupoEliminarLoading.value = item.id
    try {
        await MicrosipGruposService.destroyGrupo(item.id)
        showSuccessDialog('Grupo eliminado.')
        await cargarGrupos()
    } catch (e) { showErrorDialog(e) }
    finally { grupoEliminarLoading.value = null }
}

// ═════════════════════════════════════════════════════════════════════════════
// EQUIPOS
// ═════════════════════════════════════════════════════════════════════════════

const equipos        = ref([])
const equiposLoading = ref(false)
const equiposMeta    = ref({ current_page: 1, last_page: 1, total: 0 })
const equiposPage    = ref(1)
const equiposBusqueda = ref('')
const equiposFiltroGrupo = ref('')
const gruposParaSelector  = ref([])

async function cargarEquipos() {
    equiposLoading.value = true
    try {
        const params = { page: equiposPage.value, per_page: 50 }
        if (equiposBusqueda.value)    params.q        = equiposBusqueda.value
        if (equiposFiltroGrupo.value) params.group_id = equiposFiltroGrupo.value
        const { data } = await MicrosipGruposService.listEquipos(params)
        equipos.value          = data.data
        equiposMeta.value      = data.meta
        gruposParaSelector.value = data.grupos ?? gruposParaSelector.value
    } finally {
        equiposLoading.value = false
    }
}

function buscarEquipos() { equiposPage.value = 1; cargarEquipos() }

function cambiarPaginaEquipos(delta) {
    const next = equiposPage.value + delta
    if (next >= 1 && next <= equiposMeta.value.last_page) { equiposPage.value = next; cargarEquipos() }
}

// ── Formulario de equipo ──────────────────────────────────────────────────────
const equipoDialogOpen  = ref(false)
const equipoEditando    = ref(false)
const equipoFormLoading = ref(false)
const equipoFormErrors  = ref({})

const equipoFormVacio = () => ({
    id: null,
    nombre: '',
    hostname: '',
    group_id: null,
    activo: true,
    notas: '',
})
const equipoForm = ref(equipoFormVacio())

function abrirCrearEquipo() {
    equipoForm.value       = equipoFormVacio()
    equipoFormErrors.value = {}
    equipoEditando.value   = false
    equipoDialogOpen.value = true
}

function abrirEditarEquipo(item) {
    equipoForm.value = {
        id:       item.id,
        nombre:   item.nombre,
        hostname: item.hostname,
        group_id: item.group_id,
        activo:   item.activo,
        notas:    item.notas || '',
    }
    equipoFormErrors.value = {}
    equipoEditando.value   = true
    equipoDialogOpen.value = true
}

async function guardarEquipo() {
    equipoFormErrors.value = {}
    equipoFormLoading.value = true
    try {
        const payload = { ...equipoForm.value }
        if (equipoEditando.value) {
            await MicrosipGruposService.updateEquipo(equipoForm.value.id, payload)
        } else {
            await MicrosipGruposService.createEquipo(payload)
        }
        equipoDialogOpen.value = false
        showSuccessDialog(equipoEditando.value ? 'Equipo actualizado.' : 'Equipo registrado.')
        await cargarEquipos()
    } catch (e) {
        equipoFormErrors.value = e.response?.data?.errors ?? {}
        if (!Object.keys(equipoFormErrors.value).length) {
            equipoFormErrors.value._general = e.response?.data?.message || 'Error al guardar.'
        }
    } finally {
        equipoFormLoading.value = false
    }
}

// ── Toggle / Desasignar / Eliminar equipo ─────────────────────────────────────
const equipoToggleLoading      = ref(null)
const equipoDesasignarLoading  = ref(null)
const equipoEliminarLoading    = ref(null)

async function desasignarEquipo(item) {
    const ok = await showDataTableDeleteConfirmDialog()
    if (!ok) return
    equipoDesasignarLoading.value = item.id
    try {
        await MicrosipGruposService.desasignarEquipo(item.id)
        showSuccessDialog('Equipo desasignado. Ya aparece en el catálogo.')
        await cargarEquipos()
    } catch (e) { showErrorDialog(e) }
    finally { equipoDesasignarLoading.value = null }
}

async function toggleEquipo(item) {
    const ok = await showDataTableStatusConfirmDialog(item.activo)
    if (!ok) return
    equipoToggleLoading.value = item.id
    try {
        await MicrosipGruposService.toggleEquipo(item.id)
        await cargarEquipos()
    } catch (e) { showErrorDialog(e) }
    finally { equipoToggleLoading.value = null }
}

async function eliminarEquipo(item) {
    const ok = await showDataTableDeleteConfirmDialog()
    if (!ok) return
    equipoEliminarLoading.value = item.id
    try {
        await MicrosipGruposService.destroyEquipo(item.id)
        showSuccessDialog('Equipo eliminado.')
        await cargarEquipos()
    } catch (e) { showErrorDialog(e) }
    finally { equipoEliminarLoading.value = null }
}

// ── Init ──────────────────────────────────────────────────────────────────────
onMounted(() => {
    cargarGrupos()
    cargarEquipos()
})
</script>

<template>
    <div class="page-shell">

        <!-- ── Header ── -->
        <div class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-database-outline</v-icon>&nbsp;Microsip
                </span>
                <h1>Grupos y Equipos</h1>
                <p class="page-header-subtitle">Organiza los equipos en grupos y asigna los autorizadores responsables de cada grupo.</p>
            </div>
        </div>

        <!-- ── Contenido con tabs ── -->
        <div class="data-card">
            <div class="ge__tabs-bar">
                <div class="filter-segmented">
                    <button :class="{ 'is-active': tab === 'grupos' }" @click="tab = 'grupos'">
                        <v-icon size="16" class="mr-1">mdi-folder-account-outline</v-icon> Grupos
                    </button>
                    <button :class="{ 'is-active': tab === 'equipos' }" @click="tab = 'equipos'">
                        <v-icon size="16" class="mr-1">mdi-monitor-multiple</v-icon> Equipos
                    </button>
                </div>
            </div>

        <v-tabs-window v-model="tab">

            <!-- ═══════════════════ GRUPOS ═══════════════════ -->
            <v-tabs-window-item value="grupos">
                <div class="data-card__toolbar">
                    <div class="data-card__toolbar-left">
                        <v-text-field
                            v-model="gruposBusqueda"
                            placeholder="Buscar grupo..."
                            density="compact"
                            variant="outlined"
                            hide-details
                            clearable
                            prepend-inner-icon="mdi-magnify"
                            style="min-width:240px"
                            @keyup.enter="buscarGrupos"
                            @click:clear="gruposBusqueda = ''; buscarGrupos()"
                        />
                        <v-btn variant="tonal" color="primary" size="small" @click="buscarGrupos">Buscar</v-btn>
                    </div>
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="abrirCrearGrupo">
                        Nuevo grupo
                    </v-btn>
                </div>

                <v-table density="comfortable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Descripción</th>
                            <th>Autorizadores</th>
                            <th>Equipos</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="gruposLoading">
                            <td colspan="7" class="text-center py-4">Cargando...</td>
                        </tr>
                        <tr v-else-if="grupos.length === 0">
                            <td colspan="7" class="text-center py-4 text-medium-emphasis">Sin grupos registrados</td>
                        </tr>
                        <tr v-for="g in grupos" :key="g.id">
                            <td class="text-medium-emphasis">{{ g.id }}</td>
                            <td><b>{{ g.nombre }}</b></td>
                            <td class="ge__desc">{{ g.descripcion || '—' }}</td>
                            <td>
                                <div class="ge__chips">
                                    <v-chip
                                        v-for="a in (g.authorizers || [])"
                                        :key="a.id"
                                        size="x-small"
                                        :color="a.activo ? 'primary' : 'default'"
                                        label
                                    >{{ a.nombre }}</v-chip>
                                    <span v-if="!g.authorizers?.length" class="text-medium-emphasis text-caption">—</span>
                                </div>
                            </td>
                            <td>{{ g.equipment_count ?? 0 }}</td>
                            <td>
                                <span :class="['status-pill', g.activo ? 'status-pill--success' : '']">
                                    {{ g.activo ? 'Activo' : 'Inactivo' }}
                                </span>
                            </td>
                            <td class="ge__acciones">
                                <v-btn size="small" variant="text" icon="mdi-pencil" title="Editar" @click="abrirEditarGrupo(g)" />
                                <v-btn
                                    size="small" variant="text"
                                    :icon="g.activo ? 'mdi-toggle-switch' : 'mdi-toggle-switch-off-outline'"
                                    :color="g.activo ? 'warning' : 'success'"
                                    :loading="grupoToggleLoading === g.id"
                                    @click="toggleGrupo(g)"
                                />
                                <v-btn
                                    size="small" variant="text" icon="mdi-delete" color="error"
                                    :loading="grupoEliminarLoading === g.id"
                                    :disabled="(g.equipment_count ?? 0) > 0"
                                    :title="(g.equipment_count ?? 0) > 0 ? 'Mueve los equipos antes de eliminar' : 'Eliminar'"
                                    @click="eliminarGrupo(g)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </v-table>

                <div class="ge__paginacion">
                    <v-btn size="small" variant="text" :disabled="gruposPage <= 1" @click="cambiarPaginaGrupos(-1)">Anterior</v-btn>
                    <span>Página {{ gruposMeta.current_page }} de {{ gruposMeta.last_page }} ({{ gruposMeta.total }})</span>
                    <v-btn size="small" variant="text" :disabled="gruposPage >= gruposMeta.last_page" @click="cambiarPaginaGrupos(1)">Siguiente</v-btn>
                </div>
            </v-tabs-window-item>

            <!-- ═══════════════════ EQUIPOS ═══════════════════ -->
            <v-tabs-window-item value="equipos">
                <div class="data-card__toolbar">
                    <div class="data-card__toolbar-left">
                        <v-text-field
                            v-model="equiposBusqueda"
                            placeholder="Nombre o hostname..."
                            density="compact"
                            variant="outlined"
                            hide-details
                            clearable
                            prepend-inner-icon="mdi-magnify"
                            style="min-width:220px"
                            @keyup.enter="buscarEquipos"
                            @click:clear="equiposBusqueda = ''; buscarEquipos()"
                        />
                        <v-select
                            v-model="equiposFiltroGrupo"
                            :items="[{ id: '', nombre: 'Todos los grupos' }, ...gruposParaSelector]"
                            item-title="nombre"
                            item-value="id"
                            label="Grupo"
                            density="compact"
                            variant="outlined"
                            hide-details
                            style="min-width:180px"
                            @update:modelValue="buscarEquipos"
                        />
                        <v-btn variant="tonal" color="primary" size="small" @click="buscarEquipos">Buscar</v-btn>
                    </div>
                    <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="abrirCrearEquipo">
                        Nuevo equipo
                    </v-btn>
                </div>

                <v-table density="comfortable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Hostname (C#)</th>
                            <th>Grupo</th>
                            <th>Estado</th>
                            <th>Asignación</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="equiposLoading">
                            <td colspan="7" class="text-center py-4">Cargando...</td>
                        </tr>
                        <tr v-else-if="equipos.length === 0">
                            <td colspan="7" class="text-center py-4 text-medium-emphasis">Sin equipos registrados</td>
                        </tr>
                        <tr v-for="e in equipos" :key="e.id">
                            <td class="text-medium-emphasis">{{ e.id }}</td>
                            <td>{{ e.nombre }}</td>
                            <td><code>{{ e.hostname }}</code></td>
                            <td>
                                <span class="status-pill status-pill--teal">{{ e.group?.nombre ?? '—' }}</span>
                            </td>
                            <td>
                                <span :class="['status-pill', e.activo ? 'status-pill--success' : '']">
                                    {{ e.activo ? 'Activo' : 'Inactivo' }}
                                </span>
                            </td>
                            <td>
                                <span :class="['status-pill', e.assigned ? 'status-pill--info' : 'status-pill--teal']">
                                    {{ e.assigned ? 'Asignado' : 'Disponible' }}
                                </span>
                            </td>
                            <td class="ge__acciones">
                                <v-btn size="small" variant="text" icon="mdi-pencil" @click="abrirEditarEquipo(e)" />
                                <v-btn
                                    size="small" variant="text"
                                    :icon="e.activo ? 'mdi-toggle-switch' : 'mdi-toggle-switch-off-outline'"
                                    :color="e.activo ? 'warning' : 'success'"
                                    :loading="equipoToggleLoading === e.id"
                                    @click="toggleEquipo(e)"
                                />
                                <v-btn
                                    v-if="e.assigned"
                                    size="small" variant="text" icon="mdi-link-off" color="warning"
                                    title="Forzar desasignación"
                                    :loading="equipoDesasignarLoading === e.id"
                                    @click="desasignarEquipo(e)"
                                />
                                <v-btn
                                    size="small" variant="text" icon="mdi-delete" color="error"
                                    :loading="equipoEliminarLoading === e.id"
                                    @click="eliminarEquipo(e)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </v-table>

                <div class="ge__paginacion">
                    <v-btn size="small" variant="text" :disabled="equiposPage <= 1" @click="cambiarPaginaEquipos(-1)">Anterior</v-btn>
                    <span>Página {{ equiposMeta.current_page }} de {{ equiposMeta.last_page }} ({{ equiposMeta.total }})</span>
                    <v-btn size="small" variant="text" :disabled="equiposPage >= equiposMeta.last_page" @click="cambiarPaginaEquipos(1)">Siguiente</v-btn>
                </div>
            </v-tabs-window-item>

        </v-tabs-window>
        </div><!-- /data-card -->

        <!-- ═══════════════════ DIALOG GRUPO ═══════════════════ -->
        <v-dialog v-model="grupoDialogOpen" max-width="520" persistent>
            <v-card>
                <v-card-title>{{ grupoEditando ? 'Editar grupo' : 'Nuevo grupo' }}</v-card-title>
                <v-card-text>
                    <v-alert v-if="grupoFormErrors._general" type="error" variant="tonal" density="compact" class="mb-3">
                        {{ grupoFormErrors._general }}
                    </v-alert>
                    <div class="ge__form">
                        <v-text-field
                            v-model="grupoForm.nombre"
                            label="Nombre del grupo *"
                            density="compact"
                            variant="outlined"
                            autofocus
                            :error-messages="grupoFormErrors.nombre"
                        />
                        <v-textarea
                            v-model="grupoForm.descripcion"
                            label="Descripción"
                            density="compact"
                            variant="outlined"
                            rows="2"
                            auto-grow
                            :error-messages="grupoFormErrors.descripcion"
                        />
                        <v-select
                            v-model="grupoForm.authorizer_ids"
                            :items="autorizadoresDisponibles"
                            item-title="nombre"
                            item-value="id"
                            label="Autorizadores *"
                            multiple
                            chips
                            closable-chips
                            density="compact"
                            variant="outlined"
                            hint="Debe haber al menos uno."
                            persistent-hint
                            :error-messages="grupoFormErrors.authorizer_ids"
                        />
                        <v-switch
                            v-model="grupoForm.activo"
                            label="Activo"
                            color="success"
                            density="compact"
                            hide-details
                        />
                    </div>
                </v-card-text>
                <v-card-actions>
                    <v-btn color="primary" variant="flat" :loading="grupoFormLoading" @click="guardarGrupo">
                        {{ grupoEditando ? 'Actualizar' : 'Guardar' }}
                    </v-btn>
                    <v-spacer />
                    <v-btn variant="text" :disabled="grupoFormLoading" @click="grupoDialogOpen = false">Cancelar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- ═══════════════════ DIALOG EQUIPO ═══════════════════ -->
        <v-dialog v-model="equipoDialogOpen" max-width="520" persistent>
            <v-card>
                <v-card-title>{{ equipoEditando ? 'Editar equipo' : 'Nuevo equipo' }}</v-card-title>
                <v-card-text>
                    <v-alert v-if="equipoFormErrors._general" type="error" variant="tonal" density="compact" class="mb-3">
                        {{ equipoFormErrors._general }}
                    </v-alert>
                    <div class="ge__form">
                        <v-text-field
                            v-model="equipoForm.nombre"
                            label="Nombre descriptivo *"
                            density="compact"
                            variant="outlined"
                            autofocus
                            :error-messages="equipoFormErrors.nombre"
                        />
                        <v-text-field
                            v-model="equipoForm.hostname"
                            label="Hostname (exacto) *"
                            density="compact"
                            variant="outlined"
                            placeholder="CAJA01"
                            hint="Debe coincidir exactamente con lo que manda la app C#."
                            persistent-hint
                            :error-messages="equipoFormErrors.hostname"
                        />
                        <v-select
                            v-model="equipoForm.group_id"
                            :items="gruposParaSelector"
                            item-title="nombre"
                            item-value="id"
                            label="Grupo *"
                            density="compact"
                            variant="outlined"
                            :error-messages="equipoFormErrors.group_id"
                        />
                        <v-switch
                            v-model="equipoForm.activo"
                            label="Activo"
                            color="success"
                            density="compact"
                            hide-details
                        />
                        <v-textarea
                            v-model="equipoForm.notas"
                            label="Notas"
                            density="compact"
                            variant="outlined"
                            rows="2"
                            auto-grow
                            :error-messages="equipoFormErrors.notas"
                        />
                    </div>
                </v-card-text>
                <v-card-actions>
                    <v-btn color="primary" variant="flat" :loading="equipoFormLoading" @click="guardarEquipo">
                        {{ equipoEditando ? 'Actualizar' : 'Guardar' }}
                    </v-btn>
                    <v-spacer />
                    <v-btn variant="text" :disabled="equipoFormLoading" @click="equipoDialogOpen = false">Cancelar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
/* Barra de tabs dentro del data-card */
.ge__tabs-bar {
    display: flex;
    align-items: center;
    padding: 12px 16px;
    border-bottom: 1px solid var(--sichat-border);
    background: var(--sichat-surface-sunken);
}

/* Paginación */
.ge__paginacion {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: center;
    padding: 12px 16px;
    border-top: 1px solid var(--sichat-border);
    color: var(--sichat-muted);
    font-size: 13px;
}

/* Helpers de tabla */
.ge__desc    { max-width: 200px; font-size: 12px; color: var(--sichat-muted); }
.ge__acciones { white-space: nowrap; }
.ge__chips   { display: flex; gap: 4px; flex-wrap: wrap; }
.ge__form    { display: flex; flex-direction: column; gap: 12px; padding-top: 4px; }
</style>

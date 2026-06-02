<script setup>
import { onMounted, ref } from 'vue'
import MicrosipAutorizadoresService from '@/services/MicrosipAutorizadoresService'
import PlantillasService from '@/services/Plantilas-CampaniasService'
import {
    showDataTableDeleteConfirmDialog,
    showDataTableStatusConfirmDialog,
    showErrorDialog,
    showSuccessDialog,
} from '@/Utils/Dialogs'

// ── plantillas aprobadas ─────────────────────────────────────────────────────
const plantillasOpciones = ref([])

async function cargarPlantillas() {
    try {
        const { data } = await PlantillasService.getPlantillas()
        const todas = data?.dataset?.data ?? []
        plantillasOpciones.value = todas
            .filter(p => (p.estatus || '').toUpperCase() === 'APPROVED')
            .map(p => ({ title: `${p.name}  (${p.language})`, value: p.name }))
    } catch {
        // sin plantillas no es error crítico
    }
}

// ── números de WhatsApp disponibles ──────────────────────────────────────────
const botPhonesOpciones = ref([])

async function cargarBotPhones() {
    try {
        const { data } = await MicrosipAutorizadoresService.getBotPhones()
        botPhonesOpciones.value = (data.data ?? []).map(p => ({
            title: p.is_primary ? `${p.label} — ${p.display_number} (principal)` : `${p.label} — ${p.display_number}`,
            value: p.id,
        }))
    } catch {
        // no crítico
    }
}

// ── listado ──────────────────────────────────────────────────────────────────
const items   = ref([])
const loading = ref(false)
const meta    = ref({ current_page: 1, last_page: 1, total: 0 })
const page    = ref(1)
const busqueda = ref('')

async function cargar() {
    loading.value = true
    try {
        const params = { page: page.value, per_page: 20 }
        if (busqueda.value) params.q = busqueda.value
        const { data } = await MicrosipAutorizadoresService.list(params)
        items.value = data.data
        meta.value  = data.meta
    } finally {
        loading.value = false
    }
}

function buscar() { page.value = 1; cargar() }

function cambiarPagina(delta) {
    const next = page.value + delta
    if (next >= 1 && next <= meta.value.last_page) { page.value = next; cargar() }
}

// ── formulario crear / editar ─────────────────────────────────────────────────
const dialogOpen  = ref(false)
const editando    = ref(false)
const formLoading = ref(false)
const formErrors  = ref({})

const formVacio = () => ({
    id: null,
    nombre: '',
    telefono_whatsapp: '',
    plantilla_whatsapp: '',
    bot_phone_number_id: null,
    usuario_microsip: '',
    password_microsip: '',
    activo: true,
    notas: '',
})
const form = ref(formVacio())

function abrirCrear() {
    form.value       = formVacio()
    formErrors.value = {}
    editando.value   = false
    dialogOpen.value = true
    cargarPlantillas()
    cargarBotPhones()
}

function abrirEditar(item) {
    form.value = {
        id:                  item.id,
        nombre:              item.nombre,
        telefono_whatsapp:   item.telefono_whatsapp,
        plantilla_whatsapp:  item.plantilla_whatsapp || '',
        bot_phone_number_id: item.bot_phone_number?.id ?? null,
        usuario_microsip:    item.usuario_microsip,
        password_microsip:   '',
        activo:              item.activo,
        notas:               item.notas || '',
    }
    formErrors.value = {}
    editando.value   = true
    dialogOpen.value = true
    cargarPlantillas()
    cargarBotPhones()
}

async function guardar() {
    formErrors.value = {}
    formLoading.value = true
    try {
        const payload = { ...form.value }
        if (!payload.password_microsip) delete payload.password_microsip

        if (editando.value) {
            await MicrosipAutorizadoresService.update(form.value.id, payload)
        } else {
            await MicrosipAutorizadoresService.create(payload)
        }
        dialogOpen.value = false
        showSuccessDialog(editando.value ? 'Autorizador actualizado.' : 'Autorizador creado.')
        await cargar()
    } catch (e) {
        formErrors.value = e.response?.data?.errors ?? {}
        if (!Object.keys(formErrors.value).length) {
            formErrors.value._general = e.response?.data?.message || 'Error al guardar.'
        }
    } finally {
        formLoading.value = false
    }
}

// ── toggle activo ─────────────────────────────────────────────────────────────
const toggleLoading = ref(null)

async function toggleActivo(item) {
    const ok = await showDataTableStatusConfirmDialog(item.activo)
    if (!ok) return
    toggleLoading.value = item.id
    try {
        await MicrosipAutorizadoresService.toggle(item.id)
        await cargar()
    } catch (e) {
        showErrorDialog(e)
    } finally {
        toggleLoading.value = null
    }
}

// ── eliminar ──────────────────────────────────────────────────────────────────
const eliminarLoading = ref(null)

async function eliminar(item) {
    const ok = await showDataTableDeleteConfirmDialog()
    if (!ok) return
    eliminarLoading.value = item.id
    try {
        await MicrosipAutorizadoresService.destroy(item.id)
        showSuccessDialog('Autorizador eliminado.')
        await cargar()
    } catch (e) {
        showErrorDialog(e)
    } finally {
        eliminarLoading.value = null
    }
}

onMounted(cargar)
</script>

<template>
    <div class="ms-auth">
        <div class="ms-auth__head">
            <div>
                <h2>Usuarios autorizadores</h2>
                <p>Supervisores que pueden aprobar o rechazar autorizaciones Microsip vía WhatsApp.</p>
            </div>
            <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="abrirCrear">
                Nuevo autorizador
            </v-btn>
        </div>

        <div class="ms-auth__filtros">
            <v-text-field
                v-model="busqueda"
                label="Buscar por nombre, usuario o teléfono"
                density="compact"
                variant="outlined"
                hide-details
                clearable
                style="max-width: 360px"
                prepend-inner-icon="mdi-magnify"
                @keyup.enter="buscar"
                @click:clear="busqueda = ''; buscar()"
            />
            <v-btn color="primary" variant="flat" @click="buscar">Buscar</v-btn>
        </div>

        <v-table density="comfortable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Teléfono WhatsApp</th>
                    <th>Número envío</th>
                    <th>Grupos</th>
                    <th>Usuario Microsip</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading">
                    <td colspan="8" class="text-center py-4">Cargando...</td>
                </tr>
                <tr v-else-if="items.length === 0">
                    <td colspan="8" class="text-center py-4 text-medium-emphasis">Sin autorizadores registrados</td>
                </tr>
                <tr v-for="item in items" :key="item.id">
                    <td class="text-medium-emphasis">{{ item.id }}</td>
                    <td>{{ item.nombre }}</td>
                    <td>{{ item.telefono_whatsapp }}</td>
                    <td class="text-caption text-medium-emphasis">
                        {{ item.bot_phone_number ? `${item.bot_phone_number.label} — ${item.bot_phone_number.display_number}` : 'Principal (default)' }}
                    </td>
                    <td>
                        <div class="ms-auth__chips">
                            <v-chip v-for="g in (item.groups || [])" :key="g.id" size="x-small" color="secondary" label>{{ g.nombre }}</v-chip>
                            <span v-if="!item.groups?.length" class="text-medium-emphasis text-caption">—</span>
                        </div>
                    </td>
                    <td><code>{{ item.usuario_microsip }}</code></td>
                    <td>
                        <v-chip :color="item.activo ? 'success' : 'default'" size="small" label>
                            {{ item.activo ? 'Activo' : 'Inactivo' }}
                        </v-chip>
                    </td>
                    <td class="ms-auth__acciones">
                        <v-btn
                            size="small" variant="text" icon="mdi-pencil"
                            title="Editar"
                            @click="abrirEditar(item)"
                        />
                        <v-btn
                            size="small" variant="text"
                            :icon="item.activo ? 'mdi-toggle-switch' : 'mdi-toggle-switch-off-outline'"
                            :color="item.activo ? 'warning' : 'success'"
                            :title="item.activo ? 'Desactivar' : 'Activar'"
                            :loading="toggleLoading === item.id"
                            @click="toggleActivo(item)"
                        />
                        <v-btn
                            size="small" variant="text" icon="mdi-delete" color="error"
                            title="Eliminar"
                            :loading="eliminarLoading === item.id"
                            @click="eliminar(item)"
                        />
                    </td>
                </tr>
            </tbody>
        </v-table>

        <div class="ms-auth__paginacion">
            <v-btn size="small" variant="text" :disabled="page <= 1" @click="cambiarPagina(-1)">Anterior</v-btn>
            <span>Página {{ meta.current_page }} de {{ meta.last_page }} ({{ meta.total }} registros)</span>
            <v-btn size="small" variant="text" :disabled="page >= meta.last_page" @click="cambiarPagina(1)">Siguiente</v-btn>
        </div>

        <!-- Dialog crear / editar -->
        <v-dialog v-model="dialogOpen" max-width="540" persistent>
            <v-card>
                <v-card-title>{{ editando ? 'Editar autorizador' : 'Nuevo autorizador' }}</v-card-title>
                <v-card-text>
                    <v-alert v-if="formErrors._general" type="error" variant="tonal" density="compact" class="mb-3">
                        {{ formErrors._general }}
                    </v-alert>

                    <div class="ms-auth__form">
                        <v-text-field
                            v-model="form.nombre"
                            label="Nombre *"
                            density="compact"
                            variant="outlined"
                            :error-messages="formErrors.nombre"
                            autofocus
                        />
                        <v-text-field
                            v-model="form.telefono_whatsapp"
                            label="Teléfono WhatsApp *"
                            density="compact"
                            variant="outlined"
                            placeholder="526251234567"
                            hint="Con lada, sin espacios ni guiones. Ej: 526251234567"
                            persistent-hint
                            :error-messages="formErrors.telefono_whatsapp"
                        />
                        <v-autocomplete
                            v-model="form.plantilla_whatsapp"
                            :items="plantillasOpciones"
                            label="Plantilla WhatsApp"
                            density="compact"
                            variant="outlined"
                            clearable
                            prepend-inner-icon="mdi-whatsapp"
                            placeholder="Seleccionar plantilla aprobada..."
                            hint="Vacío = mensaje interactivo (requiere conversación activa de 24h)."
                            persistent-hint
                            no-data-text="Sin plantillas APPROVED. Sincroniza desde Meta."
                            :error-messages="formErrors.plantilla_whatsapp"
                        />
                        <v-autocomplete
                            v-model="form.bot_phone_number_id"
                            :items="botPhonesOpciones"
                            label="Número de envío"
                            density="compact"
                            variant="outlined"
                            clearable
                            prepend-inner-icon="mdi-phone-outgoing"
                            placeholder="Vacío = usar número principal"
                            hint="Número desde el que Sichat le envía las notificaciones a este autorizador."
                            persistent-hint
                            no-data-text="Sin números activos configurados."
                            :error-messages="formErrors.bot_phone_number_id"
                        />
                        <v-text-field
                            v-model="form.usuario_microsip"
                            label="Usuario Microsip *"
                            density="compact"
                            variant="outlined"
                            :error-messages="formErrors.usuario_microsip"
                        />
                        <v-text-field
                            v-model="form.password_microsip"
                            label="Contraseña Microsip"
                            type="password"
                            density="compact"
                            variant="outlined"
                            autocomplete="new-password"
                            :hint="editando ? 'Dejar vacío para conservar la actual' : 'Requerida al crear'"
                            persistent-hint
                            :error-messages="formErrors.password_microsip"
                        />
                        <v-switch
                            v-model="form.activo"
                            label="Activo"
                            color="success"
                            density="compact"
                            hide-details
                        />
                        <v-textarea
                            v-model="form.notas"
                            label="Notas"
                            density="compact"
                            variant="outlined"
                            rows="2"
                            auto-grow
                            :error-messages="formErrors.notas"
                        />
                    </div>
                </v-card-text>
                <v-card-actions>
                    <v-btn color="primary" variant="flat" :loading="formLoading" @click="guardar">
                        {{ editando ? 'Actualizar' : 'Guardar' }}
                    </v-btn>
                    <v-spacer />
                    <v-btn variant="text" :disabled="formLoading" @click="dialogOpen = false">Cancelar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.ms-auth { padding: 16px; }
.ms-auth__head { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 14px; }
.ms-auth__head h2 { font-weight: 800; margin: 0 0 2px; }
.ms-auth__head p { color: #64748b; font-size: 13px; margin: 0; }
.ms-auth__filtros { display: flex; gap: 10px; align-items: center; margin-bottom: 14px; flex-wrap: wrap; }
.ms-auth__chips { display: flex; gap: 4px; flex-wrap: wrap; }
.ms-auth__acciones { white-space: nowrap; }
.ms-auth__paginacion { display: flex; gap: 12px; align-items: center; justify-content: center; margin-top: 14px; color: #64748b; font-size: 13px; }
.ms-auth__form { display: flex; flex-direction: column; gap: 12px; padding-top: 4px; }
</style>

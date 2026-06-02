<script setup>
import { onMounted, ref } from 'vue'
import MicrosipBitacoraService from '@/services/MicrosipBitacoraService'

// ── listado ──────────────────────────────────────────────────────────────────
const items        = ref([])
const loading      = ref(false)
const meta         = ref({ current_page: 1, last_page: 1, total: 0 })
const page         = ref(1)
const autorizadores = ref([])

const filtros = ref({
    desde: '',
    hasta: '',
    estatus: '',
    equipo: '',
    usuario_windows: '',
    authorizer_id: '',
})

const estatusOptions = [
    { value: 'PENDIENTE',  label: 'Pendiente'  },
    { value: 'AUTORIZADO', label: 'Autorizado' },
    { value: 'RECHAZADO',  label: 'Rechazado'  },
    { value: 'EXPIRADO',   label: 'Expirado'   },
    { value: 'ERROR',      label: 'Error'       },
]

async function cargar() {
    loading.value = true
    try {
        const params = { page: page.value, per_page: 20 }
        if (filtros.value.desde)         params.desde          = filtros.value.desde
        if (filtros.value.hasta)         params.hasta          = filtros.value.hasta
        if (filtros.value.estatus)       params.estatus        = filtros.value.estatus
        if (filtros.value.equipo)        params.equipo         = filtros.value.equipo
        if (filtros.value.usuario_windows) params.usuario_windows = filtros.value.usuario_windows
        if (filtros.value.authorizer_id) params.authorizer_id  = filtros.value.authorizer_id

        const { data } = await MicrosipBitacoraService.list(params)
        items.value       = data.data
        meta.value        = data.meta
        autorizadores.value = data.autorizadores ?? autorizadores.value
    } finally {
        loading.value = false
    }
}

function aplicarFiltros() { page.value = 1; cargar() }
function limpiarFiltros() {
    filtros.value = { desde: '', hasta: '', estatus: '', equipo: '', usuario_windows: '', authorizer_id: '' }
    page.value = 1
    cargar()
}

function cambiarPagina(delta) {
    const next = page.value + delta
    if (next >= 1 && next <= meta.value.last_page) { page.value = next; cargar() }
}

// ── detalle ───────────────────────────────────────────────────────────────────
const detalle        = ref(null)
const screenshotUrl  = ref(null)
const detalleOpen    = ref(false)
const detalleLoading = ref(false)

async function verDetalle(id) {
    detalleLoading.value = true
    detalleOpen.value    = true
    try {
        const { data } = await MicrosipBitacoraService.show(id)
        detalle.value       = data.data
        screenshotUrl.value = data.screenshot_url
    } finally {
        detalleLoading.value = false
    }
}

function colorEstatus(estatus) {
    return {
        PENDIENTE:  'warning',
        AUTORIZADO: 'success',
        RECHAZADO:  'error',
        EXPIRADO:   'default',
        ERROR:      'error',
    }[estatus] ?? 'default'
}

function fmtFecha(v) {
    return v ? new Date(v).toLocaleString('es-MX') : '—'
}

onMounted(cargar)
</script>

<template>
    <div class="ms-bita">
        <div class="ms-bita__head">
            <h2>Bitácora de autorizaciones</h2>
            <p>Registro de todas las solicitudes de autorización Microsip. Solo lectura.</p>
        </div>

        <!-- Filtros -->
        <div class="ms-bita__filtros">
            <v-text-field v-model="filtros.desde" type="date" label="Desde" density="compact" variant="outlined" hide-details style="max-width:160px" />
            <v-text-field v-model="filtros.hasta" type="date" label="Hasta" density="compact" variant="outlined" hide-details style="max-width:160px" />
            <v-select
                v-model="filtros.estatus"
                :items="estatusOptions"
                item-title="label"
                item-value="value"
                label="Estatus"
                clearable
                density="compact"
                variant="outlined"
                hide-details
                style="max-width:160px"
            />
            <v-text-field v-model="filtros.equipo" label="Equipo" density="compact" variant="outlined" hide-details style="max-width:140px" placeholder="CAJA01" />
            <v-text-field v-model="filtros.usuario_windows" label="Usuario Windows" density="compact" variant="outlined" hide-details style="max-width:180px" />
            <v-select
                v-model="filtros.authorizer_id"
                :items="[{id:'',nombre:'Todos'}, ...autorizadores]"
                item-title="nombre"
                item-value="id"
                label="Autorizador"
                density="compact"
                variant="outlined"
                hide-details
                style="max-width:180px"
            />
            <v-btn color="primary" variant="flat" @click="aplicarFiltros">Filtrar</v-btn>
            <v-btn variant="text" @click="limpiarFiltros">Limpiar</v-btn>
        </div>

        <v-table density="comfortable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Fecha solicitud</th>
                    <th>Usuario Windows</th>
                    <th>Equipo</th>
                    <th>Comentario</th>
                    <th>Estatus</th>
                    <th>Autorizador</th>
                    <th>Fecha respuesta</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading">
                    <td colspan="9" class="text-center py-4">Cargando...</td>
                </tr>
                <tr v-else-if="items.length === 0">
                    <td colspan="9" class="text-center py-4 text-medium-emphasis">Sin solicitudes con los filtros aplicados</td>
                </tr>
                <tr v-for="item in items" :key="item.id">
                    <td class="text-medium-emphasis">{{ item.id }}</td>
                    <td>{{ fmtFecha(item.fecha_solicitud) }}</td>
                    <td>{{ item.usuario_windows }}</td>
                    <td><code>{{ item.equipo }}</code></td>
                    <td class="ms-bita__comentario">{{ item.comentario || '—' }}</td>
                    <td>
                        <v-chip :color="colorEstatus(item.estatus)" size="small" label>
                            {{ item.estatus }}
                        </v-chip>
                    </td>
                    <td>{{ item.authorizer?.nombre ?? '—' }}</td>
                    <td>{{ fmtFecha(item.fecha_respuesta) }}</td>
                    <td>
                        <v-btn size="small" variant="text" icon="mdi-eye" title="Ver detalle" @click="verDetalle(item.id)" />
                    </td>
                </tr>
            </tbody>
        </v-table>

        <div class="ms-bita__paginacion">
            <v-btn size="small" variant="text" :disabled="page <= 1" @click="cambiarPagina(-1)">Anterior</v-btn>
            <span>Página {{ meta.current_page }} de {{ meta.last_page }} ({{ meta.total }} registros)</span>
            <v-btn size="small" variant="text" :disabled="page >= meta.last_page" @click="cambiarPagina(1)">Siguiente</v-btn>
        </div>

        <!-- Dialog detalle -->
        <v-dialog v-model="detalleOpen" max-width="760">
            <v-card>
                <v-card-title class="ms-bita__dtitle" v-if="detalle">
                    <span>Solicitud #{{ detalle.id }}</span>
                    <v-chip :color="colorEstatus(detalle.estatus)" size="small" label>{{ detalle.estatus }}</v-chip>
                </v-card-title>

                <v-card-text v-if="detalleLoading" class="text-center py-6">
                    <v-progress-circular indeterminate color="primary" />
                </v-card-text>

                <v-card-text v-else-if="detalle">
                    <div class="ms-bita__dgrid">
                        <div><span>UUID</span><b class="ms-bita__uuid">{{ detalle.solicitud_uuid }}</b></div>
                        <div><span>Usuario Windows</span><b>{{ detalle.usuario_windows }}</b></div>
                        <div><span>Equipo</span><b>{{ detalle.equipo }}</b></div>
                        <div><span>Comentario</span><b>{{ detalle.comentario || '—' }}</b></div>
                        <div><span>Autorizador</span><b>{{ detalle.authorizer?.nombre ?? '—' }}</b></div>
                        <div><span>Autorizado por</span><b>{{ detalle.autorizado_por || '—' }}</b></div>
                        <div><span>Mensaje respuesta</span><b>{{ detalle.mensaje_respuesta || '—' }}</b></div>
                        <div><span>Fecha solicitud</span><b>{{ fmtFecha(detalle.fecha_solicitud) }}</b></div>
                        <div><span>Fecha respuesta</span><b>{{ fmtFecha(detalle.fecha_respuesta) }}</b></div>
                        <div><span>IP origen</span><b>{{ detalle.ip_origen || '—' }}</b></div>
                        <div><span>IP respuesta</span><b>{{ detalle.ip_respuesta || '—' }}</b></div>
                        <div><span>User Agent</span><b class="ms-bita__ua">{{ detalle.user_agent || '—' }}</b></div>
                    </div>

                    <div v-if="screenshotUrl" class="ms-bita__screenshot">
                        <div class="ms-bita__sub">Evidencia (screenshot)</div>
                        <img :src="screenshotUrl" alt="Evidencia" class="ms-bita__img" />
                        <div class="mt-1">
                            <a :href="screenshotUrl" target="_blank" class="text-caption">Abrir en tamaño completo</a>
                        </div>
                    </div>
                    <div v-else class="text-medium-emphasis text-caption mt-2">Sin evidencia adjunta.</div>
                </v-card-text>

                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="detalleOpen = false">Cerrar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.ms-bita { padding: 16px; }
.ms-bita__head { margin-bottom: 14px; }
.ms-bita__head h2 { font-weight: 800; margin: 0 0 2px; }
.ms-bita__head p { color: #64748b; font-size: 13px; margin: 0; }
.ms-bita__filtros { display: flex; gap: 10px; align-items: center; margin-bottom: 14px; flex-wrap: wrap; }
.ms-bita__comentario { max-width: 180px; font-size: 12px; color: #64748b; }
.ms-bita__paginacion { display: flex; gap: 12px; align-items: center; justify-content: center; margin-top: 14px; color: #64748b; font-size: 13px; }
.ms-bita__dtitle { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.ms-bita__dgrid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px 24px; margin-bottom: 14px; }
.ms-bita__dgrid > div { display: flex; flex-direction: column; border-bottom: 1px solid #eef2f7; padding-bottom: 4px; }
.ms-bita__dgrid span { font-size: 11px; color: #64748b; text-transform: uppercase; }
.ms-bita__dgrid b { font-size: 13px; }
.ms-bita__uuid { font-size: 11px; font-family: monospace; word-break: break-all; }
.ms-bita__ua { font-size: 11px; word-break: break-all; }
.ms-bita__sub { font-weight: 700; font-size: 13px; margin: 12px 0 6px; color: #334155; }
.ms-bita__screenshot { margin-top: 12px; }
.ms-bita__img { max-width: 100%; max-height: 360px; object-fit: contain; border: 1px solid #e2e8f0; border-radius: 8px; }
</style>

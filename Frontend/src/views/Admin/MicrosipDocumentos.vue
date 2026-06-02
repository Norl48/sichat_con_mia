<script setup>
import { onMounted, ref } from 'vue'
import MicrosipDocumentosService from '@/services/MicrosipDocumentosService'

const items = ref([])
const loading = ref(false)
const meta = ref({ current_page: 1, last_page: 1, total: 0 })
const page = ref(1)

const filtros = ref({ tipo: null, estatus: null, q: '', desde: null, hasta: null })

const tipoOptions = [
    { value: 'pedido', label: 'Pedido' },
    { value: 'remision', label: 'Remision' },
    { value: 'factura', label: 'Factura' },
    { value: 'venta_mostrador', label: 'Venta mostrador' },
]
const estatusOptions = [
    { value: 'enviado', label: 'Enviado' },
    { value: 'error', label: 'Error' },
    { value: 'pendiente', label: 'Pendiente' },
]

const detalle = ref(null)
const detalleOpen = ref(false)
const accionLoading = ref(null)
const verJson = ref(false)

const tipoLabel = { pedido: 'Pedido', remision: 'Remision', factura: 'Factura', venta_mostrador: 'Venta mostrador' }

function fmtFecha(value) {
    return value ? new Date(value).toLocaleString() : '-'
}

function colorEstatus(estatus) {
    return { enviado: 'success', error: 'error', pendiente: 'warning' }[estatus] || 'grey'
}

async function cargar() {
    loading.value = true
    try {
        const params = { page: page.value, per_page: 20 }
        if (filtros.value.tipo) params.tipo = filtros.value.tipo
        if (filtros.value.estatus) params.estatus = filtros.value.estatus
        if (filtros.value.q) params.q = filtros.value.q
        if (filtros.value.desde) params.desde = filtros.value.desde
        if (filtros.value.hasta) params.hasta = filtros.value.hasta
        const { data } = await MicrosipDocumentosService.list(params)
        items.value = data.data
        meta.value = data.meta
    } finally {
        loading.value = false
    }
}

function aplicarFiltros() {
    page.value = 1
    cargar()
}

function cambiarPagina(delta) {
    const next = page.value + delta
    if (next >= 1 && next <= meta.value.last_page) {
        page.value = next
        cargar()
    }
}

async function verDetalle(id) {
    const { data } = await MicrosipDocumentosService.show(id)
    detalle.value = data.data
    verJson.value = false
    detalleOpen.value = true
}

async function reintentar(doc) {
    accionLoading.value = doc.id
    try {
        const { data } = await MicrosipDocumentosService.retry(doc.id)
        alert(data.message)
        await cargar()
    } catch (e) {
        alert(e.response?.data?.message || 'No se pudo reintentar')
    } finally {
        accionLoading.value = null
    }
}

async function descartar(doc) {
    if (!confirm('Descartar este documento? No se podra recuperar.')) return
    accionLoading.value = doc.id
    try {
        await MicrosipDocumentosService.discard(doc.id)
        await cargar()
    } finally {
        accionLoading.value = null
    }
}

onMounted(cargar)
</script>

<template>
    <div class="ms-docs">
        <div class="ms-docs__head">
            <h2>Documentos Microsip</h2>
            <p>Pedidos, remisiones, facturas y ventas de mostrador enviados a Microsip.</p>
        </div>

        <div class="ms-docs__filtros">
            <v-select v-model="filtros.tipo" :items="tipoOptions" item-title="label" item-value="value" label="Tipo" clearable density="compact" variant="outlined" hide-details style="max-width: 200px" />
            <v-select v-model="filtros.estatus" :items="estatusOptions" item-title="label" item-value="value" label="Estatus" clearable density="compact" variant="outlined" hide-details style="max-width: 200px" />
            <v-text-field v-model="filtros.q" label="Buscar (folio, cliente, error)" density="compact" variant="outlined" hide-details style="max-width: 320px" @keyup.enter="aplicarFiltros" />
            <v-text-field v-model="filtros.desde" type="date" label="Desde" density="compact" variant="outlined" hide-details style="max-width: 170px" />
            <v-text-field v-model="filtros.hasta" type="date" label="Hasta" density="compact" variant="outlined" hide-details style="max-width: 170px" />
            <v-btn color="primary" variant="flat" @click="aplicarFiltros">Filtrar</v-btn>
        </div>

        <v-table density="comfortable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Fecha</th>
                    <th>Tipo</th>
                    <th>Cliente</th>
                    <th>Folio</th>
                    <th>Estatus</th>
                    <th>Error</th>
                    <th>Intentos</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading">
                    <td colspan="9" class="text-center">Cargando...</td>
                </tr>
                <tr v-else-if="items.length === 0">
                    <td colspan="9" class="text-center">Sin documentos</td>
                </tr>
                <tr v-for="doc in items" :key="doc.id">
                    <td>{{ doc.id }}</td>
                    <td>{{ new Date(doc.created_at).toLocaleString() }}</td>
                    <td>{{ doc.tipo }}</td>
                    <td>{{ doc.cliente_id || '-' }}</td>
                    <td>{{ doc.folio || '-' }}</td>
                    <td><v-chip :color="colorEstatus(doc.estatus)" size="small" label>{{ doc.estatus }}</v-chip></td>
                    <td class="ms-docs__error">{{ doc.error_mensaje || '-' }}</td>
                    <td>{{ doc.intentos }}</td>
                    <td class="ms-docs__acciones">
                        <v-btn size="small" variant="text" icon="mdi-eye" title="Ver detalle" @click="verDetalle(doc.id)" />
                        <v-btn v-if="doc.estatus !== 'enviado'" size="small" variant="flat" color="success" icon="mdi-send" title="Reenviar a Microsip" :loading="accionLoading === doc.id" @click="reintentar(doc)" />
                        <v-btn size="small" variant="text" icon="mdi-delete" color="error" title="Descartar" @click="descartar(doc)" />
                    </td>
                </tr>
            </tbody>
        </v-table>

        <div class="ms-docs__paginacion">
            <v-btn size="small" variant="text" :disabled="page <= 1" @click="cambiarPagina(-1)">Anterior</v-btn>
            <span>Pagina {{ meta.current_page }} de {{ meta.last_page }} ({{ meta.total }} docs)</span>
            <v-btn size="small" variant="text" :disabled="page >= meta.last_page" @click="cambiarPagina(1)">Siguiente</v-btn>
        </div>

        <v-dialog v-model="detalleOpen" max-width="720">
            <v-card v-if="detalle">
                <v-card-title class="ms-detalle__title">
                    <span>{{ tipoLabel[detalle.tipo] || detalle.tipo }} #{{ detalle.id }}</span>
                    <v-chip :color="colorEstatus(detalle.estatus)" size="small" label>{{ detalle.estatus }}</v-chip>
                </v-card-title>

                <v-card-text>
                    <v-alert v-if="detalle.estatus === 'error'" type="error" variant="tonal" density="compact" class="mb-3">
                        <strong>No se pudo enviar a Microsip.</strong><br>
                        {{ detalle.error_mensaje || 'Sin detalle del error.' }}
                        <span v-if="detalle.error_codigo"> ({{ detalle.error_codigo }})</span>
                    </v-alert>
                    <v-alert v-else-if="detalle.estatus === 'pendiente'" type="warning" variant="tonal" density="compact" class="mb-3">
                        Pendiente de envio. {{ detalle.error_mensaje || 'Se reintentara automaticamente.' }}
                    </v-alert>
                    <v-alert v-else type="success" variant="tonal" density="compact" class="mb-3">
                        Enviado a Microsip correctamente. Folio <strong>{{ detalle.folio || '-' }}</strong>
                        <span v-if="detalle.documento_id"> · Documento {{ detalle.documento_id }}</span>
                    </v-alert>

                    <div class="ms-detalle__grid">
                        <div><span>Cliente</span><b>{{ detalle.cliente_id || '-' }}</b></div>
                        <div><span>Vendedor</span><b>{{ detalle.payload?.vendedorId || '-' }}</b></div>
                        <div><span>Almacen</span><b>{{ detalle.payload?.almacenId || '-' }}</b></div>
                        <div><span>Sucursal</span><b>{{ detalle.payload?.sucursalId || '-' }}</b></div>
                        <div><span>Folio</span><b>{{ detalle.folio || '-' }}</b></div>
                        <div><span>Intentos</span><b>{{ detalle.intentos }}</b></div>
                        <div><span>Creado</span><b>{{ fmtFecha(detalle.created_at) }}</b></div>
                        <div><span>Ultimo intento</span><b>{{ fmtFecha(detalle.ultimo_intento_at) }}</b></div>
                    </div>

                    <div class="ms-detalle__sub">Articulos</div>
                    <v-table density="compact" class="ms-detalle__tabla">
                        <thead>
                            <tr><th>Articulo</th><th>Cantidad</th><th>Precio</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="(r, i) in (detalle.payload?.renglones || [])" :key="i">
                                <td>#{{ r.articuloId }}</td>
                                <td>{{ r.unidades }}</td>
                                <td>{{ r.precioUnitario == null ? 'Microsip resuelve' : r.precioUnitario }}</td>
                            </tr>
                            <tr v-if="!(detalle.payload?.renglones || []).length">
                                <td colspan="3" class="text-center">Sin articulos</td>
                            </tr>
                        </tbody>
                    </v-table>

                    <v-btn variant="text" size="small" class="mt-2" :prepend-icon="verJson ? 'mdi-chevron-up' : 'mdi-chevron-down'" @click="verJson = !verJson">
                        {{ verJson ? 'Ocultar' : 'Ver' }} datos tecnicos
                    </v-btn>
                    <div v-if="verJson">
                        <div class="ms-detalle__sub">Payload enviado</div>
                        <pre class="ms-docs__json">{{ JSON.stringify(detalle.payload, null, 2) }}</pre>
                        <div class="ms-detalle__sub">Respuesta</div>
                        <pre class="ms-docs__json">{{ JSON.stringify(detalle.respuesta, null, 2) }}</pre>
                    </div>
                </v-card-text>

                <v-card-actions>
                    <v-btn v-if="detalle.estatus !== 'enviado'" color="success" variant="flat" prepend-icon="mdi-send" :loading="accionLoading === detalle.id" @click="reintentar(detalle)">
                        Reenviar
                    </v-btn>
                    <v-spacer />
                    <v-btn variant="text" @click="detalleOpen = false">Cerrar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.ms-docs { padding: 16px; }
.ms-docs__head h2 { font-weight: 800; }
.ms-docs__head p { color: #64748b; font-size: 13px; margin-bottom: 14px; }
.ms-docs__filtros { display: flex; gap: 10px; align-items: center; margin-bottom: 14px; flex-wrap: wrap; }
.ms-docs__error { max-width: 280px; font-size: 12px; color: #b91c1c; }
.ms-docs__acciones { white-space: nowrap; }
.ms-docs__paginacion { display: flex; gap: 12px; align-items: center; justify-content: center; margin-top: 14px; color: #64748b; font-size: 13px; }
.ms-docs__json { background: #0f172a; color: #e2e8f0; padding: 10px; border-radius: 8px; font-size: 12px; max-height: 240px; overflow: auto; }
.ms-detalle__title { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.ms-detalle__grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px 24px; margin-bottom: 14px; }
.ms-detalle__grid > div { display: flex; flex-direction: column; border-bottom: 1px solid #eef2f7; padding-bottom: 4px; }
.ms-detalle__grid span { font-size: 11px; color: #64748b; text-transform: uppercase; }
.ms-detalle__grid b { font-size: 14px; color: #0f172a; }
.ms-detalle__sub { font-weight: 700; font-size: 13px; margin: 12px 0 6px; color: #334155; }
.ms-detalle__tabla { border: 1px solid #eef2f7; border-radius: 8px; }
</style>

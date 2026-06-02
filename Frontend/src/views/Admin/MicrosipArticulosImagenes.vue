<script setup>
import { ref } from 'vue'
import MicrosipArticulosService from '@/services/MicrosipArticulosService'
import env from '@/env'

const cacheBust = ref(Date.now())

// Misma base que usa el resto de la app para imagenes de articulo
// (env.articulosUrl), no la URL que arma el backend con APP_URL.
// Sanitiza igual que el backend (nombreArchivo) para que el nombre coincida.
function imgSrc(art) {
    const archivo = String(art.clave).trim().replace(/[^A-Za-z0-9._-]/g, '_')
    return env.articulosUrl + archivo + '.png?t=' + cacheBust.value
}

const termino = ref('')
const items = ref([])
const loading = ref(false)
const error = ref('')
const subiendo = ref(null)
const filtro = ref('todo') // todo | con | sin

const filtroOptions = [
    { value: 'todo', label: 'Todo' },
    { value: 'con', label: 'Con imagen' },
    { value: 'sin', label: 'Sin imagen' },
]

async function cargar() {
    loading.value = true
    error.value = ''
    cacheBust.value = Date.now()
    try {
        if (filtro.value === 'con') {
            const { data } = await MicrosipArticulosService.asignadas(termino.value.trim())
            items.value = data.data
            if (items.value.length === 0) error.value = 'No hay articulos con imagen.'
            return
        }

        if (!termino.value.trim()) {
            items.value = []
            error.value = 'Escribe un nombre para buscar.'
            return
        }
        const { data } = await MicrosipArticulosService.buscar({ search: termino.value.trim() })
        let lista = data.data
        if (filtro.value === 'sin') {
            lista = lista.filter(a => !a.tiene_imagen)
        }
        items.value = lista
        if (lista.length === 0) error.value = 'Sin resultados.'
    } catch (e) {
        error.value = e.response?.data?.message || 'No se pudieron cargar los articulos.'
    } finally {
        loading.value = false
    }
}

function cambiarFiltro(value) {
    filtro.value = value
    cargar()
}

const previewOpen = ref(false)
const previewUrl = ref('')
const previewClave = ref('')

function verPreview(art) {
    if (!art.tiene_imagen) return
    previewUrl.value = imgSrc(art)
    previewClave.value = art.clave
    previewOpen.value = true
}

const actualizando = ref(null)

async function actualizarUno(art) {
    actualizando.value = art.clave
    try {
        const { data } = await MicrosipArticulosService.actualizarNombres([art.clave])
        if (!data.ok) alert(data.message)
        await cargar()
    } catch (e) {
        alert(e.response?.data?.message || 'No se pudo actualizar el nombre')
    } finally {
        actualizando.value = null
    }
}

async function actualizarTodos() {
    const claves = items.value.map(a => a.clave)
    if (!claves.length) return
    actualizando.value = 'all'
    try {
        const { data } = await MicrosipArticulosService.actualizarNombres(claves)
        alert(data.message)
        await cargar()
    } catch (e) {
        alert(e.response?.data?.message || 'No se pudieron actualizar los nombres')
    } finally {
        actualizando.value = null
    }
}

function elegirArchivo(art) {
    const input = document.createElement('input')
    input.type = 'file'
    input.accept = 'image/png,image/jpeg,image/webp,image/*'
    input.onchange = e => {
        const file = e.target.files[0]
        if (!file) return
        const reader = new FileReader()
        reader.onload = ev => subir(art, ev.target.result)
        reader.readAsDataURL(file)
    }
    input.click()
}

async function subir(art, dataUrl) {
    subiendo.value = art.clave
    try {
        await MicrosipArticulosService.subirImagen(art.clave, dataUrl, art.nombre, art.precio)
        art.tiene_imagen = true
        cacheBust.value = Date.now()
    } catch (e) {
        alert(e.response?.data?.message || 'No se pudo subir la imagen')
    } finally {
        subiendo.value = null
    }
}

async function quitar(art) {
    if (!confirm(`Quitar la imagen de ${art.clave}?`)) return
    subiendo.value = art.clave
    try {
        await MicrosipArticulosService.eliminarImagen(art.clave)
        art.tiene_imagen = false
        art.imagen_url = null
        if (filtro.value === 'con') {
            items.value = items.value.filter(a => a.clave !== art.clave)
        }
    } finally {
        subiendo.value = null
    }
}

const webDialog = ref(false)
const webArt = ref(null)
const webPaso = ref('elegir')
const webResultados = ref([])
const webBuscando = ref(false)
const webError = ref('')

function abrirBuscarWeb(art) {
    webArt.value = art
    webPaso.value = 'elegir'
    webResultados.value = []
    webError.value = ''
    webDialog.value = true
}

async function buscarWeb(porQue) {
    const query = porQue === 'sku' ? webArt.value.clave : webArt.value.nombre
    webBuscando.value = true
    webError.value = ''
    webResultados.value = []
    webPaso.value = 'resultados'
    try {
        const { data } = await MicrosipArticulosService.buscarImagenesWeb(query)
        webResultados.value = data.data
        if (webResultados.value.length === 0) webError.value = 'Sin imagenes para esa busqueda.'
    } catch (e) {
        webError.value = e.response?.data?.message || 'No se pudo buscar imagenes.'
    } finally {
        webBuscando.value = false
    }
}

async function asignarUrl(url) {
    const art = webArt.value
    webBuscando.value = true
    try {
        await MicrosipArticulosService.asignarDesdeUrl(art.clave, url, art.nombre, art.precio)
        art.tiene_imagen = true
        cacheBust.value = Date.now()
        webDialog.value = false
    } catch (e) {
        webError.value = e.response?.data?.message || 'No se pudo asignar la imagen.'
    } finally {
        webBuscando.value = false
    }
}
</script>

<template>
    <div class="ms-art">
        <div class="ms-art__head">
            <h2>Imagenes de articulos</h2>
            <p>Busca un articulo de Microsip y asignale una imagen. El bot la enviara cuando muestre ese articulo.</p>
        </div>

        <div class="ms-art__buscar">
            <v-text-field
                v-model="termino"
                :label="filtro === 'con' ? 'Filtrar por clave (opcional)' : 'Buscar artículo (usa % para ver todos)'"
                density="compact"
                variant="outlined"
                hide-details
                style="max-width: 360px"
                @keyup.enter="cargar"
            />
            <v-btn color="primary" variant="flat" :loading="loading" @click="cargar">Buscar</v-btn>
            <v-btn-toggle :model-value="filtro" density="compact" mandatory variant="outlined" divided>
                <v-btn v-for="o in filtroOptions" :key="o.value" :value="o.value" size="small" @click="cambiarFiltro(o.value)">
                    {{ o.label }}
                </v-btn>
            </v-btn-toggle>
            <v-btn
                v-if="items.length"
                color="amber-darken-2"
                variant="flat"
                prepend-icon="mdi-tag-multiple"
                :loading="actualizando === 'all'"
                @click="actualizarTodos"
            >
                Actualizar nombres
            </v-btn>
        </div>

        <v-alert v-if="error" type="info" variant="tonal" density="compact" class="mb-3">{{ error }}</v-alert>

        <v-table density="comfortable">
            <thead>
                <tr>
                    <th>Imagen</th>
                    <th>Clave</th>
                    <th>Nombre</th>
                    <th>Precio</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="art in items" :key="art.clave">
                    <td>
                        <v-img
                            v-if="art.tiene_imagen"
                            :src="imgSrc(art)"
                            width="56"
                            height="56"
                            cover
                            class="ms-art__thumb"
                            style="cursor: zoom-in"
                            @click="verPreview(art)"
                        />
                        <div v-else class="ms-art__sinimg">sin imagen</div>
                    </td>
                    <td>{{ art.clave }}</td>
                    <td>{{ art.nombre }}</td>
                    <td>${{ Number(art.precio).toFixed(2) }}</td>
                    <td class="ms-art__acciones">
                        <v-btn size="small" variant="flat" color="indigo" prepend-icon="mdi-image-plus" :loading="subiendo === art.clave" @click="elegirArchivo(art)">
                            {{ art.tiene_imagen ? 'Cambiar' : 'Subir' }}
                        </v-btn>
                        <v-btn size="small" variant="flat" color="teal" prepend-icon="mdi-image-search" @click="abrirBuscarWeb(art)">
                            Buscar web
                        </v-btn>
                        <v-btn size="small" variant="flat" color="amber-darken-2" icon="mdi-tag-text-outline" title="Actualizar nombre y precio desde Microsip" :loading="actualizando === art.clave" @click="actualizarUno(art)" />
                        <v-btn v-if="art.tiene_imagen" size="small" variant="tonal" color="red" icon="mdi-delete" title="Quitar imagen" :loading="subiendo === art.clave" @click="quitar(art)" />
                    </td>
                </tr>
                <tr v-if="items.length === 0 && !loading">
                    <td colspan="5" class="text-center">Busca un articulo para empezar.</td>
                </tr>
            </tbody>
        </v-table>

        <v-dialog v-model="previewOpen" max-width="520">
            <v-card>
                <v-card-title class="text-truncate">{{ previewClave }}</v-card-title>
                <v-card-text class="text-center">
                    <img :src="previewUrl" alt="preview" style="max-width:100%;max-height:60vh;border-radius:8px" />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="previewOpen = false">Cerrar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="webDialog" max-width="760">
            <v-card v-if="webArt">
                <v-card-title class="text-truncate">Buscar imagen — {{ webArt.nombre }}</v-card-title>
                <v-card-text>
                    <template v-if="webPaso === 'elegir'">
                        <p class="mb-3">¿Cómo quieres buscar la imagen?</p>
                        <div class="ms-art__opciones">
                            <v-btn color="primary" variant="flat" prepend-icon="mdi-barcode" @click="buscarWeb('sku')">Por clave (SKU)</v-btn>
                            <v-btn color="primary" variant="flat" prepend-icon="mdi-text-box-outline" @click="buscarWeb('nombre')">Por nombre</v-btn>
                        </div>
                        <p class="ms-art__nota">SKU: {{ webArt.clave }} · Nombre: {{ webArt.nombre }}</p>
                    </template>
                    <template v-else>
                        <v-btn size="small" variant="text" prepend-icon="mdi-arrow-left" class="mb-2" @click="webPaso = 'elegir'">Volver</v-btn>
                        <div v-if="webBuscando" class="ms-art__cargando">Buscando imagenes…</div>
                        <v-alert v-else-if="webError" type="info" variant="tonal" density="compact">{{ webError }}</v-alert>
                        <div v-else class="ms-art__grid">
                            <div v-for="(img, i) in webResultados" :key="i" class="ms-art__cand" :title="img.titulo" @click="asignarUrl(img.url)">
                                <img :src="img.thumbnail" :alt="img.titulo" loading="lazy" />
                            </div>
                        </div>
                        <p class="ms-art__nota">Da clic en una imagen para asignarla al articulo.</p>
                    </template>
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="webDialog = false">Cerrar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.ms-art { padding: 16px; }
.ms-art__head h2 { font-weight: 800; }
.ms-art__head p { color: #64748b; font-size: 13px; margin-bottom: 14px; }
.ms-art__buscar { display: flex; gap: 10px; align-items: center; margin-bottom: 14px; }
.ms-art__thumb { border-radius: 8px; border: 1px solid #e2e8f0; }
.ms-art__sinimg { width: 56px; height: 56px; border-radius: 8px; border: 1px dashed #cbd5e1; color: #94a3b8; font-size: 10px; display: flex; align-items: center; justify-content: center; text-align: center; }
.ms-art__acciones { white-space: nowrap; display: flex; gap: 6px; align-items: center; }
.ms-art__opciones { display: flex; gap: 12px; flex-wrap: wrap; }
.ms-art__nota { color: #64748b; font-size: 12px; margin-top: 12px; }
.ms-art__cargando { color: #64748b; padding: 24px; text-align: center; }
.ms-art__grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
.ms-art__cand { border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; cursor: pointer; aspect-ratio: 1; background: #f8fafc; }
.ms-art__cand:hover { border-color: #128b7e; box-shadow: 0 0 0 2px rgba(18,139,126,.25); }
.ms-art__cand img { width: 100%; height: 100%; object-fit: contain; display: block; }
</style>

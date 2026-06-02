<template>
    <v-autocomplete
        :model-value="modelValue"
        :items="items"
        :loading="loading"
        :label="label"
        :prepend-inner-icon="icon"
        item-title="label"
        item-value="ARTICULO_ID"
        :no-filter="true"
        :hint="hint"
        persistent-hint
        clearable
        density="comfortable"
        variant="outlined"
        rounded="lg"
        no-data-text="Escribe para buscar un artículo…"
        @update:search="onSearch"
        @update:model-value="onSelect"
    />
</template>

<script setup>
import { ref, watch } from 'vue'
import ArticulosService from '@/services/Carrito/ArticulosService'

const props = defineProps({
    modelValue: { default: null },
    label: { type: String, default: 'Artículo' },
    icon: { type: String, default: 'mdi-package-variant' },
    hint: { type: String, default: '' },
    // Etiqueta guardada del valor preseleccionado (nombre del articulo), para
    // mostrarla al recargar sin tener que resolver el nombre por id.
    displayLabel: { type: String, default: '' },
})
const emit = defineEmits(['update:modelValue', 'update:label'])

const items = ref([])
const loading = ref(false)
let timer = null

// Siembra un item para el valor preseleccionado: usa la etiqueta guardada
// (displayLabel) si existe, o el id como respaldo hasta que se busque.
function seedSelected() {
    const id = props.modelValue
    if (id === null || id === undefined || id === '') return
    const existente = items.value.find(i => i.ARTICULO_ID === id)
    if (existente) {
        // Si la etiqueta guardada llega despues de sembrar el id, actualizarla.
        if (props.displayLabel && existente.label !== props.displayLabel) {
            existente.label = props.displayLabel
        }
        return
    }
    items.value = [{ ARTICULO_ID: id, label: props.displayLabel || `ID ${id}` }, ...items.value]
}
watch(() => [props.modelValue, props.displayLabel], seedSelected, { immediate: true })

function onSelect(id) {
    emit('update:modelValue', id)
    const found = items.value.find(i => i.ARTICULO_ID === id)
    emit('update:label', found?.label ?? '')
}

function onSearch(term) {
    const q = (term || '').trim()
    clearTimeout(timer)
    if (q.length < 2) return
    timer = setTimeout(() => buscar(q), 350)
}

async function buscar(q) {
    try {
        loading.value = true
        const { data } = await ArticulosService.buscarArticulos({ buscar: q, buscarPor: 'Nombre' })
        const list = (data?.dataset || [])
            .filter(a => a.ARTICULO_ID !== null && a.ARTICULO_ID !== undefined)
            .map(a => ({
                ARTICULO_ID: a.ARTICULO_ID,
                label: a.NOMBRE || `Articulo ${a.ARTICULO_ID}`,
            }))
        // Conservar el preseleccionado si la busqueda no lo trajo.
        const sel = items.value.find(
            i => i.ARTICULO_ID === props.modelValue && !list.some(l => l.ARTICULO_ID === i.ARTICULO_ID),
        )
        items.value = sel ? [sel, ...list] : list
    } catch (e) {
        // Silencioso: el usuario puede reintentar escribiendo otro termino.
        console.warn('MicrosipArticuloSelect buscar fallo:', e?.message)
    } finally {
        loading.value = false
    }
}
</script>

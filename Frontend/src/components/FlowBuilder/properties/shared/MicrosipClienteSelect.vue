<template>
    <v-autocomplete
        :model-value="modelValue"
        :items="items"
        :loading="loading"
        :label="label"
        :prepend-inner-icon="icon"
        item-title="label"
        item-value="clienteId"
        :no-filter="true"
        :hint="hint"
        persistent-hint
        clearable
        density="comfortable"
        variant="outlined"
        rounded="lg"
        no-data-text="Escribe la clave del cliente para buscar…"
        @update:search="onSearch"
        @update:model-value="onSelect"
    />
</template>

<script setup>
import { ref, watch, onMounted } from 'vue'
import axios from 'axios'

const props = defineProps({
    modelValue: { default: null },
    label: { type: String, default: 'Cliente' },
    icon: { type: String, default: 'mdi-account' },
    hint: { type: String, default: 'Busca por clave del cliente (codigo Microsip).' },
    displayLabel: { type: String, default: '' },
})
const emit = defineEmits(['update:modelValue', 'update:label', 'update:selected'])

const items = ref([])
const loading = ref(false)
let timer = null

// Siembra un item para el valor preseleccionado usando la etiqueta guardada
// (displayLabel). Sin esto, al recargar la vista el v-autocomplete mostraria
// el id "pelado" hasta que el usuario buscara.
function seedSelected() {
    const id = props.modelValue
    if (id === null || id === undefined || id === '') return
    const existente = items.value.find(i => i.clienteId === id)
    if (existente) {
        if (props.displayLabel && existente.label !== props.displayLabel) {
            existente.label = props.displayLabel
        }
        return
    }
    items.value = [{ clienteId: id, label: props.displayLabel || `ID ${id}` }, ...items.value]
}
watch(() => [props.modelValue, props.displayLabel], seedSelected, { immediate: true })

// Carga inicial sin filtro: trae primeros N clientes para que el dropdown no
// quede vacio al abrirlo (UX de "ver algunos + escribir para filtrar").
async function loadInicial() {
    try {
        loading.value = true
        const { data } = await axios.post('/microsip/clientes', { pageSize: 200 })
        const list = (data?.dataset?.data || []).map(mapItem)
        mergeItems(list)
    } catch (e) {
        console.warn('MicrosipClienteSelect load inicial fallo:', e?.message)
    } finally {
        loading.value = false
    }
}
onMounted(loadInicial)

function mapItem(c) {
    return {
        clienteId: c.clienteId,
        label: c.nombre || `Cliente ${c.clienteId}`,
        vendedorId: c.vendedorId ?? null,
        raw: c,
    }
}

// Mantiene el item preseleccionado al refrescar la lista (si la busqueda no lo
// trae) para que el v-autocomplete pueda seguir mostrando su label.
function mergeItems(list) {
    const sel = items.value.find(
        i => i.clienteId === props.modelValue && !list.some(l => l.clienteId === i.clienteId),
    )
    items.value = sel ? [sel, ...list] : list
}

function onSelect(id) {
    emit('update:modelValue', id)
    const found = items.value.find(i => i.clienteId === id)
    emit('update:label', found?.label ?? '')
    emit('update:selected', found?.raw ?? null)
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
        const { data } = await axios.post('/microsip/clientes', { clave: q, pageSize: 200 })
        const list = (data?.dataset?.data || []).map(mapItem)
        mergeItems(list)
    } catch (e) {
        console.warn('MicrosipClienteSelect buscar fallo:', e?.message)
    } finally {
        loading.value = false
    }
}
</script>

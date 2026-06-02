<template>
    <div>
        <v-textarea
            :model-value="payload.wait_message || ''"
            label="Mensaje mientras busca (opcional)"
            placeholder="Ej: Un momento, estoy buscando..."
            rows="2"
            auto-grow
            density="compact"
            variant="outlined"
            hint="Se envía antes de mostrar los resultados. Déjalo vacío para omitirlo."
            persistent-hint
            class="mb-3"
            @update:model-value="update('wait_message', $event)"
        />
        <v-text-field :model-value="payload.placeholder || 'Escribe el nombre o codigo'" label="Placeholder" density="compact" variant="outlined" @update:model-value="update('placeholder', $event)" />
        <v-combobox
            :model-value="payload.term_from || ''"
            :items="termOptions"
            label="Tomar termino de (opcional)"
            hint="De donde sale el termino ya extraido (ej. context.producto). Vacio = preguntar al cliente."
            persistent-hint
            density="compact"
            variant="outlined"
            clearable
            @update:model-value="update('term_from', $event || '')"
        />
        <v-text-field :model-value="payload.max_results || 10" type="number" min="1" max="10" label="Maximo de resultados" density="compact" variant="outlined" @update:model-value="updateNumber('max_results', $event)" />
        <MicrosipResourceSelect
            :model-value="payload.almacen_id || 'consolidado'"
            endpoint="/microsip/almacenes"
            label="Almacen"
            icon="mdi-warehouse"
            item-title="nombre"
            item-value="almacenId"
            :extra-options="[{ almacenId: 'consolidado', nombre: 'Consolidado' }]"
            @update:model-value="update('almacen_id', $event)"
        />
        <MicrosipResourceSelect
            :model-value="payload.sucursal_id || null"
            endpoint="/microsip/sucursales"
            label="Sucursal (para precio)"
            icon="mdi-store"
            item-title="nombre"
            item-value="sucursalId"
            @update:model-value="update('sucursal_id', $event)"
        />
        <v-select :model-value="payload.precio_modo || 'auto'" :items="precioOptions" item-title="label" item-value="value" label="Precio" density="compact" variant="outlined" hint="'Solo con precio' requiere cliente identificado" persistent-hint @update:model-value="update('precio_modo', $event)" />
        <v-select :model-value="payload.existencia_modo || 'todas'" :items="existenciaOptions" item-title="label" item-value="value" label="Existencia" density="compact" variant="outlined" @update:model-value="update('existencia_modo', $event)" />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import MicrosipResourceSelect from '../shared/MicrosipResourceSelect.vue'
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const store = useFlowBuilderStore()

// Sugerencias: variables comunes + las que realmente producen los nodos del
// flujo (Recolectar con IA, Clasificar, Esperar respuesta...).
const termOptions = computed(() => {
    const set = new Set(['context.last_input', 'context.producto', 'context.busqueda'])
    for (const n of store.nodes || []) {
        const p = n?.data?.payload || {}
        if (Array.isArray(p.extract_fields)) {
            p.extract_fields.forEach(f => f && set.add('context.' + String(f).trim()))
        }
        if (p.variable_name) {
            set.add('context.' + String(p.variable_name).trim())
        }
    }
    return [...set]
})
const precioOptions = [
    { value: 'auto', label: 'Automatico (con precio si hay cliente)' },
    { value: 'con', label: 'Solo con precio' },
    { value: 'sin', label: 'Sin precio (catalogo)' },
]
const existenciaOptions = [
    { value: 'todas', label: 'Todas' },
    { value: 'con', label: 'Solo con existencia' },
    { value: 'sin', label: 'Solo sin existencia' },
    { value: 'no_calcular', label: 'No calcular (mas rapido)' },
]
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
function updateNumber(field, value) {
    const parsed = Number.parseInt(value, 10)
    update(field, Number.isNaN(parsed) ? null : parsed)
}
</script>

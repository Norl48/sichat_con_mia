<template>
    <div>
        <MicrosipResourceSelect
            :model-value="payload.almacen_id || 'consolidado'"
            endpoint="/microsip/almacenes"
            label="Almacen"
            icon="mdi-warehouse"
            item-title="nombre"
            item-value="almacenId"
            :extra-options="[{ almacenId: 'consolidado', nombre: 'Consolidado (todos los almacenes)' }]"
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
        <v-checkbox :model-value="payload.mostrar_impuestos !== false" label="Mostrar precio con impuestos incluidos" density="compact" hide-details @update:model-value="update('mostrar_impuestos', $event)" />
        <v-select :model-value="payload.drill_down_mode || 'auto'" :items="drillDownOptions" item-title="label" item-value="value" label="Profundidad del catalogo" density="compact" variant="outlined" @update:model-value="update('drill_down_mode', $event)" />
        <v-text-field :model-value="payload.page_size || 10" type="number" min="3" max="10" label="Items por pagina" density="compact" variant="outlined" @update:model-value="updateNumber('page_size', $event)" />
        <v-textarea :model-value="payload.intro_text || 'Que necesitas? Te muestro el catalogo:'" label="Texto de bienvenida" rows="2" density="compact" variant="outlined" auto-grow @update:model-value="update('intro_text', $event)" />
    </div>
</template>

<script setup>
import MicrosipResourceSelect from '../shared/MicrosipResourceSelect.vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const drillDownOptions = [
    { value: 'auto', label: 'Automatico' },
    { value: 'grupo_linea', label: 'Grupo y linea' },
    { value: 'linea', label: 'Solo linea' },
    { value: 'flat', label: 'Listado directo' },
]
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

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}

function updateNumber(field, value) {
    const parsed = Number.parseInt(value, 10)
    update(field, Number.isNaN(parsed) ? null : parsed)
}
</script>

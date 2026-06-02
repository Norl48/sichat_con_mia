<template>
    <div>
        <MicrosipResourceSelect :model-value="payload.almacen_id || 'consolidado'" endpoint="/microsip/almacenes" label="Almacen" icon="mdi-warehouse" item-title="nombre" item-value="almacenId" :extra-options="[{ almacenId: 'consolidado', nombre: 'Consolidado' }]" @update:model-value="update('almacen_id', $event)" />
        <v-select :model-value="payload.accion_sin_stock || 'avisar'" :items="stockOptions" item-title="label" item-value="value" label="Accion sin stock" density="compact" variant="outlined" @update:model-value="update('accion_sin_stock', $event)" />
    </div>
</template>

<script setup>
import MicrosipResourceSelect from '../shared/MicrosipResourceSelect.vue'
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
const stockOptions = [{ value: 'avisar', label: 'Avisar al cliente' }, { value: 'alternativas', label: 'Buscar alternativas' }, { value: 'continuar', label: 'Continuar' }]
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

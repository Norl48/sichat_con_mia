<template>
    <div>
        <MicrosipResourceSelect :model-value="payload.almacen_id || ''" endpoint="/microsip/almacenes" label="Almacen" icon="mdi-warehouse" item-title="nombre" item-value="almacen_id" @update:model-value="update('almacen_id', $event)" />
        <v-select :model-value="payload.tipo_remision || 'normal'" :items="typeOptions" item-title="label" item-value="value" label="Tipo de remision" density="compact" variant="outlined" @update:model-value="update('tipo_remision', $event)" />
        <v-checkbox :model-value="payload.confirmar !== false" label="Confirmar antes de crear" density="compact" hide-details @update:model-value="update('confirmar', $event)" />
        <v-textarea :model-value="payload.success_text || 'Remision creada correctamente.'" label="Mensaje de exito" rows="2" density="compact" variant="outlined" @update:model-value="update('success_text', $event)" />
        <v-textarea :model-value="payload.error_text || 'No se pudo crear la remision.'" label="Mensaje de error" rows="2" density="compact" variant="outlined" @update:model-value="update('error_text', $event)" />
    </div>
</template>

<script setup>
import MicrosipResourceSelect from '../shared/MicrosipResourceSelect.vue'
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
const typeOptions = [{ value: 'normal', label: 'Normal' }, { value: 'consignacion', label: 'Consignacion' }]
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

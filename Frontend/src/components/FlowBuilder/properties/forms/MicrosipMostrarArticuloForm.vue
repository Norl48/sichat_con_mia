<template>
    <div>
        <v-checkbox :model-value="payload.mostrar_precio !== false" label="Mostrar precio" density="compact" hide-details @update:model-value="update('mostrar_precio', $event)" />
        <v-checkbox :model-value="payload.mostrar_stock !== false" label="Mostrar stock" density="compact" hide-details @update:model-value="update('mostrar_stock', $event)" />
        <v-checkbox :model-value="payload.mostrar_imagen !== false" label="Mostrar imagen" density="compact" hide-details @update:model-value="update('mostrar_imagen', $event)" />
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

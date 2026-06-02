<template>
    <div>
        <v-textarea :model-value="payload.intro_text || 'Este es tu carrito:'" label="Texto inicial" rows="2" density="compact" variant="outlined" @update:model-value="update('intro_text', $event)" />
        <v-checkbox :model-value="payload.mostrar_totales !== false" label="Mostrar totales" density="compact" hide-details @update:model-value="update('mostrar_totales', $event)" />
        <v-checkbox :model-value="payload.agrupar_partidas !== false" label="Agrupar partidas iguales" density="compact" hide-details @update:model-value="update('agrupar_partidas', $event)" />
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

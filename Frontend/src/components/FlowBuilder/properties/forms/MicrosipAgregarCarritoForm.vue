<template>
    <div>
        <v-text-field :model-value="payload.cantidad_from || 'context.cantidad'" label="Cantidad desde" density="compact" variant="outlined" @update:model-value="update('cantidad_from', $event)" />
        <v-checkbox :model-value="payload.confirmar !== false" label="Confirmar antes de agregar" density="compact" hide-details @update:model-value="update('confirmar', $event)" />
        <v-textarea :model-value="payload.success_text || 'Articulo agregado al carrito.'" label="Mensaje de exito" rows="2" density="compact" variant="outlined" @update:model-value="update('success_text', $event)" />
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

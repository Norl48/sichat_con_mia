<template>
    <div>
        <v-text-field :model-value="payload.intro_text || 'Que quieres quitar del carrito?'" label="Mensaje con la lista" density="compact" variant="outlined" @update:model-value="update('intro_text', $event)" />
        <v-text-field :model-value="payload.empty_text || 'Tu carrito ya esta vacio.'" label="Mensaje si el carrito esta vacio" density="compact" variant="outlined" @update:model-value="update('empty_text', $event)" />
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

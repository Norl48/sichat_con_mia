<template>
    <div>
        <v-text-field :model-value="payload.success_text || 'Listo, vacie tu carrito.'" label="Mensaje al vaciar" density="compact" variant="outlined" @update:model-value="update('success_text', $event)" />
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

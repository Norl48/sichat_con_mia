<template>
    <v-textarea
        :model-value="payload.text || ''"
        label="Mensaje de despedida"
        rows="3"
        variant="outlined"
        density="compact"
        auto-grow
        @update:model-value="update('text', $event)"
    />
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}
</script>

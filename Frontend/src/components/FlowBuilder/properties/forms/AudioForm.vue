<template>
    <v-text-field
        :model-value="payload.media_url || ''"
        label="URL de audio"
        prepend-inner-icon="mdi-link"
        density="compact"
        variant="outlined"
        @update:model-value="update('media_url', $event)"
    />
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}
</script>

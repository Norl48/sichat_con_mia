<template>
    <div>
        <v-text-field :model-value="payload.media_url || ''" :label="urlLabel" prepend-inner-icon="mdi-link" density="compact" variant="outlined" @update:model-value="update('media_url', $event)" />
        <v-text-field v-if="nodeType === 'document'" :model-value="payload.filename || ''" label="Nombre de archivo" density="compact" variant="outlined" @update:model-value="update('filename', $event)" />
        <v-textarea :model-value="payload.caption || ''" label="Caption" rows="3" variant="outlined" density="compact" auto-grow @update:model-value="update('caption', $event)" />
        <v-img v-if="nodeType === 'image' && payload.media_url" :src="payload.media_url" max-height="160" cover class="media-preview mt-2" />
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    payload: { type: Object, default: () => ({}) },
    nodeType: { type: String, required: true },
})
const emit = defineEmits(['update:payload'])

const urlLabel = computed(() => ({
    image: 'URL de imagen',
    video: 'URL de video',
    document: 'URL de documento',
}[props.nodeType] || 'URL del archivo'))

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}
</script>

<style scoped>
.media-preview {
    border-radius: 6px;
    border: 1px solid #e5e7eb;
}
</style>

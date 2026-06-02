<template>
    <div>
        <v-textarea :model-value="payload.prompt || ''" label="Prompt para IA" rows="5" variant="outlined" density="compact" auto-grow @update:model-value="update('prompt', $event)" />
        <v-select :model-value="payload.tone || 'neutral'" :items="toneOptions" item-title="label" item-value="value" label="Tono" density="compact" variant="outlined" @update:model-value="update('tone', $event)" />
        <v-slider :model-value="payload.temperature ?? 0.7" label="Temperatura" min="0" max="1" step="0.1" thumb-label @update:model-value="update('temperature', $event)" />
        <v-text-field :model-value="payload.fallback_text || ''" label="Mensaje si la IA falla" hint="Se envia y se sale por 'ai_error' si DeepSeek no responde" persistent-hint density="compact" variant="outlined" @update:model-value="update('fallback_text', $event)" />
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const toneOptions = [
    { value: 'neutral', label: 'Neutral' },
    { value: 'formal', label: 'Formal' },
    { value: 'friendly', label: 'Amigable' },
    { value: 'sales', label: 'Ventas' },
]

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}
</script>

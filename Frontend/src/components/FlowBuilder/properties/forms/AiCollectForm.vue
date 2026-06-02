<template>
    <div>
        <v-textarea :model-value="payload.prompt || ''" label="Prompt de recoleccion" rows="5" variant="outlined" density="compact" auto-grow @update:model-value="update('prompt', $event)" />
        <v-text-field :model-value="fieldsText" label="Campos a extraer (CSV)" density="compact" variant="outlined" @update:model-value="updateFields" />
        <v-text-field :model-value="payload.variable_name || ''" label="Variable donde guardar" density="compact" variant="outlined" @update:model-value="update('variable_name', $event)" />
        <v-text-field :model-value="payload.fallback_text || ''" label="Mensaje si la IA falla" hint="Se envia y se sale por 'ai_error' si DeepSeek no responde" persistent-hint density="compact" variant="outlined" @update:model-value="update('fallback_text', $event)" />
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const fieldsText = computed(() => Array.isArray(props.payload.extract_fields) ? props.payload.extract_fields.join(', ') : (props.payload.extract_fields || ''))

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}

function updateFields(value) {
    update('extract_fields', value.split(',').map(item => item.trim()).filter(Boolean))
}
</script>

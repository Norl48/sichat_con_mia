<template>
    <div>
        <v-textarea :model-value="payload.prompt || ''" label="Prompt de clasificacion" rows="5" variant="outlined" density="compact" auto-grow @update:model-value="update('prompt', $event)" />
        <v-text-field :model-value="categoriesText" label="Categorias (CSV)" density="compact" variant="outlined" @update:model-value="updateCategories" />
        <v-text-field :model-value="payload.variable_name || ''" label="Variable donde guardar" density="compact" variant="outlined" @update:model-value="update('variable_name', $event)" />
        <v-text-field :model-value="payload.fallback_text || ''" label="Mensaje si la IA falla" hint="Se envia y se sale por 'ai_error' si DeepSeek no responde" persistent-hint density="compact" variant="outlined" @update:model-value="update('fallback_text', $event)" />
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const categoriesText = computed(() => Array.isArray(props.payload.categories) ? props.payload.categories.join(', ') : (props.payload.categories || ''))

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}

function updateCategories(value) {
    update('categories', value.split(',').map(item => item.trim()).filter(Boolean))
}
</script>

<template>
    <div>
        <v-alert type="warning" variant="tonal" density="compact" class="mb-2">
            Editor avanzado: este tipo de nodo aun no tiene formulario visual.
        </v-alert>
        <div class="text-caption text-grey mb-1">Payload (JSON)</div>
        <v-textarea
            v-model="text"
            :error-messages="error ? [error] : []"
            rows="12"
            variant="outlined"
            density="compact"
            class="json-textarea"
            @input="onInput"
        />
    </div>
</template>

<script setup>
import { ref, watch } from 'vue'

const props = defineProps({
    payload: { type: Object, default: () => ({}) },
    nodeType: { type: String, required: true },
})
const emit = defineEmits(['update:payload'])

const text = ref(JSON.stringify(props.payload ?? {}, null, 2))
const error = ref(null)

watch(
    () => props.payload,
    value => {
        const nextText = JSON.stringify(value ?? {}, null, 2)
        if (nextText !== text.value) text.value = nextText
    }
)

function onInput() {
    try {
        emit('update:payload', JSON.parse(text.value || '{}'))
        error.value = null
    } catch (e) {
        error.value = 'JSON invalido: ' + e.message
    }
}
</script>

<style scoped>
.json-textarea :deep(textarea) {
    font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
    font-size: 12px;
}
</style>

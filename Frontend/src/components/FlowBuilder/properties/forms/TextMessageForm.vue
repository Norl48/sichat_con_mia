<template>
    <div>
        <v-textarea
            :model-value="payload.text || ''"
            :label="textLabel"
            :placeholder="textPlaceholder"
            rows="5"
            variant="outlined"
            density="compact"
            auto-grow
            @update:model-value="update('text', $event)"
        />
        <VariableHelper @insert="insertVariable" />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import VariableHelper from '../shared/VariableHelper.vue'

const props = defineProps({
    payload: { type: Object, default: () => ({}) },
    nodeType: { type: String, required: true },
})
const emit = defineEmits(['update:payload'])

const textLabel = computed(() => ({
    message: 'Mensaje a enviar',
    cancel_process: 'Mensaje de cancelacion',
    handoff_human: 'Mensaje antes de transferir',
    location_request: 'Texto al solicitar ubicacion',
}[props.nodeType] || 'Texto'))

const textPlaceholder = computed(() => ({
    message: 'Hola {{context.nombre_cliente}}, en que te ayudo?',
    cancel_process: 'Tu proceso fue cancelado. Escribe "hola" para volver a empezar.',
    handoff_human: 'Un momento, te conecto con un asesor humano.',
    location_request: 'Comparte tu ubicacion para enviarte la direccion.',
}[props.nodeType] || ''))

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}

function insertVariable(code) {
    update('text', (props.payload.text || '') + code)
}
</script>

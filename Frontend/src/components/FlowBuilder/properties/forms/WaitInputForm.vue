<template>
    <div>
        <v-textarea :model-value="payload.text || ''" label="Mensaje antes de esperar" rows="4" variant="outlined" density="compact" auto-grow @update:model-value="update('text', $event)" />
        <VariableHelper @insert="insertVariable" />
        <v-text-field :model-value="payload.variable_name || 'respuesta'" label="Variable donde guardar" density="compact" variant="outlined" class="mt-3" @update:model-value="update('variable_name', $event)" />
        <v-text-field :model-value="payload.timeout_minutes || 0" type="number" min="0" label="Timeout en minutos" density="compact" variant="outlined" hint="0 significa sin timeout" persistent-hint @update:model-value="updateNumber('timeout_minutes', $event)" />
    </div>
</template>

<script setup>
import VariableHelper from '../shared/VariableHelper.vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}

function updateNumber(field, value) {
    update(field, Number.parseInt(value, 10) || 0)
}

function insertVariable(code) {
    update('text', (props.payload.text || '') + code)
}
</script>

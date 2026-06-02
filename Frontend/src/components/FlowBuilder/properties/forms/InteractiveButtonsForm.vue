<template>
    <div>
        <v-text-field :model-value="payload.header || ''" label="Header opcional" density="compact" variant="outlined" @update:model-value="update('header', $event)" />
        <v-textarea :model-value="payload.text || payload.body || ''" label="Cuerpo del mensaje" rows="4" variant="outlined" density="compact" auto-grow @update:model-value="updateText" />
        <v-text-field :model-value="payload.footer || ''" label="Footer opcional" density="compact" variant="outlined" @update:model-value="update('footer', $event)" />
        <ButtonsRepeater :model-value="buttons" @update:model-value="update('buttons', $event)" />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import ButtonsRepeater from '../shared/ButtonsRepeater.vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const buttons = computed(() => props.payload.buttons?.length ? props.payload.buttons : [{ id: 'btn_1', title: 'Opcion 1' }])

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}

function updateText(value) {
    emit('update:payload', { ...props.payload, text: value, body: value })
}
</script>

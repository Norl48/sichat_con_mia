<template>
    <div>
        <v-text-field :model-value="payload.header || ''" label="Header opcional" density="compact" variant="outlined" @update:model-value="update('header', $event)" />
        <v-textarea :model-value="payload.text || payload.body || ''" label="Cuerpo del mensaje" rows="4" variant="outlined" density="compact" auto-grow @update:model-value="updateText" />
        <v-text-field :model-value="payload.footer || ''" label="Footer opcional" density="compact" variant="outlined" @update:model-value="update('footer', $event)" />
        <v-text-field :model-value="payload.button || 'Ver opciones'" label="Texto del boton" density="compact" variant="outlined" maxlength="20" :counter="20" @update:model-value="update('button', $event)" />
        <ListSectionsRepeater :model-value="sections" @update:model-value="update('sections', $event)" />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import ListSectionsRepeater from '../shared/ListSectionsRepeater.vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const sections = computed(() => props.payload.sections?.length ? props.payload.sections : [{ title: 'Seccion', rows: [{ id: 'row_1', title: 'Opcion 1', description: '' }] }])

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}

function updateText(value) {
    emit('update:payload', { ...props.payload, text: value, body: value })
}
</script>

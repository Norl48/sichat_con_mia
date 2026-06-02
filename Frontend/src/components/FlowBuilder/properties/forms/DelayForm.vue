<template>
    <div>
        <v-text-field :model-value="payload.seconds || 60" type="number" min="1" suffix="segundos" label="Tiempo de espera" density="compact" variant="outlined" @update:model-value="updateSeconds" />
        <v-alert type="info" variant="tonal" density="compact">
            El motor debe estar ejecutandose por cron o worker para procesar esperas largas.
        </v-alert>
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

function updateSeconds(value) {
    emit('update:payload', { ...props.payload, seconds: Number.parseInt(value, 10) || 1 })
}
</script>

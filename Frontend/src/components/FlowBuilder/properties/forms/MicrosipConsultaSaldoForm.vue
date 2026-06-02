<template>
    <div>
        <v-text-field :model-value="payload.cliente_id_from || 'context.cliente_id'" label="Cliente ID desde" density="compact" variant="outlined" @update:model-value="update('cliente_id_from', $event)" />
        <v-checkbox :model-value="payload.incluir_vencido !== false" label="Incluir saldo vencido" density="compact" hide-details @update:model-value="update('incluir_vencido', $event)" />
        <v-checkbox :model-value="payload.incluir_documentos === true" label="Incluir documentos" density="compact" hide-details @update:model-value="update('incluir_documentos', $event)" />
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

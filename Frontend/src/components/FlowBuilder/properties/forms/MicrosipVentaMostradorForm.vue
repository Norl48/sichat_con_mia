<template>
    <div>
        <v-text-field :model-value="payload.caja_id || ''" label="Caja" density="compact" variant="outlined" @update:model-value="update('caja_id', $event)" />
        <v-text-field :model-value="payload.sucursal_id || ''" label="Sucursal" density="compact" variant="outlined" @update:model-value="update('sucursal_id', $event)" />
        <v-select :model-value="payload.tipo_pago || 'efectivo'" :items="paymentOptions" item-title="label" item-value="value" label="Tipo de pago" density="compact" variant="outlined" @update:model-value="update('tipo_pago', $event)" />
        <v-checkbox :model-value="payload.confirmar !== false" label="Confirmar antes de crear" density="compact" hide-details @update:model-value="update('confirmar', $event)" />
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
const paymentOptions = [{ value: 'efectivo', label: 'Efectivo' }, { value: 'tarjeta', label: 'Tarjeta' }, { value: 'transferencia', label: 'Transferencia' }, { value: 'credito', label: 'Credito' }]
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

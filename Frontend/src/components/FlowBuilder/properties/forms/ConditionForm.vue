<template>
    <div>
        <v-select :model-value="payload.left || '{{context.last_input}}'" :items="leftOptions" item-title="label" item-value="value" label="Que evaluar" density="compact" variant="outlined" @update:model-value="update('left', $event)" />
        <v-select :model-value="payload.operator || 'equals'" :items="operatorOptions" item-title="label" item-value="value" label="Operador" density="compact" variant="outlined" class="mt-2" @update:model-value="update('operator', $event)" />
        <v-text-field v-if="needsRightValue" :model-value="payload.right || ''" label="Valor a comparar" density="compact" variant="outlined" class="mt-2" @update:model-value="update('right', $event)" />
        <v-divider class="my-3" />
        <v-text-field :model-value="payload.yes_label || 'Si'" label="Etiqueta rama SI" prepend-inner-icon="mdi-check-circle" density="compact" variant="outlined" @update:model-value="update('yes_label', $event)" />
        <v-text-field :model-value="payload.no_label || 'No'" label="Etiqueta rama NO" prepend-inner-icon="mdi-close-circle" density="compact" variant="outlined" @update:model-value="update('no_label', $event)" />
        <v-alert type="info" variant="tonal" density="compact" class="mt-3">
            Las dos salidas usan los handles internos <code>yes</code> y <code>no</code>.
        </v-alert>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const leftOptions = [
    { value: '{{context.last_input}}', label: 'Ultimo input del usuario' },
    { value: '{{context.cliente_id}}', label: 'ID cliente Microsip' },
    { value: '{{context.nombre_cliente}}', label: 'Nombre del cliente' },
    { value: '{{context.articulo_id}}', label: 'ID articulo actual' },
    { value: '{{cart.total}}', label: 'Total del carrito' },
    { value: '{{cart.items_count}}', label: 'Cantidad de items' },
]

const operatorOptions = [
    { value: 'equals', label: 'Es igual a' },
    { value: 'not_equals', label: 'Es diferente a' },
    { value: 'contains', label: 'Contiene' },
    { value: 'not_contains', label: 'No contiene' },
    { value: 'starts_with', label: 'Empieza con' },
    { value: 'ends_with', label: 'Termina con' },
    { value: 'greater_than', label: 'Mayor que' },
    { value: 'less_than', label: 'Menor que' },
    { value: 'greater_or_equal', label: 'Mayor o igual que' },
    { value: 'less_or_equal', label: 'Menor o igual que' },
    { value: 'is_empty', label: 'Esta vacio' },
    { value: 'is_not_empty', label: 'No esta vacio' },
    { value: 'in_list', label: 'Esta en lista (CSV)' },
    { value: 'not_in_list', label: 'No esta en lista' },
    { value: 'regex_match', label: 'Coincide con regex' },
]

const needsRightValue = computed(() => !['is_empty', 'is_not_empty'].includes(props.payload.operator))

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}
</script>

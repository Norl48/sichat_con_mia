<template>
    <div>
        <v-text-field
            :model-value="payload.description || 'Pedido Sichat'"
            label="Descripción del cobro"
            prepend-inner-icon="mdi-text-short"
            placeholder="Pedido Sichat"
            density="compact"
            variant="outlined"
            @update:model-value="update('description', $event)"
        />
        <v-text-field
            :model-value="payload.pause_minutes || 30"
            label="Minutos a esperar pago"
            type="number"
            min="1"
            max="1440"
            prepend-inner-icon="mdi-timer-outline"
            density="compact"
            variant="outlined"
            class="mt-2"
            hint="Después de este tiempo sin webhook, el flujo seguirá por la rama de rechazado."
            persistent-hint
            @update:model-value="update('pause_minutes', Number($event) || 30)"
        />
        <v-divider class="my-3" />
        <v-text-field
            :model-value="payload.approved_label || 'approved'"
            label="Etiqueta rama PAGO APROBADO"
            prepend-inner-icon="mdi-check-circle"
            density="compact"
            variant="outlined"
            readonly
            hint="Esta etiqueta corresponde al handle interno 'approved'."
            persistent-hint
        />
        <v-text-field
            :model-value="payload.rejected_label || 'rejected'"
            label="Etiqueta rama PAGO RECHAZADO"
            prepend-inner-icon="mdi-close-circle"
            density="compact"
            variant="outlined"
            readonly
            class="mt-2"
            hint="Esta etiqueta corresponde al handle interno 'rejected'."
            persistent-hint
        />
        <v-alert type="info" variant="tonal" density="compact" class="mt-3">
            Este nodo cobra el total del carrito ({{ cartTotalToken }}) vía Mercado Pago.
            Tiene 2 salidas: <code>approved</code> y <code>rejected</code>.
            Conecta cada una a lo que debe pasar en cada caso.
        </v-alert>
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

// Texto literal del placeholder; va en una constante para no anidar {{ }}
// dentro de una interpolacion (rompe el compilador de plantillas de Vue).
const cartTotalToken = '{{cart.total}}'

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}
</script>

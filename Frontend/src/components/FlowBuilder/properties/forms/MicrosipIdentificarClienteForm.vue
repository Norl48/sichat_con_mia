<template>
    <div>
        <v-alert type="info" variant="tonal" density="compact" class="mb-3">
            Se busca al cliente por el telefono con el que escribe al bot. Si no
            hay coincidencia, se usa el cliente por defecto configurado aqui.
        </v-alert>

        <MicrosipClienteSelect
            :model-value="payload.cliente_default_id || null"
            :display-label="payload.cliente_default_label || ''"
            label="Cliente por defecto"
            icon="mdi-account"
            @update:model-value="update('cliente_default_id', $event)"
            @update:label="update('cliente_default_label', $event)"
            @update:selected="onClienteDefault"
        />
    </div>
</template>

<script setup>
import MicrosipClienteSelect from '../shared/MicrosipClienteSelect.vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])
function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }

// Al elegir el cliente por defecto guardamos tambien su vendedor (viene en la
// lista del connector); Crear pedido lo usa cuando no hay match por telefono.
function onClienteDefault(item) {
    emit('update:payload', {
        ...props.payload,
        cliente_default_id: item?.clienteId ?? props.payload.cliente_default_id ?? null,
        cliente_default_vendedor_id: item?.vendedorId ?? null,
        cliente_default_label: item?.nombre ?? props.payload.cliente_default_label ?? '',
    })
}
</script>

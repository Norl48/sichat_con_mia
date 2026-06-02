<template>
    <div>
        <MicrosipResourceSelect
            :model-value="payload.almacen_id || null"
            endpoint="/microsip/almacenes"
            label="Almacen de surtido"
            icon="mdi-warehouse"
            item-title="nombre"
            item-value="almacenId"
            @update:model-value="update('almacen_id', $event)"
        />
        <MicrosipResourceSelect
            :model-value="payload.sucursal_id || null"
            endpoint="/microsip/sucursales"
            label="Sucursal (afecta precios)"
            icon="mdi-store"
            item-title="nombre"
            item-value="sucursalId"
            @update:model-value="update('sucursal_id', $event)"
        />
        <MicrosipResourceSelect
            :model-value="payload.vendedor_id || null"
            endpoint="/microsip/vendedores"
            label="Vendedor por defecto (fallback)"
            icon="mdi-account-tie"
            item-title="nombre"
            item-value="vendedorId"
            @update:model-value="update('vendedor_id', $event)"
        />
        <div style="font-size:12px;color:#64748b;margin:-6px 0 8px">Se usa solo si el cliente no tiene vendedor asignado en Microsip.</div>
        <v-text-field :model-value="payload.folio_serie || 'PED'" label="Serie del folio" density="compact" variant="outlined" @update:model-value="update('folio_serie', $event)" />
        <v-text-field :model-value="payload.descripcion || 'Pedido desde Sichat'" label="Descripcion del documento" density="compact" variant="outlined" @update:model-value="update('descripcion', $event)" />
        <v-text-field :model-value="payload.orden_compra || ''" label="Orden de compra (opcional)" density="compact" variant="outlined" @update:model-value="update('orden_compra', $event)" />
        <v-checkbox :model-value="payload.confirmar !== false" label="Confirmar antes de crear" density="compact" hide-details @update:model-value="update('confirmar', $event)" />
        <v-textarea :model-value="payload.success_text || 'Pedido creado correctamente.'" label="Mensaje de exito (usa {folio})" rows="2" density="compact" variant="outlined" auto-grow @update:model-value="update('success_text', $event)" />
        <v-textarea :model-value="payload.error_text || 'No se pudo crear el pedido. Intenta mas tarde.'" label="Mensaje de error" rows="2" density="compact" variant="outlined" auto-grow @update:model-value="update('error_text', $event)" />
    </div>
</template>

<script setup>
import MicrosipResourceSelect from '../shared/MicrosipResourceSelect.vue'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
</script>

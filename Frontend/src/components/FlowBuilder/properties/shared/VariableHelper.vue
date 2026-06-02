<template>
    <div class="variable-helper mt-2">
        <div class="text-caption text-grey mb-1">{{ label }}</div>
        <div class="d-flex flex-wrap ga-1">
            <v-chip
                v-for="variable in variables"
                :key="variable.code"
                size="x-small"
                prepend-icon="mdi-variable"
                class="cursor-pointer"
                @click="$emit('insert', variable.code)"
            >
                {{ variable.label }}
            </v-chip>
        </div>
    </div>
</template>

<script setup>
defineProps({
    label: { type: String, default: 'Variables (click para insertar):' },
})
defineEmits(['insert'])

const variables = [
    { code: '{{context.last_input}}', label: 'Ultimo input' },
    { code: '{{context.nombre_cliente}}', label: 'Nombre' },
    { code: '{{context.cliente_id}}', label: 'ID cliente' },
    { code: '{{context.articulo_id}}', label: 'ID articulo' },
    { code: '{{cart.total}}', label: 'Total carrito' },
    { code: '{{cart.items_count}}', label: '# items' },
]
</script>

<style scoped>
.cursor-pointer {
    cursor: pointer;
}
</style>

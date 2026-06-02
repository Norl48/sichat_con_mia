<template>
    <div>
        <div class="d-flex align-center mb-2">
            <span class="text-body-2 font-weight-medium">Botones ({{ items.length }}/3)</span>
            <v-spacer />
            <v-btn size="x-small" variant="tonal" prepend-icon="mdi-plus" :disabled="items.length >= 3" @click="add">
                Agregar
            </v-btn>
        </div>

        <div v-for="(button, index) in items" :key="index" class="btn-row mb-2 pa-2">
            <div class="d-flex align-center mb-1">
                <span class="text-caption text-grey">Boton {{ index + 1 }}</span>
                <v-spacer />
                <v-btn icon="mdi-close" size="x-small" variant="text" color="error" :disabled="items.length <= 1" @click="remove(index)" />
            </div>
            <v-text-field
                :model-value="button.id"
                label="ID interno"
                density="compact"
                hide-details
                variant="outlined"
                placeholder="ej: opt_a"
                @update:model-value="update(index, 'id', $event)"
            />
            <v-text-field
                :model-value="button.title"
                label="Texto visible (max 20)"
                density="compact"
                hide-details
                variant="outlined"
                class="mt-2"
                :counter="20"
                maxlength="20"
                @update:model-value="update(index, 'title', $event)"
            />
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
})
const emit = defineEmits(['update:modelValue'])

const items = computed(() => props.modelValue || [])

function add() {
    if (items.value.length >= 3) return
    const number = items.value.length + 1
    emit('update:modelValue', [...items.value, { id: `btn_${number}`, title: `Opcion ${number}` }])
}

function remove(index) {
    if (items.value.length <= 1) return
    emit('update:modelValue', items.value.filter((_, itemIndex) => itemIndex !== index))
}

function update(index, field, value) {
    emit('update:modelValue', items.value.map((button, itemIndex) => (itemIndex === index ? { ...button, [field]: value } : button)))
}
</script>

<style scoped>
.btn-row {
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    background: #f9fafb;
}
</style>

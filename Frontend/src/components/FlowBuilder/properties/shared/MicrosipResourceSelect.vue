<template>
    <div>
        <v-select
            v-if="!fallbackMode"
            :model-value="modelValue"
            :items="options"
            :loading="loading"
            :label="label"
            :item-title="itemTitle"
            :item-value="itemValue"
            :prepend-inner-icon="icon"
            density="compact"
            variant="outlined"
            clearable
            @update:model-value="onSelect"
        />

        <v-text-field
            v-else
            :model-value="modelValue"
            :label="label + ' (manual)'"
            :prepend-inner-icon="icon"
            hint="No se pudieron cargar las opciones, escribe el ID manualmente"
            persistent-hint
            density="compact"
            variant="outlined"
            @update:model-value="$emit('update:modelValue', $event)"
        />

        <v-alert v-if="fallbackMode && errorMsg" type="error" variant="tonal" density="compact" class="mt-1">
            {{ errorMsg }}
        </v-alert>

        <v-btn v-if="fallbackMode" size="x-small" variant="text" prepend-icon="mdi-refresh" class="mt-1" @click="load">
            Reintentar
        </v-btn>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import axios from 'axios'

const props = defineProps({
    modelValue: { default: null },
    endpoint: { type: String, required: true },
    label: { type: String, required: true },
    icon: { type: String, default: 'mdi-database' },
    itemTitle: { type: String, default: 'nombre' },
    itemValue: { type: String, default: 'id' },
    extraOptions: { type: Array, default: () => [] },
})
const emit = defineEmits(['update:modelValue', 'update:selected'])

function onSelect(value) {
    emit('update:modelValue', value)
    const found = options.value.find(o => o?.[props.itemValue] === value)
    emit('update:selected', found ?? null)
}

const options = ref([])
const loading = ref(false)
const fallbackMode = ref(false)
const errorMsg = ref('')

async function load() {
    loading.value = true
    fallbackMode.value = false
    errorMsg.value = ''
    try {
        const { data } = await axios.post(props.endpoint, {})
        const list = data?.dataset?.data || data?.data || data || []
        options.value = [...props.extraOptions, ...list]
    } catch (e) {
        fallbackMode.value = true
        errorMsg.value = e.response?.data?.message || e.message || 'Error desconocido al consultar Microsip'
        console.warn(`MicrosipResourceSelect failed for ${props.endpoint}:`, errorMsg.value)
    } finally {
        loading.value = false
    }
}

onMounted(load)
</script>

<script setup>
import { ref, watch } from 'vue'
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore'

const store = useFlowBuilderStore()
defineEmits(['save', 'back', 'open-simulator', 'open-ai-iterate'])

const flowName = ref('')

watch(
    () => store.currentFlow?.name,
    value => {
        if (value) flowName.value = value
    },
    { immediate: true }
)

function commitName() {
    if (store.currentFlow && flowName.value && flowName.value !== store.currentFlow.name) {
        store.updateFlowMeta({ name: flowName.value })
    }
}
</script>

<template>
    <div class="flow-toolbar">
        <v-btn icon="mdi-arrow-left" variant="text" @click="$emit('back')" />

        <v-text-field
            v-if="store.currentFlow"
            v-model="flowName"
            variant="plain"
            hide-details
            density="compact"
            class="flow-name-input"
            @blur="commitName"
        />

        <v-chip
            v-if="store.currentFlow"
            :color="store.currentFlow.is_active ? 'success' : 'grey'"
            size="small"
            variant="tonal"
        >
            {{ store.currentFlow.is_active ? 'Activo' : 'Inactivo' }}
        </v-chip>

        <v-spacer />
        <span v-if="store.isDirty" class="dirty-label">Cambios sin guardar</span>
        <v-btn variant="tonal" color="success" prepend-icon="mdi-play-circle" @click="$emit('open-simulator')">
            Probar flujo
        </v-btn>
        <v-btn variant="tonal" color="purple-darken-2" prepend-icon="mdi-creation" @click="$emit('open-ai-iterate')">
            Mejorar con IA
        </v-btn>
        <v-btn
            color="sibot"
            prepend-icon="mdi-content-save"
            :loading="store.isSaving"
            :disabled="!store.isDirty"
            @click="$emit('save')"
        >
            Guardar
        </v-btn>
    </div>
</template>

<style scoped>
.flow-toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 64px;
    padding: 10px 14px;
    border-bottom: 1px solid #dde3ea;
    background: #fff;
}

.flow-name-input {
    max-width: 420px;
    font-size: 18px;
    font-weight: 700;
}

.dirty-label {
    color: #b45309;
    font-size: 12px;
    font-weight: 600;
}
</style>

<script setup>
import { reactive, ref } from 'vue'
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore'
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService'
import SimulatorChatTab from './SimulatorChatTab.vue'
import SimulatorStateTab from './SimulatorStateTab.vue'
import SimulatorLogsTab from './SimulatorLogsTab.vue'

defineEmits(['close'])

const store = useFlowBuilderStore()
const activeTab = ref('chat')
const microsipMode = ref('mock')
const sim = reactive({
    executionId: null,
    snapshot: null,
    loading: false,
    error: null,
})

async function start() {
    if (!store.currentFlow?.id || sim.loading) return
    if (store.isDirty) {
        sim.error = 'Guarda los cambios antes de probar el flujo.'
        return
    }

    sim.loading = true
    sim.error = null
    try {
        const { data } = await FlowBuilderService.simulationStart(store.currentFlow.id, {
            microsip_mode: microsipMode.value,
        })
        sim.snapshot = data.data
        sim.executionId = data.data.execution_id
    } catch (e) {
        sim.error = e.response?.data?.message || e.message
    } finally {
        sim.loading = false
    }
}

async function reset() {
    if (!sim.executionId || sim.loading) return

    sim.loading = true
    sim.error = null
    try {
        await FlowBuilderService.simulationReset(sim.executionId)
        sim.snapshot = null
        sim.executionId = null
    } catch (e) {
        sim.error = e.response?.data?.message || e.message
    } finally {
        sim.loading = false
    }
}

async function sendInput(input) {
    if (!sim.executionId || sim.loading) return

    sim.loading = true
    sim.error = null
    try {
        const { data } = await FlowBuilderService.simulationStep(sim.executionId, input)
        sim.snapshot = data.data
    } catch (e) {
        sim.error = e.response?.data?.message || e.message
    } finally {
        sim.loading = false
    }
}
</script>

<template>
    <aside class="simulator-panel">
        <div class="simulator-header">
            <div class="simulator-title">
                <v-icon icon="mdi-play-circle" color="success" />
                <span>Simulador</span>
            </div>
            <v-btn icon="mdi-close" size="small" variant="text" @click="$emit('close')" />
        </div>

        <div class="simulator-actions">
            <v-btn
                size="small"
                variant="tonal"
                :color="sim.executionId ? 'warning' : 'success'"
                :prepend-icon="sim.executionId ? 'mdi-restart' : 'mdi-play'"
                :loading="sim.loading"
                @click="sim.executionId ? reset() : start()"
            >
                {{ sim.executionId ? 'Reiniciar' : 'Iniciar' }}
            </v-btn>
            <v-btn-toggle
                v-if="!sim.executionId"
                v-model="microsipMode"
                density="compact"
                variant="outlined"
                mandatory
            >
                <v-btn size="small" value="mock">Mock</v-btn>
                <v-btn size="small" value="real">Real</v-btn>
            </v-btn-toggle>
        </div>

        <v-alert v-if="sim.error" type="error" variant="tonal" density="compact" class="ma-2">
            {{ sim.error }}
        </v-alert>

        <v-tabs v-model="activeTab" density="compact" grow>
            <v-tab value="chat">Chat</v-tab>
            <v-tab value="state">Estado</v-tab>
            <v-tab value="logs">Logs</v-tab>
        </v-tabs>

        <v-window v-model="activeTab" class="simulator-content">
            <v-window-item value="chat" class="simulator-window">
                <SimulatorChatTab :snapshot="sim.snapshot" :disabled="!sim.executionId || sim.loading" @send="sendInput" />
            </v-window-item>
            <v-window-item value="state" class="simulator-window">
                <SimulatorStateTab :snapshot="sim.snapshot" />
            </v-window-item>
            <v-window-item value="logs" class="simulator-window">
                <SimulatorLogsTab :snapshot="sim.snapshot" />
            </v-window-item>
        </v-window>
    </aside>
</template>

<style scoped>
.simulator-panel {
    display: flex;
    flex-direction: column;
    height: 100%;
    background: #fafafa;
}

.simulator-header,
.simulator-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px;
    border-bottom: 1px solid #dde3ea;
}

.simulator-title {
    display: flex;
    flex: 1;
    align-items: center;
    gap: 8px;
    font-weight: 700;
}

.simulator-content {
    flex: 1;
    min-height: 0;
    overflow: auto;
}

.simulator-window {
    height: 100%;
}
</style>

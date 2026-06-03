<script setup>
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore'
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService'
import FlowEditorToolbar from '@/components/FlowBuilder/toolbar/FlowEditorToolbar.vue'
import NodesPalette from '@/components/FlowBuilder/palette/NodesPalette.vue'
import FlowCanvas from '@/components/FlowBuilder/canvas/FlowCanvas.vue'
import NodePropertiesPanel from '@/components/FlowBuilder/properties/NodePropertiesPanel.vue'
import SimulatorPanel from '@/components/FlowBuilder/simulator/SimulatorPanel.vue'

const route = useRoute()
const router = useRouter()
const store = useFlowBuilderStore()
const simulatorOpen = ref(false)
const snackbar = reactive({ show: false, color: 'success', text: '' })
const aiIterateDialog = reactive({
    open: false,
    instruction: '',
    loading: false,
    error: null,
})
const validation = reactive({
    open: false,
    errors: [],
})

onMounted(async () => {
    await store.loadCatalog()
    await store.loadFlow(Number(route.params.id))
})

onBeforeUnmount(() => {
    store.reset()
})

onBeforeRouteLeave(() => {
    if (!store.isDirty) return true
    return window.confirm('Tienes cambios sin guardar. Salir de todos modos?')
})

async function onSave() {
    try {
        await store.saveFlow()
        snackbar.color = 'success'
        snackbar.text = 'Flujo guardado'
        snackbar.show = true
    } catch (e) {
        if (e.response?.status === 422 && e.response?.data?.errors) {
            const raw = e.response.data.errors
            // NodePayloadValidator devuelve array; FormRequest devuelve objeto {campo: [msgs]}
            if (Array.isArray(raw)) {
                validation.errors = raw
            } else {
                validation.errors = Object.entries(raw).map(([field, messages]) => ({
                    node_id: field,
                    label: field,
                    type: '',
                    messages: Array.isArray(messages) ? messages : [String(messages)],
                }))
            }
            validation.open = true
            return
        }
        snackbar.color = 'error'
        snackbar.text = 'Error al guardar: ' + (e.response?.data?.message || e.message)
        snackbar.show = true
    }
}

function onBack() {
    router.push({ name: 'Flow Maker' })
}

function onNodeDropped({ type, position }) {
    store.addNode(type, position)
}

function onNodeSelected(id) {
    store.selectNode(id)
}

function onCanvasClicked() {
    store.selectNode(null)
}

async function iterateAi() {
    if (!store.currentFlow?.id || aiIterateDialog.instruction.trim().length < 5) return

    aiIterateDialog.loading = true
    aiIterateDialog.error = null
    try {
        await FlowBuilderService.aiIterate(store.currentFlow.id, aiIterateDialog.instruction.trim())
        await store.loadFlow(store.currentFlow.id)
        aiIterateDialog.open = false
        aiIterateDialog.instruction = ''
        snackbar.color = 'success'
        snackbar.text = 'Flujo actualizado con IA'
        snackbar.show = true
    } catch (e) {
        aiIterateDialog.error = e.response?.data?.message || 'Error al mejorar el flujo'
    } finally {
        aiIterateDialog.loading = false
    }
}
</script>

<template>
    <div class="flow-editor-root">
        <FlowEditorToolbar
            @save="onSave"
            @back="onBack"
            @open-simulator="simulatorOpen = !simulatorOpen"
            @open-ai-iterate="aiIterateDialog.open = true"
        />

        <div v-if="store.isLoading" class="flow-editor-loading">
            <v-progress-circular indeterminate color="sibot" />
        </div>

        <div v-else class="flow-editor-body">
            <NodesPalette class="palette" />
            <FlowCanvas
                class="canvas"
                @node-dropped="onNodeDropped"
                @node-selected="onNodeSelected"
                @canvas-clicked="onCanvasClicked"
            />
            <NodePropertiesPanel class="properties" :node="store.selectedNode" />
            <SimulatorPanel v-if="simulatorOpen" class="simulator" @close="simulatorOpen = false" />
        </div>

        <v-dialog v-model="aiIterateDialog.open" max-width="700" persistent>
            <v-card>
                <v-card-title class="d-flex align-center">
                    <v-icon icon="mdi-creation" color="purple-darken-2" class="mr-2" />
                    Mejorar flujo con IA
                </v-card-title>
                <v-card-text>
                    <v-alert v-if="store.isDirty" type="warning" variant="tonal" density="compact" class="mb-3">
                        Guarda los cambios antes de pedir una mejora con IA.
                    </v-alert>

                    <v-textarea
                        v-model="aiIterateDialog.instruction"
                        label="Que cambio quieres hacer?"
                        placeholder="Despues del saludo, pide el nombre del cliente antes de mostrar el menu."
                        rows="7"
                        auto-grow
                        density="compact"
                        variant="outlined"
                        :disabled="aiIterateDialog.loading || store.isDirty"
                    />

                    <v-alert v-if="aiIterateDialog.error" type="error" variant="tonal" class="mt-3">
                        {{ aiIterateDialog.error }}
                    </v-alert>
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" :disabled="aiIterateDialog.loading" @click="aiIterateDialog.open = false">
                        Cancelar
                    </v-btn>
                    <v-btn
                        color="purple-darken-2"
                        prepend-icon="mdi-creation"
                        :loading="aiIterateDialog.loading"
                        :disabled="store.isDirty || aiIterateDialog.instruction.trim().length < 5"
                        @click="iterateAi"
                    >
                        Aplicar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="validation.open" max-width="600">
            <v-card>
                <v-card-title class="d-flex align-center">
                    <v-icon icon="mdi-alert-circle" color="error" class="mr-2" />
                    Configuracion incompleta
                </v-card-title>
                <v-card-text>
                    <p class="text-body-2 mb-3">
                        Hay nodos que necesitan completar su configuracion antes de guardar:
                    </p>
                    <div v-for="err in validation.errors" :key="err.node_id" class="val-error-item mb-3">
                        <div class="val-error-header">
                            <strong>{{ err.label || err.node_id }}</strong>
                            <v-chip size="small" color="secondary" class="ml-2">{{ err.type }}</v-chip>
                        </div>
                        <ul class="val-error-messages mt-1">
                            <li v-for="(msg, i) in err.messages" :key="i">{{ msg }}</li>
                        </ul>
                    </div>
                </v-card-text>
                <v-card-actions class="pa-4">
                    <v-spacer />
                    <v-btn color="primary" variant="elevated" @click="validation.open = false">Entendido</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000">
            {{ snackbar.text }}
        </v-snackbar>
    </div>
</template>

<style scoped>
.flow-editor-root {
    display: flex;
    flex-direction: column;
    height: calc(100vh - 64px);
    min-height: 680px;
    overflow: hidden;
    background: #f6f8fb;
}

.flow-editor-body {
    display: flex;
    flex: 1;
    min-height: 0;
}

.flow-editor-loading {
    display: grid;
    flex: 1;
    place-items: center;
}

.palette {
    width: 268px;
    min-width: 268px;
    border-right: 1px solid #dde3ea;
    overflow-y: auto;
}

.canvas {
    flex: 1;
    min-width: 0;
    position: relative;
}

.val-error-item {
    padding: 8px 12px;
    border-left: 3px solid rgb(var(--v-theme-error));
    background: rgba(var(--v-theme-error), 0.05);
    border-radius: 0 4px 4px 0;
}

.val-error-header {
    display: flex;
    align-items: center;
    font-size: 14px;
}

.val-error-messages {
    padding-left: 18px;
    margin: 0;
    font-size: 13px;
    color: rgb(var(--v-theme-error));
}

.properties {
    width: 348px;
    min-width: 348px;
    border-left: 1px solid #dde3ea;
    overflow-y: auto;
}

.simulator {
    width: 380px;
    min-width: 380px;
    border-left: 1px solid #dde3ea;
}

@media (max-width: 1100px) {
    .palette {
        width: 220px;
        min-width: 220px;
    }

    .properties {
        width: 300px;
        min-width: 300px;
    }
}
</style>

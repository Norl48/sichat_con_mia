<script setup>
import { markRaw } from 'vue'
import { VueFlow, useVueFlow } from '@vue-flow/core'
import { Background } from '@vue-flow/background'
import { Controls } from '@vue-flow/controls'
import { MiniMap } from '@vue-flow/minimap'
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore'
import BaseFlowNode from './nodes/BaseFlowNode.vue'

import '@vue-flow/core/dist/style.css'
import '@vue-flow/core/dist/theme-default.css'
import '@vue-flow/controls/dist/style.css'
import '@vue-flow/minimap/dist/style.css'

const store = useFlowBuilderStore()
const emit = defineEmits(['node-dropped', 'node-selected', 'canvas-clicked'])
const { screenToFlowCoordinate } = useVueFlow()

const nodeTypes = {
    flowNode: markRaw(BaseFlowNode),
}

function onDrop(event) {
    event.preventDefault()
    const type = event.dataTransfer.getData('application/flowmaker-node-type')
    if (!type) return
    if (store.findNodeMeta(type)?.comingSoon) return

    const position = screenToFlowCoordinate({
        x: event.clientX,
        y: event.clientY,
    })
    emit('node-dropped', { type, position })
}

function onNodeClick({ node }) {
    emit('node-selected', node.id)
}

function onPaneClick() {
    emit('canvas-clicked')
}

function onConnect({ source, target, sourceHandle }) {
    store.addEdge(source, target, sourceHandle)
}

function onNodeDragStop({ node }) {
    store.updateNodePosition(node.id, node.position)
}

function onNodesChange(changes) {
    for (const change of changes) {
        if (change.type === 'remove') store.removeNode(change.id)
    }
}

function onEdgesChange(changes) {
    for (const change of changes) {
        if (change.type === 'remove') store.removeEdge(change.id)
    }
}
</script>

<template>
    <div class="canvas-wrapper" @dragover.prevent @drop="onDrop">
        <VueFlow
            v-model:nodes="store.nodes"
            v-model:edges="store.edges"
            :node-types="nodeTypes"
            :default-viewport="{ zoom: 0.85 }"
            :min-zoom="0.2"
            :max-zoom="2"
            :delete-key-code="['Backspace', 'Delete']"
            fit-view-on-init
            @node-click="onNodeClick"
            @pane-click="onPaneClick"
            @connect="onConnect"
            @node-drag-stop="onNodeDragStop"
            @nodes-change="onNodesChange"
            @edges-change="onEdgesChange"
        >
            <Background pattern-color="#9caec0" :gap="20" />
            <MiniMap />
            <Controls />
        </VueFlow>
    </div>
</template>

<style scoped>
.canvas-wrapper {
    width: 100%;
    height: 100%;
}

.vue-flow {
    background: #dbe4ed;
}
</style>

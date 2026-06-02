<script setup>
import { ref } from 'vue'
import { useFlowBuilderStore } from '@/stores/FlowBuilderStore'

const store = useFlowBuilderStore()
const openPanels = ref([0, 1, 2])

function onDragStart(event, node) {
    if (node.comingSoon) {
        event.preventDefault()
        return
    }
    event.dataTransfer.setData('application/flowmaker-node-type', node.type)
    event.dataTransfer.effectAllowed = 'copy'
}
</script>

<template>
    <aside class="nodes-palette">
        <div class="palette-title">Arrastra al lienzo</div>
        <v-expansion-panels v-model="openPanels" multiple variant="accordion">
            <v-expansion-panel v-for="category in store.nodeCatalog" :key="category.category">
                <v-expansion-panel-title>
                    <div class="category-title">
                        <span class="category-dot" :style="{ background: category.color }"></span>
                        <span>{{ category.category }}</span>
                    </div>
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <div
                        v-for="node in category.nodes"
                        :key="node.type"
                        class="node-item"
                        :class="{ 'node-item--coming-soon': node.comingSoon }"
                        :draggable="!node.comingSoon"
                        @dragstart="onDragStart($event, node)"
                    >
                        <v-icon :icon="node.icon" size="20" />
                        <span>{{ node.label }}</span>
                        <span v-if="node.comingSoon" class="coming-soon-badge">Próximamente</span>
                    </div>
                </v-expansion-panel-text>
            </v-expansion-panel>
        </v-expansion-panels>
    </aside>
</template>

<style scoped>
.nodes-palette {
    background: #fff;
    padding: 12px;
}

.palette-title {
    color: #64748b;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 10px;
    text-transform: uppercase;
}

.category-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 700;
}

.category-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
}

.node-item {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 36px;
    margin-bottom: 8px;
    padding: 7px 9px;
    border: 1px solid #dde3ea;
    border-radius: 8px;
    background: #fff;
    color: #0f172a;
    cursor: grab;
    user-select: none;
}

.node-item:hover {
    background: #f8fafc;
}

.node-item:active {
    cursor: grabbing;
}

.node-item--coming-soon {
    cursor: not-allowed;
    opacity: 0.6;
    background: #f8fafc;
}

.node-item--coming-soon:hover {
    background: #f8fafc;
}

.coming-soon-badge {
    margin-left: auto;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    color: #b45309;
    background: #fef3c7;
    border-radius: 6px;
    padding: 2px 6px;
}
</style>

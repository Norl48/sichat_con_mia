<script setup>
import { computed } from 'vue'
import { Handle, Position } from '@vue-flow/core'

const props = defineProps({
    id: String,
    data: Object,
    selected: Boolean,
})

const meta = computed(() => ({
    ...props.data.meta,
    type: props.data.nodeType,
}))

const cardStyle = computed(() => ({
    border: props.selected ? `2px solid ${meta.value.color}` : '1px solid #cbd5e1',
    boxShadow: props.selected ? `0 0 0 4px ${meta.value.color}33` : '0 8px 20px rgba(15, 23, 42, 0.08)',
}))

const preview = computed(() => {
    const payload = props.data.payload
    if (!payload) return null
    if (typeof payload.text === 'string') return truncate(payload.text, 60)
    if (typeof payload.template_name === 'string' && payload.template_name !== '') return truncate(payload.template_name, 60)
    if (payload.media_url) return truncate(payload.media_url, 50)
    if (payload.prompt) return truncate(payload.prompt, 60)
    return null
})

const dynamicOutputs = computed(() => {
    if (meta.value.type === 'condition') {
        return [
            { id: 'yes', label: props.data.payload?.yes_label || 'Si', color: '#128b7e' },
            { id: 'no', label: props.data.payload?.no_label || 'No', color: '#dc2626' },
        ]
    }

    if (meta.value.type === 'send_payment_link') {
        return [
            { id: 'approved', label: 'Aprobado', color: '#16a34a' },
            { id: 'rejected', label: 'Rechazado', color: '#dc2626' },
        ]
    }

    if (meta.value.type === 'interactive_buttons') {
        const buttons = props.data.payload?.buttons || []
        return buttons.map((button, index) => ({
            id: button.id || `btn_${index + 1}`,
            label: button.title || `Opcion ${index + 1}`,
            color: meta.value.color,
        }))
    }

    if (meta.value.type === 'interactive_list') {
        const sections = props.data.payload?.sections || []
        return sections.flatMap(section => section.rows || []).map((row, index) => ({
            id: row.id || `row_${index + 1}`,
            label: row.title || `Opcion ${index + 1}`,
            color: meta.value.color,
        }))
    }

    return []
})

const hasDynamicOutputs = computed(() => dynamicOutputs.value.length > 0)

function handleStyle(output, index) {
    return {
        left: `${((index + 1) * 100) / (dynamicOutputs.value.length + 1)}%`,
        background: output.color,
    }
}

function truncate(value, limit) {
    return value.length > limit ? value.slice(0, limit - 1) + '...' : value
}
</script>

<template>
    <div class="flow-node" :style="cardStyle">
        <Handle
            v-if="meta.type !== 'start'"
            type="target"
            :position="Position.Top"
            :style="{ background: meta.color }"
        />

        <div class="flow-node__header" :style="{ background: meta.color }">
            <v-icon :icon="meta.icon" size="16" color="white" />
            <span>{{ data.label || meta.label }}</span>
        </div>

        <div class="flow-node__body">
            <div class="node-category">{{ meta.category }}</div>
            <div v-if="preview" class="preview">{{ preview }}</div>
        </div>

        <template v-if="hasDynamicOutputs">
            <Handle
                v-for="(output, index) in dynamicOutputs"
                :id="output.id"
                :key="output.id"
                type="source"
                :position="Position.Bottom"
                :style="handleStyle(output, index)"
            />
            <div class="handle-labels" :style="{ gridTemplateColumns: `repeat(${dynamicOutputs.length}, minmax(0, 1fr))` }">
                <span v-for="output in dynamicOutputs" :key="output.id" :title="output.label">
                    {{ output.label }}
                </span>
            </div>
        </template>

        <Handle v-else-if="meta.type !== 'end'" type="source" :position="Position.Bottom" :style="{ background: meta.color }" />
    </div>
</template>

<style scoped>
.flow-node {
    min-width: 184px;
    max-width: 246px;
    border-radius: 8px;
    background: #fff;
    color: #0f172a;
    font-family: inherit;
    font-size: 13px;
    overflow: hidden;
}

.flow-node__header {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 34px;
    padding: 7px 10px;
    color: #fff;
    font-weight: 700;
}

.flow-node__body {
    padding: 9px 10px 11px;
}

.node-category {
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
}

.preview {
    max-width: 220px;
    margin-top: 6px;
    overflow: hidden;
    padding: 5px 7px;
    border-radius: 6px;
    background: #f1f5f9;
    color: #334155;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.handle-labels {
    display: grid;
    gap: 4px;
    padding: 0 0 4px;
    color: #475569;
    font-size: 10px;
    font-weight: 700;
}

.handle-labels span {
    overflow: hidden;
    padding: 0 3px;
    text-align: center;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService'

const newClientId = () => {
    if (window.crypto?.randomUUID) return `new_${window.crypto.randomUUID().slice(0, 8)}`
    return `new_${Date.now()}_${Math.round(Math.random() * 10000)}`
}

export const useFlowBuilderStore = defineStore('FlowBuilderStore', () => {
    const currentFlow = ref(null)
    const nodes = ref([])
    const edges = ref([])
    const selectedNodeId = ref(null)
    const isDirty = ref(false)
    const isLoading = ref(false)
    const isSaving = ref(false)
    const nodeCatalog = ref([])

    const selectedNode = computed(() =>
        nodes.value.find(node => node.id === selectedNodeId.value) || null
    )

    async function loadCatalog() {
        const { data } = await FlowBuilderService.getNodeTypes()
        nodeCatalog.value = data.data
    }

    function findNodeMeta(type) {
        for (const category of nodeCatalog.value) {
            const meta = category.nodes.find(node => node.type === type)
            if (meta) return { ...meta, color: category.color, category: category.category }
        }

        return { type, label: type, icon: 'mdi-help-circle', color: '#64748b', defaultPayload: null }
    }

    async function loadFlow(flowId) {
        isLoading.value = true
        try {
            const { data } = await FlowBuilderService.getFlow(flowId)
            const flow = data.data
            currentFlow.value = {
                id: flow.id,
                name: flow.name,
                slug: flow.slug,
                description: flow.description,
                is_active: flow.is_active,
                purpose: flow.purpose,
                bot_phone_id: flow.bot_phone_id ?? null,
                settings: flow.settings,
            }
            nodes.value = (flow.nodes || []).map(mapBackendNodeToVueFlow)
            edges.value = (flow.edges || []).map(mapBackendEdgeToVueFlow)
            selectedNodeId.value = null
            isDirty.value = false
        } finally {
            isLoading.value = false
        }
    }

    function mapBackendNodeToVueFlow(node) {
        const meta = findNodeMeta(node.type)
        return {
            id: String(node.id),
            type: 'flowNode',
            position: { x: node.position_x || 0, y: node.position_y || 0 },
            data: {
                backendId: node.id,
                nodeType: node.type,
                label: node.label || meta.label,
                payload: node.payload,
                media_url: node.media_url,
                meta,
            },
        }
    }

    function mapBackendEdgeToVueFlow(edge) {
        return {
            id: `e${edge.id}`,
            source: String(edge.source_node_id),
            target: String(edge.target_node_id),
            sourceHandle: edge.source_handle || null,
            label: edge.condition_label || null,
            data: {
                backendId: edge.id,
                order: edge.order,
            },
        }
    }

    function addNode(type, position) {
        const meta = findNodeMeta(type)
        const clientId = newClientId()
        const node = {
            id: clientId,
            type: 'flowNode',
            position: { x: Math.round(position.x), y: Math.round(position.y) },
            data: {
                backendId: null,
                clientId,
                nodeType: type,
                label: meta.label,
                payload: cloneDefault(meta.defaultPayload),
                media_url: null,
                meta,
            },
        }

        nodes.value.push(node)
        selectedNodeId.value = clientId
        isDirty.value = true
        return node
    }

    function removeNode(id) {
        nodes.value = nodes.value.filter(node => node.id !== id)
        edges.value = edges.value.filter(edge => edge.source !== id && edge.target !== id)
        if (selectedNodeId.value === id) selectedNodeId.value = null
        isDirty.value = true
    }

    function addEdge(source, target, sourceHandle = null) {
        const exists = edges.value.some(edge =>
            edge.source === source && edge.target === target && (edge.sourceHandle || null) === sourceHandle
        )
        if (exists) return null

        const edge = {
            id: `edge_${newClientId().replace('new_', '')}`,
            source,
            target,
            sourceHandle,
            label: resolveSourceHandleLabel(source, sourceHandle),
            data: { backendId: null, order: edges.value.length },
        }

        edges.value.push(edge)
        isDirty.value = true
        return edge
    }

    function removeEdge(id) {
        edges.value = edges.value.filter(edge => edge.id !== id)
        isDirty.value = true
    }

    function updateNodePosition(id, position) {
        const node = nodes.value.find(node => node.id === id)
        if (!node) return

        node.position = { x: Math.round(position.x), y: Math.round(position.y) }
        isDirty.value = true
    }

    function updateNodeData(id, patch) {
        const node = nodes.value.find(node => node.id === id)
        if (!node) return

        node.data = { ...node.data, ...patch }
        isDirty.value = true
    }

    function updateNodePayload(id, payload) {
        updateNodeData(id, { payload })
        removeInvalidSourceHandleEdges(id)
    }

    function updateNodeLabel(id, label) {
        updateNodeData(id, { label })
    }

    function selectNode(id) {
        selectedNodeId.value = id
    }

    function updateFlowMeta(patch) {
        if (!currentFlow.value) return
        currentFlow.value = { ...currentFlow.value, ...patch }
        isDirty.value = true
    }

    async function saveFlow() {
        if (!currentFlow.value) return

        isSaving.value = true
        try {
            const payload = {
                name: currentFlow.value.name,
                description: currentFlow.value.description,
                is_active: currentFlow.value.is_active,
                purpose: currentFlow.value.purpose,
                bot_phone_id: currentFlow.value.bot_phone_id ?? null,
                settings: currentFlow.value.settings,
                nodes: nodes.value.map(node => ({
                    id: node.data.backendId || null,
                    client_id: node.data.clientId || null,
                    type: node.data.nodeType,
                    label: node.data.label,
                    payload: node.data.payload,
                    position_x: Math.round(node.position.x),
                    position_y: Math.round(node.position.y),
                    media_url: node.data.media_url,
                })),
                edges: edges.value.map((edge, index) => ({
                    source_node_id: parseIdOrClient(edge.source),
                    target_node_id: parseIdOrClient(edge.target),
                    source_handle: edge.sourceHandle || null,
                    condition_label: edge.label || null,
                    order: edge.data?.order ?? index,
                })),
            }

            const { data } = await FlowBuilderService.updateFlow(currentFlow.value.id, payload)
            const fresh = data.data
            currentFlow.value = {
                id: fresh.id,
                name: fresh.name,
                slug: fresh.slug,
                description: fresh.description,
                is_active: fresh.is_active,
                purpose: fresh.purpose,
                bot_phone_id: fresh.bot_phone_id ?? null,
                settings: fresh.settings,
            }
            nodes.value = (fresh.nodes || []).map(mapBackendNodeToVueFlow)
            edges.value = (fresh.edges || []).map(mapBackendEdgeToVueFlow)
            selectedNodeId.value = null
            isDirty.value = false
        } finally {
            isSaving.value = false
        }
    }

    function parseIdOrClient(value) {
        if (/^\d+$/.test(value)) return parseInt(value, 10)
        return value
    }

    function cloneDefault(payload) {
        if (payload === null || payload === undefined) return null
        return JSON.parse(JSON.stringify(payload))
    }

    function resolveSourceHandleLabel(source, sourceHandle) {
        if (!sourceHandle) return null

        const node = nodes.value.find(item => item.id === source)
        const output = getNodeOutputs(node).find(item => item.id === sourceHandle)

        return output?.label || sourceHandle
    }

    function removeInvalidSourceHandleEdges(nodeId) {
        const node = nodes.value.find(item => item.id === nodeId)
        const outputs = getNodeOutputs(node)
        const validHandles = outputs.map(item => item.id)
        if (!validHandles.length) return

        edges.value = edges.value
            .filter(edge => {
                if (edge.source !== nodeId || !edge.sourceHandle) return true
                return validHandles.includes(edge.sourceHandle)
            })
            .map(edge => {
                if (edge.source !== nodeId || !edge.sourceHandle) return edge
                const output = outputs.find(item => item.id === edge.sourceHandle)
                return { ...edge, label: output?.label || edge.sourceHandle }
            })
    }

    function getNodeOutputs(node) {
        if (!node) return []

        if (node.data.nodeType === 'condition') {
            return [
                { id: 'yes', label: node.data.payload?.yes_label || 'Si' },
                { id: 'no', label: node.data.payload?.no_label || 'No' },
            ]
        }

        if (node.data.nodeType === 'interactive_buttons') {
            return (node.data.payload?.buttons || []).map((button, index) => ({
                id: button.id || `btn_${index + 1}`,
                label: button.title || `Opcion ${index + 1}`,
            }))
        }

        if (node.data.nodeType === 'interactive_list') {
            return (node.data.payload?.sections || [])
                .flatMap(section => section.rows || [])
                .map((row, index) => ({
                    id: row.id || `row_${index + 1}`,
                    label: row.title || `Opcion ${index + 1}`,
                }))
        }

        return []
    }

    function reset() {
        currentFlow.value = null
        nodes.value = []
        edges.value = []
        selectedNodeId.value = null
        isDirty.value = false
    }

    return {
        currentFlow,
        nodes,
        edges,
        selectedNodeId,
        isDirty,
        isLoading,
        isSaving,
        nodeCatalog,
        selectedNode,
        loadCatalog,
        findNodeMeta,
        loadFlow,
        addNode,
        removeNode,
        addEdge,
        removeEdge,
        updateNodePosition,
        updateNodeData,
        updateNodePayload,
        updateNodeLabel,
        selectNode,
        updateFlowMeta,
        saveFlow,
        reset,
    }
})

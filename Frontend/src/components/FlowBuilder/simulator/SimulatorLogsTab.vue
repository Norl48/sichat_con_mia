<script setup>
import { computed } from 'vue'

const props = defineProps({
    snapshot: { type: Object, default: null },
})

const headers = [
    { title: 'Hora', key: 'at', sortable: false },
    { title: 'Nodo', key: 'node_type', sortable: false },
    { title: 'Accion', key: 'action', sortable: false },
    { title: 'Resumen', key: 'summary', sortable: false },
]

const rows = computed(() => (props.snapshot?.steps || []).map(step => ({
    ...step,
    summary: summarize(step.data),
})))

function summarize(data) {
    if (!data) return ''
    if (data.envelope?.text) return data.envelope.text
    if (data.text) return data.text
    if (data.selection_id) return data.selection_id
    if (data.message) return data.message
    return JSON.stringify(data).slice(0, 120)
}

function formatTime(value) {
    if (!value) return '-'
    return new Intl.DateTimeFormat('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    }).format(new Date(value))
}
</script>

<template>
    <div class="logs-tab">
        <v-data-table
            :headers="headers"
            :items="rows"
            density="compact"
            :items-per-page="25"
            class="logs-table"
        >
            <template #item.at="{ item }">
                {{ formatTime(item.at) }}
            </template>
            <template #item.summary="{ item }">
                <span class="log-summary">{{ item.summary }}</span>
            </template>
            <template #no-data>
                Sin logs.
            </template>
        </v-data-table>
    </div>
</template>

<style scoped>
.logs-tab {
    padding: 8px;
}

.log-summary {
    display: inline-block;
    max-width: 180px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>

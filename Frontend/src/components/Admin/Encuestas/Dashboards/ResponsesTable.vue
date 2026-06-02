<template>
    <article class="responses-card">
        <header class="responses-card__header">
            <div>
                <p class="responses-card__label">Detalle</p>
                <h2>Respuestas individuales</h2>
            </div>
        </header>

        <v-data-table
            :headers="headers"
            :items="items"
            :loading="loading"
            density="comfortable"
            :items-per-page="meta.per_page || 20"
            hide-default-footer
            no-data-text="No hay respuestas en este período."
            show-expand
            v-model:expanded="expanded"
        >
            <template #item.contacto="{ item }">
                <div v-if="item.contacto">
                    <div class="font-weight-medium">{{ item.contacto.name || '(sin nombre)' }}</div>
                    <div class="text-caption text-grey">{{ item.contacto.phone }}</div>
                </div>
                <span v-else class="text-grey">—</span>
            </template>

            <template #item.usuario="{ item }">
                <span v-if="item.usuario">{{ item.usuario.name }}</span>
                <span v-else class="text-grey">—</span>
            </template>

            <template #item.status="{ item }">
                <v-chip
                    :color="item.status === 'completed' ? 'success' : 'warning'"
                    size="x-small"
                    variant="tonal"
                >{{ item.status }}</v-chip>
            </template>

            <template #item.answered_at="{ item }">
                <span v-if="item.answered_at">{{ fmtFecha(item.answered_at) }}</span>
                <span v-else class="text-grey">—</span>
            </template>

            <template #expanded-row="{ columns, item }">
                <tr>
                    <td :colspan="columns.length" class="expanded-cell">
                        <div v-if="item.response">
                            <div class="text-caption text-grey mb-2">Respuesta completa:</div>
                            <ul class="response-list">
                                <li v-for="(value, key) in cleanResponse(item.response)" :key="key">
                                    <strong>{{ findQuestionText(key) }}</strong>
                                    <span>{{ formatValue(value) }}</span>
                                </li>
                            </ul>
                        </div>
                        <div v-else class="text-caption text-grey">Sin respuesta aún.</div>
                    </td>
                </tr>
            </template>
        </v-data-table>

        <div class="responses-card__pager">
            <v-btn size="small" variant="tonal" :disabled="meta.current_page <= 1" @click="$emit('page', meta.current_page - 1)">
                <v-icon start>mdi-chevron-left</v-icon> Anterior
            </v-btn>
            <span class="responses-card__pager-info">
                Página {{ meta.current_page }} de {{ meta.last_page }} · {{ meta.total }} respuestas
            </span>
            <v-btn size="small" variant="tonal" :disabled="meta.current_page >= meta.last_page" @click="$emit('page', meta.current_page + 1)">
                Siguiente <v-icon end>mdi-chevron-right</v-icon>
            </v-btn>
        </div>
    </article>
</template>

<script setup>
import { ref } from 'vue'

const props = defineProps({
    items:           { type: Array,  default: () => [] },
    meta:            { type: Object, default: () => ({ current_page: 1, last_page: 1, per_page: 20, total: 0 }) },
    loading:         { type: Boolean, default: false },
    questionsSchema: { type: Array,  default: () => [] },
})
defineEmits(['page'])

const expanded = ref([])

const headers = [
    { title: 'Contacto',     key: 'contacto',   sortable: false },
    { title: 'Atendido por', key: 'usuario',    sortable: false },
    { title: 'Estado',       key: 'status',     align: 'center', width: '110px' },
    { title: 'Contestada',   key: 'answered_at', width: '160px' },
    { title: '',             key: 'data-table-expand', sortable: false },
]

function fmtFecha(iso) {
    if (!iso) return ''
    return new Date(iso).toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
}

function findQuestionText(key) {
    const q = props.questionsSchema.find((q) => q.key === key)
    return q?.text || key
}

function cleanResponse(response) {
    const out = {}
    for (const [k, v] of Object.entries(response || {})) {
        if (k === 'flow_token') continue
        out[k] = v
    }
    return out
}

function formatValue(v) {
    if (Array.isArray(v)) return v.join(', ')
    return String(v ?? '')
}
</script>

<style scoped>
.responses-card {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 20px;
}
.responses-card__header { margin-bottom: 16px; }
.responses-card__label {
    font-size: 11px;
    font-weight: 600;
    color: #128b7e;
    text-transform: uppercase;
    letter-spacing: .08em;
    margin: 0 0 4px;
}
.responses-card__header h2 {
    font-size: 17px;
    font-weight: 600;
    margin: 0;
}
.responses-card__pager {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-top: 16px;
    gap: 12px;
}
.responses-card__pager-info {
    font-size: 13px;
    color: #6b7280;
}
.expanded-cell {
    padding: 16px !important;
    background: #f9fafb !important;
}
.response-list {
    list-style: none;
    padding: 0;
    margin: 0;
}
.response-list li {
    padding: 8px 0;
    border-bottom: 1px dashed #e5e7eb;
    display: flex;
    justify-content: space-between;
    gap: 16px;
}
.response-list li:last-child { border-bottom: none; }
.response-list strong { color: #374151; }
.response-list span   { color: #6b7280; text-align: right; }
</style>

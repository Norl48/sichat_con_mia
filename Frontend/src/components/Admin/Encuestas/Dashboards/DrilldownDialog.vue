<template>
    <v-dialog :model-value="modelValue" max-width="800" class="sichat-dialog" @update:model-value="$emit('update:modelValue', $event)">
        <v-card v-if="modelValue">
            <v-card-title class="d-flex align-center pa-4">
                <v-icon class="me-2" color="sibot">mdi-magnify</v-icon>
                <div>
                    <div class="text-body-2 text-grey">Personas que respondieron</div>
                    <div class="text-h6">"{{ answerValue }}"</div>
                    <div class="text-caption text-grey">{{ questionText }}</div>
                </div>
                <v-spacer />
                <v-btn icon="mdi-close" variant="text" @click="cerrar" />
            </v-card-title>

            <v-divider />

            <v-card-text class="pa-0">
                <div v-if="loading" class="drilldown-loading">
                    <v-progress-circular indeterminate color="sibot" size="32" />
                    <p>Cargando...</p>
                </div>

                <div v-else-if="items.length === 0" class="drilldown-empty">
                    <v-icon size="40" color="grey-lighten-1">mdi-database-off-outline</v-icon>
                    <p>No hay personas con esta respuesta en los filtros actuales.</p>
                </div>

                <template v-else>
                    <v-alert v-if="meta.truncated" type="warning" variant="tonal" density="compact" class="ma-3">
                        Hay <strong>{{ meta.total }}</strong> respuestas en total con esta opción.
                        Solo mostramos las primeras {{ meta.limit }} (más recientes).
                        Refina los filtros del dashboard para ver el resto.
                    </v-alert>

                    <v-alert v-else-if="meta.total > 0" type="success" variant="tonal" density="compact" class="ma-3">
                        {{ meta.total }} {{ meta.total === 1 ? 'persona' : 'personas' }} con esta respuesta.
                    </v-alert>

                    <div class="drilldown-list">
                        <div v-for="item in items" :key="item.id" class="drilldown-item">
                            <div class="drilldown-item__main">
                                <div class="drilldown-item__name">
                                    {{ item.contacto?.name || '(sin nombre)' }}
                                </div>
                                <div class="drilldown-item__meta">
                                    <span v-if="item.contacto?.phone">{{ item.contacto.phone }}</span>
                                    <span v-if="item.usuario">
                                        <v-icon size="13" class="me-1">mdi-account-tie</v-icon>{{ item.usuario.name }}
                                    </span>
                                    <span>
                                        <v-icon size="13" class="me-1">mdi-clock-outline</v-icon>{{ fmtFecha(item.answered_at || item.created_at) }}
                                    </span>
                                </div>
                            </div>
                            <v-btn
                                v-if="item.contacto?.id"
                                variant="tonal"
                                size="small"
                                rounded="lg"
                                color="sibot"
                                @click="abrirChat(item.contacto.id)"
                            >
                                <v-icon start size="16">mdi-chat-outline</v-icon>
                                Ver chat
                            </v-btn>
                        </div>
                    </div>
                </template>
            </v-card-text>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import SurveyTemplatesService from '@/services/SurveyTemplatesService'
import { showErrorDialogTemprary } from '@/Utils/Dialogs'

const props = defineProps({
    modelValue:   { type: Boolean, default: false },
    templateId:   { type: Number,  default: null },
    questionKey:  { type: String,  default: '' },
    questionText: { type: String,  default: '' },
    answerValue:  { type: String,  default: '' },
    filters:      { type: Object,  default: () => ({}) },
})
const emit = defineEmits(['update:modelValue'])

const router  = useRouter()
const loading = ref(false)
const items   = ref([])
const meta    = ref({ total: 0, returned: 0, limit: 100, truncated: false })

function cerrar() {
    emit('update:modelValue', false)
}

function fmtFecha(iso) {
    if (!iso) return ''
    return new Date(iso).toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
}

function abrirChat(contactId) {
    router.push({ path: '/chat', query: { uc: contactId } })
}

async function cargar() {
    if (!props.templateId || !props.questionKey || !props.answerValue) return
    loading.value = true
    items.value   = []
    try {
        const params = {
            ...props.filters,
            question_key: props.questionKey,
            answer_value: props.answerValue,
        }
        Object.keys(params).forEach((k) => {
            if (params[k] === null || params[k] === undefined || params[k] === '') delete params[k]
        })

        const { data } = await SurveyTemplatesService.drilldown(props.templateId, params)
        items.value = data.dataset?.data || []
        meta.value  = data.dataset?.meta || meta.value
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

watch(() => props.modelValue, (open) => {
    if (open) cargar()
})
</script>

<style scoped>
.drilldown-loading,
.drilldown-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 48px 24px;
    gap: 12px;
    color: #6b7280;
}
.drilldown-list {
    max-height: 480px;
    overflow-y: auto;
    padding: 0 16px 16px;
}
.drilldown-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 16px;
    background: #f9fafb;
    border-radius: 8px;
    margin-bottom: 8px;
}
.drilldown-item__main {
    flex: 1;
    min-width: 0;
}
.drilldown-item__name {
    font-weight: 600;
    color: #111827;
    margin-bottom: 4px;
}
.drilldown-item__meta {
    display: flex;
    gap: 16px;
    flex-wrap: wrap;
    font-size: 12px;
    color: #6b7280;
}
.drilldown-item__meta > span {
    display: inline-flex;
    align-items: center;
}
</style>

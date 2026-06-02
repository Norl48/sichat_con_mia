<template>
    <v-dialog :model-value="modelValue" max-width="700" @update:model-value="$emit('update:modelValue', $event)">
        <v-card>
            <v-card-title class="d-flex align-center">
                <v-icon icon="mdi-flash" class="mr-2" />
                Triggers del flujo
                <v-spacer />
                <v-btn icon="mdi-close" variant="text" @click="$emit('update:modelValue', false)" />
            </v-card-title>

            <v-card-text>
                <p class="text-body-2 mb-3">
                    Los triggers definen cuando se dispara este flujo. Sin triggers activos, el flujo solo se puede disparar manualmente.
                </p>

                <div v-if="loading" class="text-center pa-6">
                    <v-progress-circular indeterminate />
                </div>

                <div v-else>
                    <v-list v-if="triggers.length">
                        <v-list-item v-for="trigger in triggers" :key="trigger.id" class="trigger-item mb-2">
                            <template #prepend>
                                <v-icon :icon="iconFor(trigger.trigger_type)" :color="trigger.is_active ? 'success' : 'grey'" />
                            </template>
                            <v-list-item-title>{{ titleFor(trigger) }}</v-list-item-title>
                            <v-list-item-subtitle>{{ subtitleFor(trigger) }}</v-list-item-subtitle>
                            <template #append>
                                <v-switch :model-value="trigger.is_active" hide-details density="compact" color="success" @update:model-value="toggleActive(trigger, $event)" />
                                <v-btn icon="mdi-pencil" size="small" variant="text" @click="openEdit(trigger)" />
                                <v-btn icon="mdi-delete" size="small" variant="text" color="error" @click="confirmDelete(trigger)" />
                            </template>
                        </v-list-item>
                    </v-list>
                    <v-alert v-else type="info" variant="tonal">
                        Este flujo aun no tiene triggers.
                    </v-alert>
                </div>
            </v-card-text>

            <v-divider />

            <v-card-actions style="padding: 12px 16px;">
                <v-btn prepend-icon="mdi-plus" color="primary" variant="flat" @click="openCreate">
                    Agregar trigger
                </v-btn>
                <v-spacer />
            </v-card-actions>
        </v-card>

        <v-dialog v-model="editDialog" max-width="500">
            <v-card>
                <v-card-title>{{ editing.id ? 'Editar trigger' : 'Nuevo trigger' }}</v-card-title>
                <v-card-text>
                    <v-select v-model="editing.trigger_type" :items="typeOptions" item-title="label" item-value="value" label="Tipo de trigger" density="compact" variant="outlined" />
                    <v-textarea v-if="editing.trigger_type === 'keyword'" v-model="keywordsText" label="Palabras clave (una por linea)" hint="Ej: hola, info, precio. Dispara al detectar cualquiera." persistent-hint rows="4" density="compact" variant="outlined" class="mt-2" />
                    <v-alert v-else-if="editing.trigger_type === 'first_contact'" type="info" variant="tonal" density="compact" class="mt-2">
                        Se dispara la primera vez que un contacto escribe.
                    </v-alert>
                    <v-alert v-else-if="editing.trigger_type === 'manual'" type="info" variant="tonal" density="compact" class="mt-2">
                        Solo se dispara cuando un agente lo inicia desde el chat.
                    </v-alert>
                    <v-text-field v-model.number="editing.priority" label="Prioridad (menor = mayor prioridad)" type="number" min="1" max="9999" persistent-hint density="compact" variant="outlined" class="mt-3" />
                    <v-switch v-model="editing.is_active" label="Activo" color="success" density="compact" />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="editDialog = false">Cancelar</v-btn>
                    <v-btn color="primary" :loading="saving" @click="save">Guardar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-dialog>
</template>

<script setup>
import { reactive, ref, watch } from 'vue'
import FlowBuilderService from '@/services/FlowBuilder/FlowBuilderService'

const props = defineProps({
    modelValue: Boolean,
    flowId: { type: Number, default: null },
})
defineEmits(['update:modelValue'])

const triggers = ref([])
const loading = ref(false)
const editDialog = ref(false)
const saving = ref(false)
const editing = reactive({ id: null, trigger_type: 'keyword', trigger_data: null, priority: 100, is_active: true })
const keywordsText = ref('')

const typeOptions = [
    { value: 'keyword', label: 'Palabra clave' },
    { value: 'first_contact', label: 'Primer contacto' },
    { value: 'manual', label: 'Manual (desde chat)' },
]

watch(
    () => props.modelValue,
    async open => {
        if (open && props.flowId) await load()
    }
)

async function load() {
    loading.value = true
    try {
        const { data } = await FlowBuilderService.listTriggers(props.flowId)
        triggers.value = data.data || []
    } finally {
        loading.value = false
    }
}

function iconFor(type) {
    return { keyword: 'mdi-text-search', first_contact: 'mdi-account-plus', manual: 'mdi-cursor-default-click' }[type] || 'mdi-flash'
}

function titleFor(trigger) {
    return { keyword: 'Palabra clave', first_contact: 'Primer contacto', manual: 'Disparo manual' }[trigger.trigger_type] || trigger.trigger_type
}

function subtitleFor(trigger) {
    if (trigger.trigger_type === 'keyword') {
        const keywords = trigger.trigger_data?.keywords || []
        return keywords.length ? keywords.join(', ') : 'sin palabras configuradas'
    }
    return `Prioridad ${trigger.priority}`
}

function openCreate() {
    Object.assign(editing, { id: null, trigger_type: 'keyword', trigger_data: null, priority: 100, is_active: true })
    keywordsText.value = ''
    editDialog.value = true
}

function openEdit(trigger) {
    Object.assign(editing, { ...trigger })
    keywordsText.value = (trigger.trigger_data?.keywords || []).join('\n')
    editDialog.value = true
}

async function save() {
    saving.value = true
    try {
        const payload = {
            trigger_type: editing.trigger_type,
            priority: editing.priority,
            is_active: editing.is_active,
            trigger_data: editing.trigger_type === 'keyword'
                ? { keywords: keywordsText.value.split('\n').map(item => item.trim()).filter(Boolean) }
                : null,
        }
        if (editing.id) await FlowBuilderService.updateTrigger(editing.id, payload)
        else await FlowBuilderService.createTrigger(props.flowId, payload)
        editDialog.value = false
        await load()
    } finally {
        saving.value = false
    }
}

async function toggleActive(trigger, value) {
    await FlowBuilderService.updateTrigger(trigger.id, { is_active: value })
    await load()
}

async function confirmDelete(trigger) {
    if (!window.confirm(`Eliminar trigger "${titleFor(trigger)}"?`)) return
    await FlowBuilderService.deleteTrigger(trigger.id)
    await load()
}
</script>

<style scoped>
.trigger-item {
    border: 1px solid #e5e7eb;
    border-radius: 8px;
}
</style>

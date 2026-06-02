<template>
    <div>
        <v-select
            :model-value="payload.survey_template_id"
            :items="templates"
            item-title="name"
            item-value="id"
            label="Plantilla de encuesta"
            prepend-inner-icon="mdi-poll"
            density="compact"
            variant="outlined"
            :loading="loadingTemplates"
            :hint="selectedTemplate ? ('Template Meta: ' + selectedTemplate.template_name) : 'Selecciona una plantilla del catálogo'"
            persistent-hint
            @update:model-value="update('survey_template_id', $event)"
        />

        <v-alert v-if="!loadingTemplates && templates.length === 0" type="warning" variant="tonal" density="compact" class="mt-3">
            No hay plantillas de encuesta cargadas. Agrega una desde
            <strong>Encuestas → Plantillas</strong> (Tanda 2) o usando un seeder.
        </v-alert>

        <div v-if="selectedTemplate" class="mt-3">
            <div class="text-caption text-grey mb-1">Preguntas de esta plantilla</div>
            <div v-for="q in selectedTemplate.questions_schema || []" :key="q.key" class="question-preview pa-2 mb-2">
                <div class="d-flex align-center">
                    <v-chip size="x-small" class="me-2">{{ q.type }}</v-chip>
                    <span class="text-caption text-grey">{{ q.key }}</span>
                </div>
                <div class="text-body-2 mt-1">{{ q.text }}</div>
            </div>
        </div>

        <template v-if="selectedTemplate">
            <v-textarea
                :model-value="payload.intro_message || ''"
                label="Mensaje de introducción (opcional)"
                placeholder="Ej: Antes de terminar, me gustaría hacerte unas preguntas rápidas 😊"
                rows="2"
                auto-grow
                variant="outlined"
                density="compact"
                hint="Se envía una vez antes de la primera pregunta."
                persistent-hint
                class="mt-3"
                @update:model-value="update('intro_message', $event)"
            />
            <v-textarea
                :model-value="payload.outro_message || ''"
                label="Mensaje de agradecimiento (opcional)"
                placeholder="Ej: ¡Gracias por tu tiempo! Tus respuestas nos ayudan a mejorar."
                rows="2"
                auto-grow
                variant="outlined"
                density="compact"
                hint="Se envía al terminar todas las preguntas, antes de avanzar al siguiente nodo."
                persistent-hint
                class="mt-3"
                @update:model-value="update('outro_message', $event)"
            />
        </template>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import axios from 'axios'

const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const templates = ref([])
const loadingTemplates = ref(false)

const selectedTemplate = computed(() =>
    templates.value.find(t => t.id === props.payload.survey_template_id) || null
)

function update(field, value) {
    emit('update:payload', { ...props.payload, [field]: value })
}

async function loadTemplates() {
    loadingTemplates.value = true
    try {
        const { data } = await axios.get('/admin/survey-templates')
        templates.value = data.dataset ?? data.data ?? data
    } catch (e) {
        templates.value = []
    } finally {
        loadingTemplates.value = false
    }
}

onMounted(loadTemplates)
</script>

<style scoped>
.question-preview {
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    background: #f9fafb;
}
</style>

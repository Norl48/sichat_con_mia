<template>
    <v-dialog :model-value="modelValue" max-width="900" persistent class="sichat-dialog" @update:model-value="$emit('update:modelValue', $event)">
        <v-card>
            <v-card-title class="d-flex align-center pa-4">
                <v-icon class="me-2" color="sibot">mdi-poll</v-icon>
                <span>{{ isEdit ? 'Editar plantilla' : 'Nueva plantilla' }}</span>
                <v-spacer />
                <v-btn icon="mdi-close" variant="text" @click="cerrar" />
            </v-card-title>

            <v-divider />

            <v-card-text class="pa-4">
                <v-form ref="formRef" lazy-validation>
                    <div class="form-grid form-grid--2col">
                        <v-text-field
                            v-model="form.name"
                            label="Nombre"
                            :rules="[required]"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            prepend-inner-icon="mdi-tag-outline"
                        />
                        <v-text-field
                            v-model="form.slug"
                            label="Slug (identificador URL)"
                            :rules="slugRules"
                            :disabled="isLegacy"
                            :hint="isLegacy ? 'El slug del legacy no se puede cambiar' : 'Se genera automático si lo dejas vacío'"
                            persistent-hint
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            prepend-inner-icon="mdi-link-variant"
                        />
                    </div>

                    <v-textarea
                        v-model="form.description"
                        label="Descripción"
                        rows="2"
                        auto-grow
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        class="mt-3"
                    />

                    <div class="form-grid form-grid--2col mt-3">
                        <div>
                            <v-autocomplete
                                v-model="form.template_name"
                                :items="approvedTemplates"
                                item-title="name"
                                item-value="name"
                                label="Template en Meta Business"
                                :rules="[required]"
                                :loading="loadingWaTemplates"
                                hint="Solo se muestran las plantillas APPROVED sincronizadas"
                                persistent-hint
                                variant="outlined"
                                density="comfortable"
                                rounded="lg"
                                prepend-inner-icon="mdi-whatsapp"
                                clearable
                                no-data-text="Sin plantillas. Sincroniza desde Meta."
                                @update:model-value="onTemplateSelect"
                            >
                                <template #item="{ item, props: itemProps }">
                                    <v-list-item v-bind="itemProps" :title="undefined">
                                        <template #title>
                                            <span class="text-body-2 font-weight-medium">{{ item.raw.name }}</span>
                                        </template>
                                        <template #append>
                                            <v-chip size="x-small" variant="tonal" class="ms-2">{{ item.raw.language }}</v-chip>
                                        </template>
                                    </v-list-item>
                                </template>
                                <template #append-inner>
                                    <v-tooltip location="top" text="Sincronizar desde Meta">
                                        <template #activator="{ props: tooltipProps }">
                                            <v-btn
                                                v-bind="tooltipProps"
                                                icon="mdi-refresh"
                                                size="x-small"
                                                variant="text"
                                                :loading="loadingWaTemplates"
                                                @click.stop="syncWaTemplates"
                                            />
                                        </template>
                                    </v-tooltip>
                                </template>
                            </v-autocomplete>
                        </div>
                        <v-text-field
                            v-model="form.language_code"
                            label="Idioma"
                            placeholder="es_MX"
                            hint="Se rellena al elegir el template"
                            persistent-hint
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            prepend-inner-icon="mdi-translate"
                        />
                    </div>

                    <div class="d-flex align-center mt-3" style="gap: 16px">
                        <v-switch v-model="form.with_image" label="Con imagen de header" color="sibot" density="compact" hide-details inset />
                        <v-text-field
                            v-if="form.with_image"
                            v-model="form.image_filename"
                            label="Archivo en /imagenes"
                            placeholder="encuesta.png"
                            variant="outlined"
                            density="compact"
                            hide-details
                            style="max-width: 320px"
                        />
                    </div>

                    <v-switch v-model="form.is_active" label="Activa" color="sibot" density="compact" hide-details inset class="mt-2" />

                    <v-divider class="my-4" />

                    <div class="d-flex align-center mb-2">
                        <span class="text-subtitle-2">Preguntas</span>
                        <v-spacer />
                        <v-btn size="small" variant="tonal" color="sibot" prepend-icon="mdi-plus" @click="addQuestion">
                            Agregar pregunta
                        </v-btn>
                    </div>

                    <v-alert v-if="form.questions_schema.length === 0" type="info" variant="tonal" density="compact" class="mb-3">
                        La plantilla necesita al menos una pregunta para guardarse.
                    </v-alert>

                    <div v-for="(q, idx) in form.questions_schema" :key="idx" class="question-card pa-3 mb-3">
                        <div class="d-flex align-center mb-2">
                            <v-chip size="x-small" class="me-2">{{ idx + 1 }}</v-chip>
                            <span class="text-caption text-grey">Pregunta</span>
                            <v-spacer />
                            <v-btn icon="mdi-arrow-up" size="x-small" variant="text" :disabled="idx === 0" @click="moveQuestion(idx, -1)" />
                            <v-btn icon="mdi-arrow-down" size="x-small" variant="text" :disabled="idx === form.questions_schema.length - 1" @click="moveQuestion(idx, 1)" />
                            <v-btn icon="mdi-delete-outline" size="x-small" variant="text" color="error" @click="removeQuestion(idx)" />
                        </div>

                        <div class="form-grid form-grid--2col">
                            <v-text-field
                                v-model="q.key"
                                label="Clave (key)"
                                :rules="[required]"
                                hint="Debe coincidir con la key del response_json (ej: screen_0__0)"
                                persistent-hint
                                variant="outlined"
                                density="compact"
                                rounded="lg"
                            />
                            <v-select
                                v-model="q.type"
                                :items="typeOptions"
                                item-title="label"
                                item-value="value"
                                label="Tipo"
                                variant="outlined"
                                density="compact"
                                rounded="lg"
                                @update:model-value="onTypeChange(q, $event)"
                            />
                        </div>

                        <v-textarea
                            v-model="q.text"
                            label="Texto de la pregunta"
                            :rules="[required]"
                            rows="2"
                            auto-grow
                            variant="outlined"
                            density="compact"
                            rounded="lg"
                            class="mt-2"
                        />

                        <div v-if="q.type === 'rating'" class="mt-2 d-flex align-center" style="gap: 12px; padding: 8px 12px; background: #f3f4f6; border-radius: 6px;">
                            <v-switch
                                :model-value="!!q.is_nps"
                                color="sibot"
                                density="compact"
                                hide-details
                                inset
                                label="Es NPS (escala 0-10)"
                                @update:model-value="onNpsToggle(q, $event)"
                            />
                            <v-icon v-if="q.is_nps" color="warning" size="18">mdi-information-outline</v-icon>
                            <span v-if="q.is_nps" class="text-caption text-grey">
                                Esta pregunta se usará para calcular el NPS del dashboard.
                            </span>
                        </div>

                        <v-alert
                            v-if="q.is_nps && hasOtherNpsBefore(idx)"
                            type="warning"
                            variant="tonal"
                            density="compact"
                            class="mt-2"
                        >
                            Ya hay otra pregunta marcada como NPS más arriba. El dashboard solo usará la primera.
                        </v-alert>

                        <div v-if="needsOptions(q.type)" class="mt-2">
                            <div class="text-caption text-grey mb-1">Opciones</div>
                            <v-combobox
                                v-model="q.options"
                                chips
                                closable-chips
                                multiple
                                variant="outlined"
                                density="compact"
                                rounded="lg"
                                placeholder="Escribe una opción y presiona Enter"
                                hint="Estas opciones se usan en el dashboard para agrupar respuestas; deben coincidir con lo que envía Meta."
                                persistent-hint
                            />
                        </div>
                    </div>
                </v-form>
            </v-card-text>

            <v-divider />

            <v-card-actions class="pa-4">
                <v-spacer />
                <v-btn variant="text" @click="cerrar">Cancelar</v-btn>
                <v-btn class="sichat-primary-action" rounded="lg" :loading="saving" @click="guardar">
                    <v-icon start>mdi-content-save-outline</v-icon>
                    {{ isEdit ? 'Guardar cambios' : 'Crear plantilla' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import SurveyTemplatesService from '@/services/SurveyTemplatesService'
import PlantillasCampaniasService from '@/services/Plantilas-CampaniasService'
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs'

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    template: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue', 'saved'])

const formRef = ref(null)
const saving = ref(false)

const blankForm = () => ({
    slug: '',
    name: '',
    description: '',
    template_name: '',
    language_code: 'es_MX',
    with_image: false,
    image_filename: '',
    questions_schema: [],
    is_active: true,
})

const form = ref(blankForm())

const isEdit   = computed(() => props.template !== null && props.template?.id !== undefined)
const isLegacy = computed(() => props.template?.slug === 'satisfaccion_legacy')

const typeOptions = [
    { value: 'radio',  label: 'Selección única (radio)' },
    { value: 'check',  label: 'Selección múltiple (check)' },
    { value: 'rating', label: 'Calificación numérica' },
    { value: 'text',   label: 'Texto libre' },
    { value: 'number', label: 'Número' },
]

// Plantillas de Meta sincronizadas localmente
const waTemplates        = ref([])
const loadingWaTemplates = ref(false)

const approvedTemplates = computed(() =>
    waTemplates.value.filter((t) => (t.status || t.estatus || '').toUpperCase() === 'APPROVED')
)

async function loadWaTemplates() {
    loadingWaTemplates.value = true
    try {
        const { data } = await PlantillasCampaniasService.getPlantillas()
        waTemplates.value = data?.dataset?.data ?? []
    } catch (e) {
        waTemplates.value = []
    } finally {
        loadingWaTemplates.value = false
    }
}

async function syncWaTemplates() {
    loadingWaTemplates.value = true
    try {
        await PlantillasCampaniasService.getPlantillasFromWhatsapp()
        await loadWaTemplates()
    } catch (e) {
        showErrorDialogTemprary(e)
        loadingWaTemplates.value = false
    }
}

function onTemplateSelect(name) {
    const tpl = waTemplates.value.find((t) => t.name === name)
    if (tpl?.language) {
        form.value.language_code = tpl.language
    }
}

onMounted(loadWaTemplates)

const required  = (v) => (v !== null && v !== undefined && String(v).trim() !== '') || 'Campo requerido'
const slugRules = [
    (v) => !v || /^[a-z0-9_\-]+$/.test(v) || 'Solo minúsculas, números, guiones y guiones bajos',
]

function needsOptions(type) {
    return type === 'radio' || type === 'check'
}

function onTypeChange(q, newType) {
    if (!needsOptions(newType)) {
        q.options = []
    } else if (!Array.isArray(q.options)) {
        q.options = []
    }
    if (newType !== 'rating') {
        q.is_nps = false
    }
}

function onNpsToggle(q, value) {
    q.is_nps = !!value
    if (q.is_nps) {
        const isAlreadyNpsScale = Array.isArray(q.options)
            && q.options.length === 11
            && q.options.every((o, i) => String(o) === String(i))
        if (!isAlreadyNpsScale) {
            q.options = ['0','1','2','3','4','5','6','7','8','9','10']
        }
    }
}

function hasOtherNpsBefore(idx) {
    for (let i = 0; i < idx; i++) {
        if (form.value.questions_schema[i]?.is_nps) return true
    }
    return false
}

function addQuestion() {
    const number = form.value.questions_schema.length
    form.value.questions_schema.push({
        key:     `screen_${number}__0`,
        text:    '',
        type:    'radio',
        options: [],
        is_nps:  false,
    })
}

function removeQuestion(idx) {
    form.value.questions_schema.splice(idx, 1)
}

function moveQuestion(idx, delta) {
    const newIdx = idx + delta
    if (newIdx < 0 || newIdx >= form.value.questions_schema.length) return
    const [moved] = form.value.questions_schema.splice(idx, 1)
    form.value.questions_schema.splice(newIdx, 0, moved)
}

function cerrar() {
    emit('update:modelValue', false)
}

async function guardar() {
    const { valid } = await formRef.value.validate()
    if (!valid) return
    if (form.value.questions_schema.length === 0) {
        showErrorDialogTemprary('Agrega al menos una pregunta.')
        return
    }

    // Validar que radio/check tengan al menos 1 opción
    const sinOpciones = form.value.questions_schema
        .map((q, idx) => ({ q, idx }))
        .filter(({ q }) => (q.type === 'radio' || q.type === 'check')
            && (!Array.isArray(q.options) || q.options.length === 0))
    if (sinOpciones.length > 0) {
        const lista = sinOpciones.map(({ idx }) => `pregunta ${idx + 1}`).join(', ')
        showErrorDialogTemprary(`Las preguntas tipo selección requieren al menos una opción: ${lista}.`)
        return
    }

    saving.value = true
    try {
        const payload = { ...form.value }
        if (!payload.slug) delete payload.slug
        if (!payload.image_filename) payload.image_filename = null

        if (isEdit.value) {
            await SurveyTemplatesService.update(props.template.id, payload)
            showSuccessDialog('Plantilla actualizada')
        } else {
            await SurveyTemplatesService.create(payload)
            showSuccessDialog('Plantilla creada')
        }
        emit('saved')
        cerrar()
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        saving.value = false
    }
}

watch(() => props.modelValue, (open) => {
    if (open) {
        if (props.template) {
            form.value = {
                slug:             props.template.slug ?? '',
                name:             props.template.name ?? '',
                description:      props.template.description ?? '',
                template_name:    props.template.template_name ?? '',
                language_code:    props.template.language_code ?? 'es_MX',
                with_image:       !!props.template.with_image,
                image_filename:   props.template.image_filename ?? '',
                questions_schema: JSON.parse(JSON.stringify(props.template.questions_schema ?? [])),
                is_active:        props.template.is_active ?? true,
            }
        } else {
            form.value = blankForm()
        }
    }
})
</script>

<style scoped>
.question-card {
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    background: #f9fafb;
}
.form-grid {
    display: grid;
    gap: 12px;
}
.form-grid--2col {
    grid-template-columns: 1fr 1fr;
}
@media (max-width: 700px) {
    .form-grid--2col { grid-template-columns: 1fr; }
}
</style>

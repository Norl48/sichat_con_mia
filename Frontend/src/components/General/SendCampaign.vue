<script setup>
import { ref, onMounted, computed, reactive } from 'vue'
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs.js'
import CampaignService from '@/services/Plantilas-CampaniasService'
import GroupService from '@/services/GruposService'
import { required } from '@/Utils/Rules'

const emit = defineEmits(['closeDialogEmit'])
const campaigns = ref([])
const showNewCampaignDialog = ref(false)
const plantillas = ref([])
const grupos = ref([])
const selectedTemplate = ref(null)
const loading = ref(false)
const enviando = ref(false)
const form = ref(null)
const parameterInputs = reactive({});

const selectedColumns = ['Nombre', 'Telefono', 'Asignar manualmente'];
const variableManual = ref({ image: '', document: '', couponCode: '', variable: [] });

const variablesConfig = reactive({
    image: '',
    document: '',
    placeholders: {}
})

// Método para cargar los grupos
const loadGrupos = async () => {
    loading.value = true;
    try {
        const response = await GroupService.getAll();
        if (response.data.dataset) {
            grupos.value = response.data.dataset
        } else {
            showErrorDialogTemprary("No se encontraron grupos");
        }
    } catch (e) {
        showErrorDialogTemprary(e);
    } finally {
        loading.value = false;
    }
}

// Método para cargar las plantillas
const loadPlantillas = async () => {
    loading.value = true;
    try {
        const response = await CampaignService.getPlantillas();
        if (response.data && response.data.dataset) {
            plantillas.value = response.data.dataset.data.map(item => ({
                name: item.name,
                category: item.category || 'N/A',
                language: item.language || 'N/A',
                components: item.components || [],
                id: item.id,
                templateHtml: item.templateHtml
            }))
        } else {
            showErrorDialogTemprary("No se encontraron plantillas");
        }
    } catch (e) {
        showErrorDialogTemprary(e);
    } finally {
        loading.value = false;
    }
}

// Computed para obtener la plantilla seleccionada
const selectedTemplateDetails = computed(() => {
    return plantillas.value.find(template => template.id === newCampaign.value.template_id) || null;
});

// Función para manejar la carga de archivos (imagen o documento)
const handleFileUpload = (index, format, event) => {
    const file = event.target.files[0];  // Captura el primer archivo subido
    if (file) {
        const reader = new FileReader();
        reader.onload = (e) => {
            if (format === 'IMAGE') {
                console.log("Image file uploaded:", e.target.result);
                variableManual.value.image = e.target.result;  // Asignar imagen al input dinámico
            } else if (format === 'DOCUMENT') {
                console.log("Document file uploaded:", e.target.result);
                variableManual.value.document = e.target.result;  // Asignar documento al input dinámico
            }
        };
        reader.readAsDataURL(file);  // Lee el archivo como una URL de datos
    }
};

// Función para extraer placeholders del texto como {{1}}, {{2}}, etc.
const extractPlaceholders = (text) => {
    const regex = /{{.*?}}/g; // Captura cualquier contenido dentro de {{ }}
    return text?.match(regex) || []; // Retorna los placeholders o un array vacío si no hay
};

const newCampaign = ref({
    name: '',
    template_id: '',
    group_id: '',
    scheduled_time: '',
    ignore_scheduled_time: false
})

const closeDialog = () => {
    resetForm()
    emit('closeDialogEmit')
}

const resetForm = () => {
    newCampaign.value = {
        name: '',
        template_id: '',
        group_id: '',
        scheduled_time: '',
        ignore_scheduled_time: false
    }
}

onMounted(() => {
    loadPlantillas()
    loadGrupos();
})

// Preparar los parámetros para el backend
const prepareParametersForBackend = () => {
    const parameters = [];
    const placeholders = Object.keys(parameterInputs);

    placeholders.forEach((placeholder, index) => {
        const value = parameterInputs[placeholder];
        if (value) {
            parameters.push({
                type: 'text',
                text: value === 'Asignar manualmente'
                    ? variableManual.value.variable[index] // Usar el valor manual para este índice
                    : value
            });
        }
    });

    return parameters;
};

const createCampaign = async () => {

    const { valid } = await form.value.validate()
    if (!valid) return

    let hasVariables = false;

    const plantilla = selectedTemplateDetails.value
    if (!newCampaign.value.name) {
        showErrorDialogTemprary('El nombre de la campaña es obligatorio.');
        return;
    }

    if (!newCampaign.value.template_id) {
        showErrorDialogTemprary('Selecciona una plantilla antes de crear la campaña.');
        return;
    }


    if (!selectedTemplateDetails.value || !selectedTemplateDetails.value.components) {
        showErrorDialogTemprary('La plantilla seleccionada no tiene componentes o no se pudo cargar.');
        return;
    }

    // Si el header es multimedia, exigir el archivo: sin el, el envio usaba
    // un link placeholder ('default-...-url') que Meta rechaza.
    const header = plantilla.components.find(c => c.type === 'HEADER');
    if (header && header.format === 'IMAGE' && !variableManual.value.image) {
        showErrorDialogTemprary('Esta plantilla requiere una imagen en el encabezado. Cárgala antes de continuar.');
        return;
    }
    if (header && header.format === 'DOCUMENT' && !variableManual.value.document) {
        showErrorDialogTemprary('Esta plantilla requiere un documento en el encabezado. Cárgalo antes de continuar.');
        return;
    }

    // Convertir template_id y group_id a enteros
    newCampaign.value.template_id = parseInt(newCampaign.value.template_id);
    newCampaign.value.group_id = parseInt(newCampaign.value.group_id);

    // Preparar los componentes para el payload
    plantilla.components.forEach((component, index) => {

        if (component.type === 'HEADER' && component.format === 'IMAGE') {
            component.parameters = [{
                type: 'image',
                image: {
                    link: variableManual.value.image || 'default-image-url' // Usa la imagen cargada o un valor por defecto
                }
            }];
        }

        if (component.type === 'HEADER' && component.format === 'DOCUMENT') {
            component.parameters = [{
                type: 'document',
                document: {
                    link: variableManual.value.document || 'default-document-url' // Usa la imagen cargada o un valor por defecto
                }
            }];
        }

        // Manejo de BODY con texto
        if (component.type === 'BODY') {
            const placeholders = extractPlaceholders(component.text);
            if (placeholders.length > 0) {
                component.parameters = placeholders.map((placeholder, index) => ({
                    type: 'text',
                    placeholder: placeholder.replace(/{{(.*?)}}/g, '$1'),
                    text: parameterInputs[placeholder] === 'Asignar manualmente'
                        ? variableManual.value.variable[index] // Usar el valor del índice correspondiente
                        : parameterInputs[placeholder]
                }));
                hasVariables = true;
            }
        }

        // Reemplazo de botones tipo COPY_CODE
        if (component.type === 'BUTTONS' && component.buttons[0].type == "COPY_CODE") {
            // Sobrescribimos el botón en el componente actual
            plantilla.components[index] = {
                type: 'button',
                sub_type: 'copy_code',
                index: '0',
                parameters: [{
                    type: 'COUPON_CODE',
                    coupon_code: variableManual.value.couponCode || '1616' // Código de cupón ingresado o predeterminado
                }]
            };
        }
        if (component.type === 'BUTTONS' && component.buttons[0].type == "FLOW") {
            plantilla.components[index] = {
                type: 'FLOW',
                text: component.buttons[0].text,
                flow_id: component.buttons[0].flow_id,
                flow_action: component.buttons[0].flow_action,
                navigate_screen: component.buttons[0].navigate_screen,

            };
        }
    });

    const payload = {
        group_id: newCampaign.value.group_id,
        timestamp_for_delivery: newCampaign.value.scheduled_time,
        ignore_scheduled_time: newCampaign.value.ignore_scheduled_time,
        name: newCampaign.value.name,
        template_id: parseInt(newCampaign.value.template_id),
        components: plantilla.components,
        imagen: variableManual.value.image,
        document: variableManual.value.document
    };
    console.log(payload);

    try {
        enviando.value = true
        const response = await CampaignService.newCampaigns(payload);

        enviando.value = false
        closeDialog();
        campaigns.value.push(response.data);

        showSuccessDialog("Campaña enviada correctamente");

    } catch (e) {
        closeDialog();
        enviando.value = false
        console.log(e);
        showErrorDialogTemprary(e || 'Error al crear la campaña.');
    } finally {
        loading.value = false;
    }
};




</script>

<template>
    <v-form ref="form" @submit.prevent="createCampaign" class="send-campaign">
        <div class="sc-grid">
            <!-- Columna de configuracion -->
            <div class="sc-config">
                <section class="sc-section">
                    <span class="sc-label">Información de la campaña</span>
                    <v-text-field
                        v-model="newCampaign.name"
                        label="Nombre de la campaña"
                        :rules="required"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                    />
                    <v-select
                        v-model="newCampaign.template_id"
                        label="Plantilla"
                        :rules="required"
                        :items="plantillas"
                        item-title="name"
                        item-value="id"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        :loading="loading"
                    />
                    <v-select
                        v-model="newCampaign.group_id"
                        label="Grupo"
                        :rules="required"
                        :items="grupos"
                        item-title="name"
                        item-value="id"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                    />
                    <v-text-field
                        v-model="newCampaign.scheduled_time"
                        label="Hora de envío programada"
                        :rules="newCampaign.ignore_scheduled_time ? [] : required"
                        type="datetime-local"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        :disabled="newCampaign.ignore_scheduled_time"
                    />
                    <v-switch
                        v-model="newCampaign.ignore_scheduled_time"
                        label="Ignorar tiempo programado y enviar ahora"
                        color="sibot"
                        density="comfortable"
                        hide-details
                        inset
                    />
                </section>

                <section class="sc-section">
                    <span class="sc-label">Variables</span>
                    <div
                        v-if="selectedTemplateDetails && selectedTemplateDetails.components.length"
                        class="sc-variables"
                    >
                        <template v-for="(component, index) in selectedTemplateDetails.components" :key="index">
                            <!-- Carga de documento -->
                            <div v-if="component.format === 'DOCUMENT'" class="sc-field">
                                <label class="sc-field-label">Documento</label>
                                <input
                                    class="sc-file"
                                    type="file"
                                    accept="application/pdf, .doc, .docx"
                                    @change="handleFileUpload(index, 'DOCUMENT', $event)"
                                >
                            </div>

                            <!-- Carga de imagen -->
                            <div v-if="component.format === 'IMAGE'" class="sc-field">
                                <label class="sc-field-label">Imagen</label>
                                <input
                                    class="sc-file"
                                    type="file"
                                    accept="image/*"
                                    @change="handleFileUpload(index, 'IMAGE', $event)"
                                >
                            </div>

                            <!-- Reemplazos de texto -->
                            <div v-for="(placeholder, pIndex) in extractPlaceholders(component.text)" :key="pIndex">
                                <v-autocomplete
                                    v-model="parameterInputs[placeholder]"
                                    :items="selectedColumns"
                                    :label="`Reemplazo para ${placeholder}`"
                                    variant="outlined"
                                    density="comfortable"
                                    rounded="lg"
                                    clearable
                                    hide-details
                                    placeholder="Selecciona o escribe un valor"
                                    class="mb-2"
                                />
                                <v-text-field
                                    v-if="parameterInputs[placeholder] === 'Asignar manualmente'"
                                    v-model="variableManual.variable[pIndex]"
                                    label="Valor"
                                    variant="outlined"
                                    density="comfortable"
                                    rounded="lg"
                                    hide-details
                                    class="mb-2"
                                />
                            </div>

                            <!-- Cupon para boton COPY_CODE -->
                            <div
                                v-if="component.type === 'BUTTONS' && component.buttons[0].type === 'COPY_CODE'"
                                class="sc-field"
                            >
                                <v-text-field
                                    v-model="variableManual.couponCode"
                                    label="Código de cupón"
                                    variant="outlined"
                                    density="comfortable"
                                    rounded="lg"
                                    hide-details
                                />
                            </div>
                        </template>
                    </div>
                    <p v-else class="sc-empty">No hay componentes configurables para esta plantilla.</p>
                </section>
            </div>

            <!-- Columna de vista previa -->
            <div class="sc-preview-col">
                <span class="sc-label">Vista previa</span>
                <div class="sc-preview">
                    <div v-if="selectedTemplateDetails" class="sc-bubble">
                        <template v-for="(component, index) in selectedTemplateDetails.components" :key="index">
                            <!-- HEADER documento -->
                            <template v-if="component.type === 'HEADER' && component.format === 'DOCUMENT'">
                                <iframe
                                    v-if="variableManual.document"
                                    :src="variableManual.document"
                                    width="100%"
                                    height="200"
                                    frameborder="0"
                                    class="sc-bubble-media"
                                />
                                <div v-else class="sc-bubble-placeholder">
                                    <v-icon size="20">mdi-file-document-outline</v-icon>
                                    <span>Documento no cargado</span>
                                </div>
                            </template>

                            <!-- HEADER imagen -->
                            <template v-else-if="component.type === 'HEADER' && component.format === 'IMAGE'">
                                <v-img
                                    v-if="variableManual.image"
                                    :key="variableManual.image"
                                    :src="variableManual.image"
                                    cover
                                    class="sc-bubble-media"
                                    height="160"
                                />
                                <div v-else class="sc-bubble-placeholder">
                                    <v-icon size="20">mdi-image-outline</v-icon>
                                    <span>Imagen no cargada</span>
                                </div>
                            </template>

                            <!-- HEADER texto -->
                            <h4
                                v-else-if="component.type === 'HEADER' && component.format === 'TEXT'"
                                class="sc-bubble-title"
                            >
                                {{ component.text }}
                            </h4>

                            <!-- BODY -->
                            <p v-else-if="component.type === 'BODY'" class="sc-bubble-text">{{ component.text }}</p>

                            <!-- FOOTER -->
                            <p v-else-if="component.type === 'FOOTER'" class="sc-bubble-footer">{{ component.text }}</p>

                            <!-- BOTONES -->
                            <div v-else-if="component.type === 'BUTTONS'" class="sc-bubble-buttons">
                                <div
                                    v-for="(button, buttonIndex) in component.buttons"
                                    :key="buttonIndex"
                                    class="sc-bubble-button"
                                >
                                    <v-icon size="14">mdi-open-in-new</v-icon>
                                    {{ button.text }}
                                </div>
                            </div>
                        </template>
                        <span class="sc-bubble-time">12:00</span>
                    </div>
                    <div v-else class="sc-preview-empty">
                        <v-icon size="34">mdi-whatsapp</v-icon>
                        <span>Selecciona una plantilla para ver la vista previa.</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="sc-actions">
            <v-btn
                type="submit"
                class="sichat-primary-action"
                block
                size="large"
                rounded="lg"
                elevation="0"
                :loading="enviando"
                :disabled="enviando || !selectedTemplateDetails"
            >
                <v-icon start>mdi-send-outline</v-icon>
                Crear campaña
            </v-btn>
        </div>
    </v-form>
</template>

<style scoped>
.send-campaign {
    display: flex;
    flex-direction: column;
    gap: var(--space-5);
}

.sc-grid {
    display: grid;
    gap: var(--space-5);
    grid-template-columns: 1fr 1fr;
}

@media (max-width: 640px) {
    .sc-grid {
        grid-template-columns: 1fr;
    }
}

.sc-config,
.sc-section,
.sc-variables,
.sc-preview-col {
    display: flex;
    flex-direction: column;
}

.sc-config {
    gap: var(--space-5);
}

.sc-section {
    gap: var(--space-3);
}

.sc-variables {
    gap: var(--space-2);
}

.sc-preview-col {
    gap: var(--space-2);
}

.sc-label {
    color: var(--sichat-muted);
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.sc-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.sc-field-label {
    color: var(--sichat-ink-soft);
    font-size: var(--font-size-sm);
    font-weight: 600;
}

.sc-file {
    background: var(--sichat-surface-sunken);
    border: 1px dashed var(--sichat-border-strong);
    border-radius: var(--radius-md);
    color: var(--sichat-ink-soft);
    font-size: var(--font-size-sm);
    padding: 8px 10px;
    width: 100%;
}

.sc-empty {
    background: var(--sichat-surface-sunken);
    border-radius: var(--radius-md);
    color: var(--sichat-muted);
    font-size: var(--font-size-sm);
    margin: 0;
    padding: var(--space-4);
    text-align: center;
}

/* Vista previa estilo WhatsApp */
.sc-preview {
    background: var(--sichat-surface-sunken);
    border: 1px solid var(--sichat-border);
    border-radius: var(--radius-md);
    display: flex;
    flex: 1;
    min-height: 240px;
    padding: var(--space-4);
}

.sc-bubble {
    align-self: flex-start;
    background: var(--sichat-surface);
    border: 1px solid var(--sichat-border);
    border-radius: 4px 14px 14px 14px;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 10px 12px;
    width: 100%;
}

.sc-bubble-title {
    color: var(--sichat-ink);
    font-size: 1rem;
    font-weight: 700;
    margin: 0;
}

.sc-bubble-text {
    color: var(--sichat-ink);
    font-size: var(--font-size-sm);
    margin: 0;
    white-space: pre-wrap;
}

.sc-bubble-footer {
    color: var(--sichat-muted);
    font-size: 0.72rem;
    margin: 0;
}

.sc-bubble-media {
    border-radius: 8px;
    max-width: 100%;
    overflow: hidden;
}

.sc-bubble-placeholder {
    align-items: center;
    background: var(--sichat-surface-sunken);
    border-radius: 8px;
    color: var(--sichat-muted);
    display: flex;
    flex-direction: column;
    font-size: 0.72rem;
    gap: 4px;
    padding: var(--space-4);
}

.sc-bubble-buttons {
    border-top: 1px solid var(--sichat-border);
    display: flex;
    flex-direction: column;
    margin-top: 2px;
}

.sc-bubble-button {
    align-items: center;
    color: #1576b8;
    display: flex;
    font-size: var(--font-size-sm);
    font-weight: 600;
    gap: 6px;
    justify-content: center;
    padding: 8px;
}

.sc-bubble-time {
    align-self: flex-end;
    color: var(--sichat-muted);
    font-size: 0.66rem;
}

.sc-preview-empty {
    align-items: center;
    color: var(--sichat-muted);
    display: flex;
    flex-direction: column;
    font-size: var(--font-size-sm);
    gap: 8px;
    justify-content: center;
    margin: auto;
    text-align: center;
}
</style>

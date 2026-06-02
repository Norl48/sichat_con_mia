<script setup>
import { ref, onMounted, computed, reactive } from 'vue'
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs.js'
import CampaignService from '@/services/Plantilas-CampaniasService'

const emit = defineEmits(['closeDialogEmit']);
const showNewCampaignDialog = ref(false);
const plantillas = ref([]);
const loadingCampaing = ref(false);
const loading = ref(false);
const parameterInputs = reactive({});  // Para almacenar los valores de los parámetros ingresados
const variableManual = ref({ image: '', document: '', couponCode: '', variable: [] });  // Para almacenar imágenes, documentos y cupones

const props = defineProps({
    contact: Object
});

const selectedColumns = ['Nombre', 'Telefono', 'Asignar manualmente'];

const newTemplate = ref({
    template_id: '',
    group_id: '',
    scheduled_time: '',
    ignore_scheduled_time: false
});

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
            }));
        } else {
            showErrorDialogTemprary("No se encontraron plantillas");
        }
    } catch (e) {
        showErrorDialogTemprary(e);
    } finally {
        loading.value = false;
    }
};

// Computed para obtener la plantilla seleccionada
const selectedTemplateDetails = computed(() => {
    return plantillas.value.find(template => template.id === newTemplate.value.template_id) || null;
});

// Extraer parámetros de placeholders como {{1}}, {{2}}, etc.
const extractPlaceholders = (text) => {
    const regex = /{{.*?}}/g; // Captura cualquier contenido dentro de {{ }}
    return text?.match(regex) || []; // Retorna los placeholders o un array vacío si no hay
};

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
// Método para enviar la plantilla
const SendTemplate = async () => {
    try {
        if (!selectedTemplateDetails.value) return;

        // Si el header es multimedia, exigir el archivo: sin el, el envio usaba
        // un link placeholder ('default-image-url'/'default-doc-url') que Meta rechaza.
        const header = selectedTemplateDetails.value.components.find(c => c.type === 'HEADER');
        if (header && header.format === 'IMAGE' && !variableManual.value.image) {
            showErrorDialogTemprary('Esta plantilla requiere una imagen en el encabezado. Cárgala antes de continuar.');
            return;
        }
        if (header && header.format === 'DOCUMENT' && !variableManual.value.document) {
            showErrorDialogTemprary('Esta plantilla requiere un documento en el encabezado. Cárgalo antes de continuar.');
            return;
        }

        loadingCampaing.value = true
        let hasVariables = false; // Bandera para la plantilla completa

        selectedTemplateDetails.value.components.forEach((component, index) => {
            // Manejo de imágenes en el HEADER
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
                    image: {
                        link: variableManual.value.document || 'default-doc-url' // Usa la imagen cargada o un valor por defecto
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
                selectedTemplateDetails.value.components[index] = {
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
                selectedTemplateDetails.value.components[index] = {
                    type: 'FLOW',
                    text: component.buttons[0].text,
                    flow_id: component.buttons[0].flow_id,
                    flow_action: component.buttons[0].flow_action,
                    navigate_screen: component.buttons[0].navigate_screen,

                };
            }
        });

        const payload = {
            template: {
                name: selectedTemplateDetails.value.name,
                language: selectedTemplateDetails.value.language,
                components: selectedTemplateDetails.value.components,
                hasVariables: hasVariables
            },
            phone: props.contact.phone,
            imagen: variableManual.value.image,
            document: variableManual.value.document
        };


        console.log(payload);
        const response = await CampaignService.sendTemplate(payload);
        closeDialog();
        showSuccessDialog("Enviado correctamente");
    } catch (e) {
        console.error(e);
        showErrorDialogTemprary(e || 'Error al enviar el template.');
    } finally {
        loading.value = false;
        loadingCampaing.value = false;
    }
};



const closeDialog = () => {
    resetForm();
    emit('closeDialogEmit');
};

const resetForm = () => {
    newTemplate.value = {
        template_id: '',
        contact_id: ''
    };
};

onMounted(() => {
    loadPlantillas();
});
</script>


<template>
    <div class="send-template">
        <div class="st-grid">
            <!-- Columna de configuracion -->
            <div class="st-config">
                <section class="st-section">
                    <span class="st-label">Plantilla</span>
                    <v-select
                        :items="plantillas"
                        v-model="newTemplate.template_id"
                        item-title="name"
                        item-value="id"
                        placeholder="Selecciona una plantilla"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                        :loading="loading"
                    />
                </section>

                <section class="st-section">
                    <span class="st-label">Variables</span>
                    <div
                        v-if="selectedTemplateDetails && selectedTemplateDetails.components.length"
                        class="st-variables"
                    >
                        <template v-for="(component, index) in selectedTemplateDetails.components" :key="index">
                            <!-- Carga de documento -->
                            <div v-if="component.format === 'DOCUMENT'" class="st-field">
                                <label class="st-field-label">Documento</label>
                                <input
                                    class="st-file"
                                    type="file"
                                    accept="application/pdf, .doc, .docx"
                                    @change="handleFileUpload(index, 'DOCUMENT', $event)"
                                >
                            </div>

                            <!-- Carga de imagen -->
                            <div v-if="component.format === 'IMAGE'" class="st-field">
                                <label class="st-field-label">Imagen</label>
                                <input
                                    class="st-file"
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
                                class="st-field"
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
                    <p v-else class="st-empty">No hay componentes configurables para esta plantilla.</p>
                </section>
            </div>

            <!-- Columna de vista previa -->
            <div class="st-preview-col">
                <span class="st-label">Vista previa</span>
                <div class="st-preview">
                    <div v-if="selectedTemplateDetails" class="st-bubble">
                        <template v-for="(component, index) in selectedTemplateDetails.components" :key="index">
                            <!-- HEADER documento -->
                            <template v-if="component.type === 'HEADER' && component.format === 'DOCUMENT'">
                                <iframe
                                    v-if="variableManual.document"
                                    :src="variableManual.document"
                                    width="100%"
                                    height="200"
                                    frameborder="0"
                                    class="st-bubble-media"
                                />
                                <div v-else class="st-bubble-placeholder">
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
                                    class="st-bubble-media"
                                    height="160"
                                />
                                <div v-else class="st-bubble-placeholder">
                                    <v-icon size="20">mdi-image-outline</v-icon>
                                    <span>Imagen no cargada</span>
                                </div>
                            </template>

                            <!-- HEADER texto -->
                            <h4
                                v-else-if="component.type === 'HEADER' && component.format === 'TEXT'"
                                class="st-bubble-title"
                            >
                                {{ component.text }}
                            </h4>

                            <!-- BODY -->
                            <p v-else-if="component.type === 'BODY'" class="st-bubble-text">{{ component.text }}</p>

                            <!-- FOOTER -->
                            <p v-else-if="component.type === 'FOOTER'" class="st-bubble-footer">{{ component.text }}</p>

                            <!-- BOTONES -->
                            <div v-else-if="component.type === 'BUTTONS'" class="st-bubble-buttons">
                                <div
                                    v-for="(button, buttonIndex) in component.buttons"
                                    :key="buttonIndex"
                                    class="st-bubble-button"
                                >
                                    <v-icon size="14">mdi-open-in-new</v-icon>
                                    {{ button.text }}
                                </div>
                            </div>
                        </template>
                        <span class="st-bubble-time">12:00</span>
                    </div>
                    <div v-else class="st-preview-empty">
                        <v-icon size="34">mdi-whatsapp</v-icon>
                        <span>Selecciona una plantilla para ver la vista previa.</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="st-actions">
            <v-btn
                class="sichat-primary-action"
                block
                size="large"
                rounded="lg"
                elevation="0"
                :loading="loadingCampaing"
                :disabled="loadingCampaing || !selectedTemplateDetails"
                @click="SendTemplate"
            >
                <v-icon start>mdi-send-outline</v-icon>
                Enviar plantilla
            </v-btn>
        </div>
    </div>
</template>

<style scoped>
.send-template {
    display: flex;
    flex-direction: column;
    gap: var(--space-5);
}

.st-grid {
    display: grid;
    gap: var(--space-5);
    grid-template-columns: 1fr 1fr;
}

@media (max-width: 640px) {
    .st-grid {
        grid-template-columns: 1fr;
    }
}

.st-config,
.st-section,
.st-variables,
.st-preview-col {
    display: flex;
    flex-direction: column;
}

.st-config {
    gap: var(--space-5);
}

.st-section {
    gap: var(--space-2);
}

.st-variables {
    gap: var(--space-2);
}

.st-preview-col {
    gap: var(--space-2);
}

.st-label {
    color: var(--sichat-muted);
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.st-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.st-field-label {
    color: var(--sichat-ink-soft);
    font-size: var(--font-size-sm);
    font-weight: 600;
}

.st-file {
    background: var(--sichat-surface-sunken);
    border: 1px dashed var(--sichat-border-strong);
    border-radius: var(--radius-md);
    color: var(--sichat-ink-soft);
    font-size: var(--font-size-sm);
    padding: 8px 10px;
    width: 100%;
}

.st-empty {
    background: var(--sichat-surface-sunken);
    border-radius: var(--radius-md);
    color: var(--sichat-muted);
    font-size: var(--font-size-sm);
    margin: 0;
    padding: var(--space-4);
    text-align: center;
}

/* Vista previa estilo WhatsApp */
.st-preview {
    background: var(--sichat-surface-sunken);
    border: 1px solid var(--sichat-border);
    border-radius: var(--radius-md);
    display: flex;
    flex: 1;
    min-height: 240px;
    padding: var(--space-4);
}

.st-bubble {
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

.st-bubble-title {
    color: var(--sichat-ink);
    font-size: 1rem;
    font-weight: 700;
    margin: 0;
}

.st-bubble-text {
    color: var(--sichat-ink);
    font-size: var(--font-size-sm);
    margin: 0;
    white-space: pre-wrap;
}

.st-bubble-footer {
    color: var(--sichat-muted);
    font-size: 0.72rem;
    margin: 0;
}

.st-bubble-media {
    border-radius: 8px;
    max-width: 100%;
    overflow: hidden;
}

.st-bubble-placeholder {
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

.st-bubble-buttons {
    border-top: 1px solid var(--sichat-border);
    display: flex;
    flex-direction: column;
    margin-top: 2px;
}

.st-bubble-button {
    align-items: center;
    color: #1576b8;
    display: flex;
    font-size: var(--font-size-sm);
    font-weight: 600;
    gap: 6px;
    justify-content: center;
    padding: 8px;
}

.st-bubble-time {
    align-self: flex-end;
    color: var(--sichat-muted);
    font-size: 0.66rem;
}

.st-preview-empty {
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

<template>
    <div class="pa-4">
        <v-card>
            <v-card-title class="d-flex align-center">
                <v-icon icon="mdi-web" class="mr-2" />
                Configuracion del Web Chat
            </v-card-title>

            <v-card-text v-if="loading">
                <v-progress-circular indeterminate />
            </v-card-text>

            <v-card-text v-else>
                <v-row>
                    <v-col cols="12" md="7">
                        <v-text-field v-model="config.display_name" label="Nombre que vera el visitante" density="compact" variant="outlined" />

                        <div class="d-flex ga-2 mt-2">
                            <v-text-field v-model="config.primary_color" label="Color primario" type="color" density="compact" variant="outlined" />
                            <v-text-field v-model="config.text_color_on_primary" label="Color del texto" type="color" density="compact" variant="outlined" />
                        </div>

                        <v-select
                            v-model="config.position"
                            :items="positions"
                            label="Posicion de la burbuja"
                            density="compact"
                            variant="outlined"
                            class="mt-2"
                        />

                        <v-select
                            v-model="config.bubble_icon"
                            :items="icons"
                            label="Icono de la burbuja"
                            density="compact"
                            variant="outlined"
                            class="mt-2"
                        />

                        <v-text-field
                            v-model="config.avatar_url"
                            label="URL del avatar (opcional)"
                            density="compact"
                            variant="outlined"
                            class="mt-2"
                            placeholder="https://..."
                        />

                        <v-divider class="my-4" />
                        <div class="text-h6 mb-2">Textos</div>

                        <v-text-field v-model="config.welcome_title" label="Titulo de bienvenida" density="compact" variant="outlined" />
                        <v-text-field v-model="config.welcome_subtitle" label="Subtitulo (opcional)" density="compact" variant="outlined" class="mt-2" />
                        <v-text-field v-model="config.input_placeholder" label="Placeholder del input" density="compact" variant="outlined" class="mt-2" />
                        <v-textarea
                            v-model="config.offline_message"
                            label="Mensaje cuando no hay respuesta (opcional)"
                            rows="2"
                            auto-grow
                            density="compact"
                            variant="outlined"
                            class="mt-2"
                        />

                        <v-divider class="my-4" />
                        <div class="text-h6 mb-2">Comportamiento</div>

                        <v-switch v-model="config.open_on_load" label="Abrir automaticamente al cargar la pagina" color="primary" density="compact" hide-details />
                        <v-switch v-model="config.show_bot_typing_indicator" label="Mostrar indicador de escribiendo" color="primary" density="compact" hide-details />
                        <v-switch v-model="config.enable_sound" label="Sonido al recibir mensaje nuevo" color="primary" density="compact" hide-details />
                        <v-divider class="my-2" />
                        <v-switch v-model="config.is_active" label="Web Chat activo" color="success" density="compact" hide-details />
                    </v-col>

                    <v-col cols="12" md="5">
                        <div class="text-h6 mb-2">Vista previa</div>
                        <div class="preview-container">
                            <WebChatPreview :config="config" />
                        </div>

                        <v-divider class="my-4" />

                        <div class="text-h6 mb-2">Codigo para embeber</div>
                        <p class="text-caption text-grey mb-2">
                            Pega este codigo en tu sitio web, antes del cierre del body.
                        </p>
                        <v-textarea :model-value="embedCode" rows="3" readonly density="compact" variant="outlined" class="embed-code" />
                        <v-btn size="small" variant="tonal" prepend-icon="mdi-content-copy" class="mt-1" @click="copyEmbedCode">
                            Copiar codigo
                        </v-btn>

                        <v-divider class="my-4" />

                        <div class="text-h6 mb-2">Pagina dedicada</div>
                        <p class="text-caption text-grey mb-1">
                            Si tu cliente no tiene sitio web, puedes enviarle este link:
                        </p>
                        <v-text-field :model-value="dedicatedUrl" readonly density="compact" variant="outlined" prepend-inner-icon="mdi-link">
                            <template #append-inner>
                                <v-btn size="x-small" icon="mdi-content-copy" variant="text" @click="copyDedicatedUrl" />
                            </template>
                        </v-text-field>
                    </v-col>
                </v-row>
            </v-card-text>

            <v-card-actions>
                <v-spacer />
                <v-btn color="primary" :loading="saving" prepend-icon="mdi-content-save" @click="save">
                    Guardar cambios
                </v-btn>
            </v-card-actions>
        </v-card>

        <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000">
            {{ snackbar.text }}
        </v-snackbar>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import env from '@/env'
import WebChatPreview from '@/components/WebChat/WebChatPreview.vue'

const positions = [
    { value: 'bottom-right', title: 'Esquina inferior derecha' },
    { value: 'bottom-left', title: 'Esquina inferior izquierda' },
]

const icons = [
    { value: 'chat', title: 'Chat' },
    { value: 'help', title: 'Ayuda' },
    { value: 'message', title: 'Mensaje' },
]

const config = ref({
    company_slug: 'sichat',
    display_name: '',
    primary_color: '#10b981',
    text_color_on_primary: '#ffffff',
    position: 'bottom-right',
    bubble_icon: 'chat',
    avatar_url: null,
    welcome_title: 'Necesitas ayuda?',
    welcome_subtitle: '',
    input_placeholder: 'Escribe tu mensaje...',
    offline_message: '',
    open_on_load: false,
    show_bot_typing_indicator: true,
    enable_sound: true,
    is_active: true,
})

const loading = ref(true)
const saving = ref(false)
const snackbar = reactive({ show: false, color: 'success', text: '' })

const baseUrl = computed(() => env.base_url.replace(/\/$/, ''))
const frontendBaseUrl = computed(() => window.location.origin)
const embedCode = computed(() => `<script src="${baseUrl.value}/widget.js?company=${config.value.company_slug}" async></` + 'script>')
const dedicatedUrl = computed(() => `${frontendBaseUrl.value}/#/c/${config.value.company_slug}`)

onMounted(() => {
    load()
})

async function load() {
    try {
        const { data } = await axios.get('/admin/webchat-config')
        config.value = { ...config.value, ...data.data }
    } catch (e) {
        notify('error', 'Error al cargar: ' + (e.response?.data?.message || e.message))
    } finally {
        loading.value = false
    }
}

async function save() {
    saving.value = true
    try {
        const { data } = await axios.put('/admin/webchat-config', config.value)
        config.value = { ...config.value, ...data.data }
        notify('success', 'Configuracion guardada')
    } catch (e) {
        notify('error', 'Error al guardar: ' + (e.response?.data?.message || e.message))
    } finally {
        saving.value = false
    }
}

function copyEmbedCode() {
    navigator.clipboard.writeText(embedCode.value)
    notify('info', 'Codigo copiado')
}

function copyDedicatedUrl() {
    navigator.clipboard.writeText(dedicatedUrl.value)
    notify('info', 'URL copiada')
}

function notify(color, text) {
    snackbar.color = color
    snackbar.text = text
    snackbar.show = true
}
</script>

<style scoped>
.preview-container {
    background: #f3f4f6;
    border-radius: 8px;
    min-height: 400px;
    position: relative;
    overflow: hidden;
}

.embed-code :deep(textarea) {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 11px;
}
</style>

<template>
    <div class="ai-settings-tab">
        <div v-if="loading" class="ai-loading">
            <v-progress-circular indeterminate color="sibot" />
        </div>

        <div v-else>
            <v-card variant="outlined" class="ai-panel mb-3">
                <v-card-text>
                    <div class="ai-row">
                        <div>
                            <div class="font-weight-medium">IA habilitada</div>
                            <div class="text-caption text-grey">
                                Desactiva las funciones de IA si no quieres consumir DeepSeek temporalmente.
                            </div>
                        </div>
                        <v-spacer />
                        <v-switch v-model="settings.is_enabled" color="success" density="compact" hide-details inset />
                    </div>
                </v-card-text>
            </v-card>

            <v-card variant="outlined" class="ai-panel mb-3">
                <v-card-text>
                    <div class="font-weight-medium mb-1">API Key de DeepSeek</div>
                    <div class="text-caption text-grey mb-2">
                        Puedes crearla en
                        <a href="https://platform.deepseek.com/api_keys" target="_blank" rel="noopener" class="text-decoration-none">
                            platform.deepseek.com/api_keys
                            <v-icon icon="mdi-open-in-new" size="x-small" />
                        </a>
                    </div>

                    <v-text-field
                        v-model="apiKeyInput"
                        :type="showKey ? 'text' : 'password'"
                        :placeholder="settings.key_set ? 'Key guardada en BD' : 'sk-...'"
                        density="comfortable"
                        variant="outlined"
                        rounded="lg"
                        hide-details
                        prepend-inner-icon="mdi-key-outline"
                        :append-inner-icon="showKey ? 'mdi-eye-off' : 'mdi-eye'"
                        @click:append-inner="showKey = !showKey"
                    />

                    <div v-if="settings.key_set" class="text-caption text-success mt-2">
                        <v-icon icon="mdi-check-circle-outline" size="x-small" />
                        Key guardada en BD
                    </div>
                    <div v-else-if="settings.env_key_set" class="text-caption text-info mt-2">
                        <v-icon icon="mdi-information-outline" size="x-small" />
                        Usando key de .env como fallback
                    </div>
                    <div v-else class="text-caption text-error mt-2">
                        <v-icon icon="mdi-alert-circle-outline" size="x-small" />
                        No hay API key configurada
                    </div>

                    <div class="text-caption text-grey mt-1">
                        Deja el campo vacio para mantener la key actual. Si escribes una nueva, se sobrescribe.
                    </div>
                </v-card-text>
            </v-card>

            <v-card variant="outlined" class="ai-panel mb-3">
                <v-card-text>
                    <div class="font-weight-medium mb-2">Modelo por defecto</div>
                    <v-select
                        v-model="settings.default_model"
                        :items="settings.available_models"
                        item-title="title"
                        item-value="value"
                        density="comfortable"
                        variant="outlined"
                        rounded="lg"
                        hide-details
                        prepend-inner-icon="mdi-chip"
                    />
                </v-card-text>
            </v-card>

            <v-card variant="outlined" class="ai-panel mb-3">
                <v-card-text>
                    <div class="ai-row mb-2">
                        <div class="font-weight-medium">Probar conexion</div>
                        <v-spacer />
                        <v-btn
                            class="sichat-secondary-action"
                            rounded="lg"
                            size="small"
                            elevation="0"
                            :loading="testing"
                            @click="testConnection"
                        >
                            <v-icon start>mdi-connection</v-icon>
                            Probar ahora
                        </v-btn>
                    </div>

                    <div v-if="settings.last_tested_at" class="text-caption">
                        Ultimo test:
                        <span :class="settings.last_test_status === 'success' ? 'text-success' : 'text-error'">
                            <v-icon
                                :icon="settings.last_test_status === 'success' ? 'mdi-check-circle-outline' : 'mdi-close-circle-outline'"
                                size="x-small"
                            />
                            {{ formatDate(settings.last_tested_at) }}
                        </span>
                        <div class="text-grey mt-1">{{ settings.last_test_message }}</div>
                    </div>

                    <v-alert
                        v-if="testResult"
                        :type="testResult.status === 'success' ? 'success' : 'error'"
                        density="compact"
                        variant="tonal"
                        class="mt-3"
                        closable
                        @click:close="testResult = null"
                    >
                        {{ testResult.message }}
                        <span v-if="testResult.latency_ms"> - {{ testResult.latency_ms }}ms</span>
                        <span v-if="testResult.tokens_used"> - {{ testResult.tokens_used }} tokens</span>
                    </v-alert>
                </v-card-text>
            </v-card>

            <v-card v-if="settings.usage_this_month" variant="outlined" class="ai-panel mb-3">
                <v-card-text>
                    <div class="font-weight-medium mb-2">
                        Uso de este mes ({{ settings.usage_this_month.period }})
                    </div>
                    <v-row dense>
                        <v-col cols="6" sm="3">
                            <div class="text-caption text-grey">Llamadas</div>
                            <div class="text-h6">{{ settings.usage_this_month.total_calls }}</div>
                        </v-col>
                        <v-col cols="6" sm="3">
                            <div class="text-caption text-grey">Exitosas / Fallidas</div>
                            <div class="text-h6">
                                <span class="text-success">{{ settings.usage_this_month.success }}</span> /
                                <span class="text-error">{{ settings.usage_this_month.failed }}</span>
                            </div>
                        </v-col>
                        <v-col cols="6" sm="3">
                            <div class="text-caption text-grey">Tokens totales</div>
                            <div class="text-h6">{{ formatNumber(settings.usage_this_month.tokens_total) }}</div>
                        </v-col>
                        <v-col cols="6" sm="3">
                            <div class="text-caption text-grey">Costo estimado</div>
                            <div class="text-h6">${{ settings.usage_this_month.cost_estimate_usd }} USD</div>
                        </v-col>
                    </v-row>
                    <div class="text-caption text-grey mt-2">
                        Estimado con precios publicos de referencia de DeepSeek. El cobro real puede variar.
                    </div>
                </v-card-text>
            </v-card>

            <div class="config-actions">
                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" :loading="saving" @click="save">
                    <v-icon start>mdi-content-save-outline</v-icon>
                    Guardar configuracion
                </v-btn>
            </div>
        </div>

        <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000">
            {{ snackbar.text }}
        </v-snackbar>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import ConfiguracionService from '@/services/ConfiguracionService'

const settings = ref({})
const apiKeyInput = ref('')
const showKey = ref(false)
const loading = ref(true)
const saving = ref(false)
const testing = ref(false)
const testResult = ref(null)
const snackbar = reactive({ show: false, color: 'success', text: '' })

onMounted(() => load())

async function load() {
    try {
        loading.value = true
        const response = await ConfiguracionService.getAiSettings()
        settings.value = response.data.data
    } catch (error) {
        notify('error', 'Error al cargar: ' + getErrorMessage(error))
    } finally {
        loading.value = false
    }
}

async function save() {
    try {
        saving.value = true
        const payload = {
            default_model: settings.value.default_model,
            is_enabled: settings.value.is_enabled,
        }

        if (apiKeyInput.value && apiKeyInput.value.trim() !== '') {
            payload.api_key = apiKeyInput.value.trim()
        }

        await ConfiguracionService.saveAiSettings(payload)
        apiKeyInput.value = ''
        await load()
        notify('success', 'Configuracion guardada')
    } catch (error) {
        notify('error', 'Error al guardar: ' + getErrorMessage(error))
    } finally {
        saving.value = false
    }
}

async function testConnection() {
    try {
        testing.value = true
        testResult.value = null
        const response = await ConfiguracionService.testAiSettings()
        testResult.value = response.data
        await load()
    } catch (error) {
        testResult.value = error.response?.data || { status: 'error', message: getErrorMessage(error) }
        await load()
    } finally {
        testing.value = false
    }
}

function formatDate(iso) {
    if (!iso) {
        return '-'
    }

    return new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' })
}

function formatNumber(value) {
    return new Intl.NumberFormat('es-MX').format(value || 0)
}

function getErrorMessage(error) {
    return error.response?.data?.message || error.message || 'Error desconocido'
}

function notify(color, text) {
    snackbar.color = color
    snackbar.text = text
    snackbar.show = true
}
</script>

<style scoped>
.ai-loading {
    align-items: center;
    display: flex;
    justify-content: center;
    min-height: 220px;
}

.ai-panel {
    border-color: rgba(18, 139, 126, 0.18);
}

.ai-row {
    align-items: center;
    display: flex;
    gap: 16px;
}

@media (max-width: 640px) {
    .ai-row {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<template>
    <div class="bpn-tab">
        <div class="bpn-header">
            <p class="text-body-2 text-grey mb-0">
                Gestiona los numeros de WhatsApp Business conectados a Sichat. Cada flujo se
                asigna a un numero; el webhook enruta los mensajes segun el numero que los recibio.
            </p>
            <v-btn class="sichat-primary-action" rounded="lg" size="small" elevation="0" @click="openCreateDialog">
                <v-icon start>mdi-plus</v-icon>
                Agregar numero
            </v-btn>
        </div>

        <div v-if="loading" class="bpn-loading">
            <v-progress-circular indeterminate color="sibot" />
        </div>

        <template v-else>
            <v-card
                v-for="n in numbers"
                :key="n.id"
                variant="outlined"
                class="bpn-panel mb-3"
            >
                <v-card-text>
                    <div class="bpn-row">
                        <v-icon icon="mdi-whatsapp" color="success" size="large" />
                        <div class="bpn-info">
                            <div class="bpn-title">
                                <span class="font-weight-medium">{{ n.label }}</span>
                                <v-chip v-if="n.is_primary" size="x-small" color="primary" variant="tonal" class="ml-2">
                                    Principal
                                </v-chip>
                                <v-chip
                                    size="x-small"
                                    :color="n.is_active ? 'success' : 'grey'"
                                    variant="tonal"
                                    class="ml-1"
                                >
                                    {{ n.is_active ? 'Activo' : 'Inactivo' }}
                                </v-chip>
                            </div>
                            <div class="text-body-2">
                                {{ n.display_number }} &middot; Phone ID: {{ n.phone_number_id }}
                            </div>
                            <div class="text-caption text-grey">
                                {{ n.flows_count }} flujos &middot; {{ n.messages_count }} mensajes
                                <span v-if="n.last_message_at"> &middot; Ultimo: {{ formatDate(n.last_message_at) }}</span>
                            </div>
                        </div>
                        <v-spacer />
                        <div class="bpn-actions">
                            <v-btn
                                size="small"
                                variant="text"
                                icon="mdi-connection"
                                :loading="testingId === n.id"
                                title="Probar conexion"
                                @click="testNumber(n)"
                            />
                            <v-btn size="small" variant="text" icon="mdi-pencil" @click="openEditDialog(n)" />
                            <v-btn
                                size="small"
                                variant="text"
                                icon="mdi-delete"
                                color="error"
                                @click="confirmDelete(n)"
                            />
                        </div>
                    </div>
                </v-card-text>
            </v-card>

            <v-alert v-if="numbers.length === 0" type="info" variant="tonal">
                No hay numeros configurados. Agrega tu primer numero de WhatsApp para empezar.
            </v-alert>
        </template>

        <!-- Dialog crear/editar -->
        <v-dialog v-model="dialog.open" max-width="700" persistent>
            <v-card>
                <v-card-title class="d-flex align-center">
                    <v-icon icon="mdi-whatsapp" color="success" class="mr-2" />
                    {{ dialog.mode === 'create' ? 'Agregar numero' : 'Editar numero' }}
                </v-card-title>
                <v-card-text>
                    <v-row>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.label"
                                label="Etiqueta interna"
                                placeholder="Ventas, Soporte, Cobranza..."
                                density="compact"
                                variant="outlined"
                                :error-messages="formErrors.label"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.display_number"
                                label="Numero visible"
                                placeholder="+52 614 111 1111"
                                density="compact"
                                variant="outlined"
                                :error-messages="formErrors.display_number"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.phone_number_id"
                                label="Phone Number ID (Meta)"
                                density="compact"
                                variant="outlined"
                                hint="ID que Meta entrega al registrar el numero"
                                persistent-hint
                                :error-messages="formErrors.phone_number_id"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.whatsapp_business_account_id"
                                label="WhatsApp Business Account ID (opcional)"
                                density="compact"
                                variant="outlined"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.app_id"
                                label="App ID (opcional)"
                                density="compact"
                                variant="outlined"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.api_version"
                                label="API Version"
                                placeholder="v20.0"
                                density="compact"
                                variant="outlined"
                            />
                        </v-col>
                        <v-col cols="12">
                            <v-text-field
                                v-model="form.access_token"
                                label="Token de acceso"
                                :type="showToken ? 'text' : 'password'"
                                :append-inner-icon="showToken ? 'mdi-eye-off' : 'mdi-eye'"
                                density="compact"
                                variant="outlined"
                                :error-messages="formErrors.access_token"
                                @click:append-inner="showToken = !showToken"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.verify_token"
                                label="Verify Token (opcional)"
                                :type="showVerify ? 'text' : 'password'"
                                :append-inner-icon="showVerify ? 'mdi-eye-off' : 'mdi-eye'"
                                density="compact"
                                variant="outlined"
                                @click:append-inner="showVerify = !showVerify"
                            />
                        </v-col>
                        <v-col cols="12" md="3">
                            <v-switch
                                v-model="form.is_active"
                                label="Activo"
                                color="success"
                                density="compact"
                                hide-details
                                inset
                            />
                        </v-col>
                        <v-col cols="12" md="3">
                            <v-switch
                                v-model="form.is_primary"
                                label="Principal"
                                color="primary"
                                density="compact"
                                hide-details
                                inset
                            />
                        </v-col>
                    </v-row>

                    <v-alert v-if="dialog.error" type="error" variant="tonal" class="mt-3" closable>
                        {{ dialog.error }}
                    </v-alert>
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" :disabled="saving" @click="dialog.open = false">Cancelar</v-btn>
                    <v-btn color="sibot" :loading="saving" @click="save">
                        {{ dialog.mode === 'create' ? 'Crear' : 'Guardar' }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Dialog confirmar eliminar -->
        <v-dialog v-model="deleteDialog.open" max-width="500">
            <v-card>
                <v-card-title>Eliminar numero?</v-card-title>
                <v-card-text>
                    Seguro que quieres eliminar <strong>{{ deleteDialog.number?.label }}</strong>?
                    Esta accion no se puede deshacer. Si hay flujos asociados, primero debes reasignarlos.
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="deleteDialog.open = false">Cancelar</v-btn>
                    <v-btn color="error" :loading="deleting" @click="doDelete">Eliminar</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000">
            {{ snackbar.text }}
        </v-snackbar>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import BotPhoneNumberService from '@/services/BotPhoneNumberService';

const numbers = ref([]);
const loading = ref(true);
const saving = ref(false);
const deleting = ref(false);
const testingId = ref(null);
const showToken = ref(false);
const showVerify = ref(false);
const formErrors = ref({});

const dialog = reactive({ open: false, mode: 'create', error: null });
const deleteDialog = reactive({ open: false, number: null });
const snackbar = reactive({ show: false, color: 'success', text: '' });

const emptyForm = () => ({
    id: null,
    label: '',
    display_number: '',
    phone_number_id: '',
    whatsapp_business_account_id: '',
    app_id: '',
    access_token: '',
    verify_token: '',
    api_version: 'v20.0',
    is_active: true,
    is_primary: false,
});
const form = ref(emptyForm());

onMounted(() => load());

async function load() {
    loading.value = true;
    try {
        const { data } = await BotPhoneNumberService.list();
        numbers.value = data.data;
    } catch (e) {
        notify('error', 'Error al cargar: ' + getErrorMessage(e));
    } finally {
        loading.value = false;
    }
}

function openCreateDialog() {
    form.value = emptyForm();
    formErrors.value = {};
    showToken.value = false;
    showVerify.value = false;
    dialog.mode = 'create';
    dialog.error = null;
    dialog.open = true;
}

function openEditDialog(n) {
    form.value = {
        ...emptyForm(),
        ...n,
        access_token: n.access_token ?? '',
        verify_token: n.verify_token ?? '',
    };
    formErrors.value = {};
    showToken.value = false;
    showVerify.value = false;
    dialog.mode = 'edit';
    dialog.error = null;
    dialog.open = true;
}

async function save() {
    saving.value = true;
    formErrors.value = {};
    dialog.error = null;
    try {
        const payload = { ...form.value };
        // En edicion, un campo de secreto vacio significa "mantener el actual":
        // no se envia para que el backend no lo sobreescriba con vacio.
        if (dialog.mode === 'edit' && !payload.access_token) {
            delete payload.access_token;
        }
        if (dialog.mode === 'edit' && !payload.verify_token) {
            delete payload.verify_token;
        }
        if (dialog.mode === 'create') {
            await BotPhoneNumberService.create(payload);
        } else {
            await BotPhoneNumberService.update(form.value.id, payload);
        }
        dialog.open = false;
        await load();
        notify('success', 'Guardado');
    } catch (e) {
        if (e.response?.status === 422) {
            formErrors.value = e.response.data.errors || {};
            dialog.error = e.response.data.message || 'Error de validacion';
        } else {
            dialog.error = getErrorMessage(e);
        }
    } finally {
        saving.value = false;
    }
}

function confirmDelete(n) {
    deleteDialog.number = n;
    deleteDialog.open = true;
}

async function doDelete() {
    if (!deleteDialog.number) return;
    deleting.value = true;
    try {
        await BotPhoneNumberService.delete(deleteDialog.number.id);
        deleteDialog.open = false;
        await load();
        notify('success', 'Eliminado');
    } catch (e) {
        notify('error', getErrorMessage(e));
    } finally {
        deleting.value = false;
    }
}

async function testNumber(n) {
    testingId.value = n.id;
    try {
        const { data } = await BotPhoneNumberService.test(n.id);
        notify('success', `${data.message} - ${data.meta_data?.verified_name || ''}`);
    } catch (e) {
        notify('error', e.response?.data?.message || 'Error al probar');
    } finally {
        testingId.value = null;
    }
}

function formatDate(iso) {
    if (!iso) return '-';
    return new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
}

function getErrorMessage(error) {
    return error.response?.data?.message || error.message || 'Error desconocido';
}

function notify(color, text) {
    snackbar.color = color;
    snackbar.text = text;
    snackbar.show = true;
}
</script>

<style scoped>
.bpn-loading {
    align-items: center;
    display: flex;
    justify-content: center;
    min-height: 220px;
}

.bpn-header {
    align-items: center;
    display: flex;
    gap: 16px;
    margin-bottom: 18px;
}

.bpn-panel {
    border-color: rgba(18, 139, 126, 0.18);
}

.bpn-row {
    align-items: center;
    display: flex;
    gap: 14px;
}

.bpn-info {
    min-width: 0;
}

.bpn-title {
    align-items: center;
    display: flex;
}

.bpn-actions {
    display: flex;
    flex-shrink: 0;
}

@media (max-width: 640px) {
    .bpn-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .bpn-row {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

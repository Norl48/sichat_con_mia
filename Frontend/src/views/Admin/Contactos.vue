<script setup>
import { ref, onMounted, computed, watch } from 'vue'
import { showErrorDialogTemprary, showSuccessDialog, showDataTableDeleteConfirmDialog } from '@/Utils/Dialogs.js'
import ContactosService from '@/services/ContactosService';
import GruposService from '@/services/GruposService';
import SendTemplate from '@/components/General/SendTemplate.vue'
import { required, maxLength, email, phoneNumber } from '@/Utils/Rules'
import GruposContactos from './GruposContactos.vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router';

const route = useRoute();
const isContactosRoute = computed(() => route.name === 'Contactos');

const { t, locale } = useI18n()
onMounted(() => {
    loadContactos()
})

const headers = [
    { title: t('message.name'), key: 'name', align: 'center' },
    { title: t('message.cellphone'), key: 'phone', align: 'center' },
    { title: t('message.group'), key: 'group_name', align: 'center' },
    { title: t('message.actions'), key: 'acciones', align: 'center' },
]

const grupos = ref([])
const dialog = ref(false)
const dialogCampaign = ref(false)
const dialogGrupos = ref(false)
const contacto = ref({})
const search = ref(null)
const contactos = ref([])
const loading = ref(false)
const form = ref(null)
const isEdit = ref(false)
const selectedContact = ref(null)
const pagination = ref({
    current_page: 1,
    last_page: 5,
    total: 0,
    per_page: 10
});

const closeDialogGrupos = () => {
    dialogGrupos.value = false;
};

const loadContactos = async (page = 1) => {
    loading.value = true

    try {
        const response = await ContactosService.getAll(page, search.value);

        contactos.value = response.data.dataset.data;
        pagination.value.current_page = response.data.dataset.current_page;
        pagination.value.last_page = response.data.dataset.last_page;
        pagination.value.total = response.data.dataset.total;
    } catch (e) {
        console.log(e);
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}


const loadGrupos = async () => {
    loading.value = true
    try {
        const response = await GruposService.getAll();
        grupos.value = await response.data.dataset
    } catch (e) {
        console.log(e);
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

const formatPhoneNumber = (phone) => {
    if (phone.startsWith('521')) {
        return phone.substring(3);
    }
    return phone;
}

const updateOrNewContacto = (item) => {
    if (item) {
        isEdit.value = true;
        contacto.value = { ...item };

        if (contacto.value.phone.startsWith('521')) {
            contacto.value.phone = contacto.value.phone.substring(3);
        }

        if (contacto.value.group_id) {
            contacto.value.group_id = parseInt(contacto.value.group_id);
        }
    } else {
        isEdit.value = false;
        contacto.value = { name: null, phone: null };
    }
    dialog.value = true;
};

const postOrPutContacto = async () => {
    const { valid } = await form.value.validate()
    if (!valid) return

    try {
        if (contacto.value.id) {
            const response = await ContactosService.edit(contacto.value.id, contacto.value)
        } else {
            const response = await ContactosService.create(contacto.value)
            dialog.value = false
        }
        loadContactos()
        showSuccessDialog(t('message.savedsuccessfully'))
    } catch (e) {
        console.log(e);
        showErrorDialogTemprary(e)
    }
}

const deleteContacto = async (item) => {
    try {
        const confirm = await showDataTableDeleteConfirmDialog()
        if (confirm) {
            dialog.value = false
            await ContactosService.delete(item.id)
            loadContactos()
            showSuccessDialog("Eliminado correctamente")
        }
    } catch (e) {
        showErrorDialogTemprary(e)
    }
}

const closeDialog = async () => {
    const confirm = await showCloseConfirmDialog()
    if (confirm) dialog.value = false
}

const closeDialogEmit = () => {
    dialogCampaign.value = false;
}

const enviarTemplate = (contact) => {
    selectedContact.value = contact // Guardar el contacto seleccionado
    dialogCampaign.value = true
}

const fileInput = ref(null);

// Watcher para la paginación
watch(() => pagination.value.current_page, (newPage) => {
    loadContactos(newPage);
});

watch(() => search.value, () => {
    loadContactos()
});

onMounted(() => {
    loadGrupos()
})
</script>


<template>
    <div class="page-shell" v-if="isContactosRoute">
        <header class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-card-account-phone-outline</v-icon>
                    Base de contactos
                </span>
                <h1>{{ $t('message.contacts') }}</h1>
                <p class="page-header-subtitle">Administra tus contactos, agrúpalos y envía plantillas individuales.</p>
            </div>
            <div class="page-header-actions">
                <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="loadContactos()">
                    <v-icon start>mdi-refresh</v-icon>
                    Actualizar
                </v-btn>
                <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="updateOrNewContacto()">
                    <v-icon start>mdi-account-plus-outline</v-icon>
                    {{ $t('message.newcontact') }}
                </v-btn>
            </div>
        </header>

        <section class="data-card">
            <div class="data-card__toolbar">
                <div class="data-card__toolbar-right" style="width: 100%;">
                    <v-text-field
                        v-model="search"
                        :placeholder="$t('message.searchcontact')"
                        prepend-inner-icon="mdi-magnify"
                        variant="outlined"
                        density="compact"
                        hide-details
                        rounded="lg"
                        clearable
                    />
                </div>
            </div>

            <v-data-table
                :items="contactos"
                :loading="loading"
                :headers="headers"
                :items-per-page="-1"
                hide-default-footer
                :mobile="$vuetify.display.mobile"
            >
                <template v-slot:loading>
                    <v-skeleton-loader type="table-row@5" />
                </template>
                <template v-slot:item.phone="{ item }">
                    {{ formatPhoneNumber(item.phone) }}
                </template>
                <template v-slot:item.acciones="{ item }">
                    <button class="action-btn action-btn--edit" type="button" @click="updateOrNewContacto(item)" aria-label="Editar">
                        <v-icon size="18">mdi-pencil-outline</v-icon>
                    </button>
                    <button class="action-btn action-btn--view" type="button" @click="enviarTemplate(item)" aria-label="Enviar plantilla">
                        <v-icon size="18">mdi-send-outline</v-icon>
                    </button>
                    <button class="action-btn action-btn--danger" type="button" @click="deleteContacto(item)" aria-label="Eliminar">
                        <v-icon size="18">mdi-trash-can-outline</v-icon>
                    </button>
                </template>
                <template v-slot:no-data>
                    <div class="empty-state">
                        <v-icon size="32" color="surface-variant">mdi-account-search-outline</v-icon>
                        <span>{{ $t('message.nodatafound') }}</span>
                    </div>
                </template>
            </v-data-table>

            <div class="contactos-pagination">
                <v-pagination
                    :total-visible="$vuetify.display.mobile ? 3 : 8"
                    :length="pagination.last_page"
                    v-model="pagination.current_page"
                    rounded="circle"
                />
            </div>
        </section>
    </div>

    <div v-else>
        <router-view></router-view>
    </div>

    <v-dialog max-width="600" v-model="dialog" class="sichat-dialog">
        <v-card>
            <div class="sichat-dialog-header">
                <div class="sichat-dialog-title">
                    {{ isEdit ? $t('message.editcontact') : $t('message.newcontact') }}
                </div>
                <v-btn icon variant="text" size="small" @click="dialog = false">
                    <v-icon>mdi-close</v-icon>
                </v-btn>
            </div>
            <div class="sichat-dialog-body">
                <v-form @submit.prevent="postOrPutContacto" ref="form">
                    <v-text-field
                        prepend-inner-icon="mdi-account-outline"
                        v-model="contacto.name"
                        :rules="[required, maxLength(255)].flat()"
                        :label="$t('message.contactname')"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        class="mb-3"
                    />
                    <v-text-field
                        prepend-inner-icon="mdi-cellphone"
                        v-model="contacto.phone"
                        :rules="[required, phoneNumber].flat()"
                        type="tel"
                        placeholder="XXX-XXX-XX-XX"
                        label="Teléfono sin código de área"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        class="mb-3"
                    />
                    <v-autocomplete
                        prepend-inner-icon="mdi-account-group-outline"
                        :label="$t('message.group')"
                        v-model="contacto.group_id"
                        item-value="id"
                        item-title="name"
                        :items="grupos"
                        clearable
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                    />
                    <v-btn :loading="loading" class="mt-4 sichat-primary-action" rounded="lg" block size="large" elevation="0" type="submit">
                        {{ $t('message.keep') }}
                    </v-btn>
                </v-form>
            </div>
        </v-card>
    </v-dialog>

    <v-dialog v-model="dialogGrupos" max-width="1000">
        <GruposContactos @closeDialog="closeDialogGrupos" />
    </v-dialog>

    <v-dialog v-model="dialogCampaign" persistent max-width="720" class="sichat-dialog">
        <v-card>
            <div class="sichat-dialog-header">
                <div class="sichat-dialog-title">
                    <v-icon size="20" class="me-2">mdi-send-outline</v-icon>
                    <span v-if="selectedContact">Enviar plantilla a {{ selectedContact.name }}</span>
                    <span v-else>Enviar plantilla</span>
                </div>
                <v-btn icon variant="text" size="small" @click="dialogCampaign = false">
                    <v-icon>mdi-close</v-icon>
                </v-btn>
            </div>
            <div class="sichat-dialog-body">
                <SendTemplate :contact="selectedContact" @closeDialogEmit="closeDialogEmit" />
            </div>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.swal2-container {
    z-index: 20000 !important;
}

.contactos-pagination {
    border-top: 1px solid var(--sichat-border);
    display: flex;
    justify-content: center;
    padding: var(--space-3);
}
</style>

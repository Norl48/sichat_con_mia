<script setup>
import { ref, computed, onMounted } from 'vue'
import DataTable from '@/components/General/DataTable.vue'
import { showErrorDialogTemprary, showSuccessDialog, showDataTableStatusConfirmDialog } from '@/Utils/Dialogs.js'
import ConsultorService from '@/services/ConsultorService'
import { required, maxLength, email } from '@/Utils/Rules'
import { useI18n } from 'vue-i18n'

const { t, locale } = useI18n()

const headers = [
    { title: t('message.name'), key: 'name', align: 'center' },
    { title: 'Email', key: 'email', align: 'center' },
    { title: t('message.actions'), key: 'acciones', align: 'center' },
]

const dialog = ref(false)
const administrador = ref({})
const administradores = ref([])
const loading = ref(false)
const form = ref(null)
const isEdit = ref(false)
const showPassword = ref(false)
const showActiveOnly = ref(true)

// Admin principal protegido: ID 1. No se puede desactivar/eliminar y solo se
// le cambia la contrasena (el backend lo refuerza; aqui es la guia visual).
const ADMIN_PROTEGIDO_ID = 1
const esAdminProtegido = (item) => Number(item?.id) === ADMIN_PROTEGIDO_ID
const editandoAdminProtegido = computed(() => isEdit.value && esAdminProtegido(administrador.value))

const loadAdministradores = async () => {
    loading.value = true

    try {
        const response = await ConsultorService.getAdministradores()
        administradores.value = response.data.dataset.map((administrador) => {

            administrador.estatusTable = administrador.estatus == 1
                ? t('message.active')
                : t('message.inactive')

            administrador.estatus = administrador.estatus == 1
            return administrador
        })
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

const updateOrNewAdmin = (item) => {
    if (item) {
        isEdit.value = true
        administrador.value = { ...item }
    } else {
        isEdit.value = false
        administrador.value = {}
    }
    dialog.value = true
}

const postOrPutConsultor = async () => {
    const { valid } = await form.value.validate()
    if (!valid) return

    try {
        administrador.value.isAdmin = true
        if (administrador.value.id) {
            await ConsultorService.put(administrador.value)
        } else {
            await ConsultorService.post(administrador.value)
        }
        dialog.value = false
        loadAdministradores()
        showSuccessDialog(t('message.savedsuccessfully'))
    } catch (e) {
        showErrorDialogTemprary(e)
    }
}


const darAltaBaja = async (item) => {
    try {
        const confirmMessage = item.estatus
            ? true
            : false
        const isConfirmed = await showDataTableStatusConfirmDialog(confirmMessage)
        if (isConfirmed) {
            item.estatus = !item.estatus

            const payload = {
                id: item.id,
                estatus: item.estatus
            }
            await ConsultorService.darAltaBaja(payload) // actualizar en la base de datos
            loadAdministradores()
            showSuccessDialog(item.estatus ? 'Consultor activado correctamente' : 'Consultor desactivado correctamente')
        }
    }
    catch (e) {
        console.log(e)
        showErrorDialogTemprary(e)
    }
}

function getSearchValue(object, string) {
    const parts = string.split('.')
    let value = object

    for (let i = 0; i < parts.length; i++) {
        if (value == null) return undefined
        value = value[parts[i]]
    }

    return value
}

const closeDialog = async () => {
    const confirm = await showCloseConfirmDialog()
    if (confirm) dialog.value = false
}

const permisosConsultor = [
    { value: "TODO", title: t('message.seenameandcellphone') },
    { value: "NOMBRE", title: t('message.seenameonly') },
    { value: "CELULAR", title: t('message.seeonlycellphone') },
    { value: "NADA", title: t('message.donotseecontactinformation') },
]
const estatusConsultor = [
    { value: true, title: t('message.active') },
    { value: false, title: t('message.inactive') },
]

const search = ref('')

const filteredAdministradores = computed(() => {
    return showActiveOnly.value
        ? administradores.value.filter(administrador => administrador.estatus)
        : administradores.value.filter(administrador => !administrador.estatus)
})

onMounted(() => {
    loadAdministradores()
})

</script>

<template>
    <div class="page-shell">
        <header class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-shield-account-outline</v-icon>
                    Seguridad
                </span>
                <h1>{{ $t('message.admins') }}</h1>
                <p class="page-header-subtitle">Gestiona las cuentas con permisos administrativos.</p>
            </div>
            <div class="page-header-actions">
                <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="loadAdministradores">
                    <v-icon start>mdi-refresh</v-icon>
                    Actualizar
                </v-btn>
                <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="updateOrNewAdmin()">
                    <v-icon start>mdi-shield-plus-outline</v-icon>
                    {{ $t('message.newAdmin') }}
                </v-btn>
            </div>
        </header>

        <section class="data-card">
            <div class="data-card__toolbar">
                <div class="data-card__toolbar-left">
                    <div class="filter-segmented">
                        <button type="button" :class="{ 'is-active': showActiveOnly }" @click="showActiveOnly = true">Activos</button>
                        <button type="button" :class="{ 'is-active': !showActiveOnly }" @click="showActiveOnly = false">Inactivos</button>
                    </div>
                </div>
                <div class="data-card__toolbar-right">
                    <v-text-field
                        v-model="search"
                        prepend-inner-icon="mdi-magnify"
                        placeholder="Buscar administrador…"
                        variant="outlined"
                        density="compact"
                        hide-details
                        rounded="lg"
                        clearable
                    />
                </div>
            </div>

            <v-data-table
                :items="filteredAdministradores"
                :search="search"
                :loading="loading"
                :headers="headers"
                :items-per-page="10"
                :items-per-page-options="[10, 25, 50]"
                :mobile="$vuetify.display.mobile"
            >
                <template v-slot:loading>
                    <v-skeleton-loader type="table-row@5" />
                </template>

                <template v-slot:item.acciones="{ item }">
                    <button class="action-btn action-btn--edit" type="button" @click="updateOrNewAdmin(item)" aria-label="Editar">
                        <v-icon size="18">mdi-pencil-outline</v-icon>
                    </button>
                    <button
                        v-if="!esAdminProtegido(item)"
                        type="button"
                        class="action-btn"
                        :class="item.estatus ? 'action-btn--danger' : 'action-btn--success'"
                        @click="darAltaBaja(item)"
                        :aria-label="item.estatus ? 'Dar de baja' : 'Dar de alta'"
                    >
                        <v-icon size="18">{{ item.estatus ? 'mdi-account-off-outline' : 'mdi-account-check-outline' }}</v-icon>
                    </button>
                    <span
                        v-else
                        class="action-btn"
                        v-tooltip="'Administrador principal: no se puede desactivar ni eliminar. Solo se cambia la contraseña.'"
                        aria-label="Administrador protegido"
                    >
                        <v-icon size="18" color="surface-variant">mdi-shield-lock-outline</v-icon>
                    </span>
                </template>

                <template v-slot:no-data>
                    <div class="empty-state">
                        <v-icon size="32" color="surface-variant">mdi-shield-search-outline</v-icon>
                        <span>No se encontraron administradores.</span>
                    </div>
                </template>
            </v-data-table>
        </section>

        <v-dialog max-width="640" v-model="dialog" class="sichat-dialog">
            <v-card>
                <div class="sichat-dialog-header">
                    <div class="sichat-dialog-title">
                        {{ isEdit ? $t('message.editAdmin') : $t('message.newAdmin') }}
                    </div>
                    <v-btn icon variant="text" size="small" @click="dialog = false">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </div>
                <div class="sichat-dialog-body">
                    <v-alert v-if="editandoAdminProtegido" type="info" variant="tonal" density="compact" class="mb-3">
                        Administrador principal: solo puedes cambiar la contraseña.
                    </v-alert>
                    <v-form @submit.prevent="postOrPutConsultor" ref="form">
                        <v-text-field
                            prepend-inner-icon="mdi-account-outline"
                            v-model="administrador.name"
                            :rules="[required, maxLength(255)].flat()"
                            label="Nombre"
                            :disabled="editandoAdminProtegido"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            class="mb-3"
                        />
                        <v-text-field
                            prepend-inner-icon="mdi-email-outline"
                            v-model="administrador.email"
                            :rules="[required, email].flat()"
                            type="email"
                            label="Email"
                            :disabled="editandoAdminProtegido"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            class="mb-3"
                        />
                        <v-text-field
                            v-model="administrador.pass"
                            :label="$t('message.password')"
                            :type="showPassword ? 'text' : 'password'"
                            prepend-inner-icon="mdi-lock-outline"
                            :rules="isEdit ? '' : required"
                            :append-inner-icon="showPassword ? 'mdi-eye' : 'mdi-eye-off'"
                            @click:append-inner="showPassword = !showPassword"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            class="mb-3"
                        />
                        <v-select
                            prepend-inner-icon="mdi-information-outline"
                            v-model="administrador.estatus"
                            label="Estatus"
                            :rules="required"
                            :items="estatusConsultor"
                            item-title="title"
                            item-value="value"
                            :disabled="editandoAdminProtegido"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                        />
                        <v-btn :loading="loading" class="mt-6 sichat-primary-action" rounded="lg" block size="large" elevation="0" type="submit">
                            {{ $t('message.keep') }}
                        </v-btn>
                    </v-form>
                </div>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.swal2-container {
    z-index: 999999;
}
</style>

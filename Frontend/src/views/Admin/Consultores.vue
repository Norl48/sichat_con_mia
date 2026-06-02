<script setup>
import { ref, computed, onMounted} from 'vue'
import DataTable from '@/components/General/DataTable.vue'
import { showErrorDialogTemprary, showSuccessDialog, showDataTableStatusConfirmDialog } from '@/Utils/Dialogs.js'
import ConsultorService from '@/services/ConsultorService'
import { required, maxLength, email } from '@/Utils/Rules'
import { useI18n } from 'vue-i18n'
import MicrosipResourceSelect from '@/components/FlowBuilder/properties/shared/MicrosipResourceSelect.vue'

const { t, locale } = useI18n()

const headers = [
    { title: t('message.name'), key: 'name', align: 'center' },
    { title: 'Email', key: 'email', align: 'center' },
    { title: t('message.description'), key: 'descripcion', align: 'center' },
    { title: t('message.permission'), key: 'permisoTable', align: 'center' },
    { title: t('message.actions'), key: 'acciones', align: 'center' },
]

const dialog = ref(false)
const consultor = ref({})
const consultores = ref([])
const loading = ref(false)
const form = ref(null)
const isEdit = ref(false)
const showPassword = ref(false)
const showActiveOnly = ref(true)

const loadConsultores = async () => {
    loading.value = true

    try {
        const response = await ConsultorService.get()
        consultores.value = response.data.dataset.map((consultor) => {
            consultor.permisoTable = consultor.permiso == 'TODO'
                ? t('message.youcanseeeverythingaboutthecontact')
                : consultor.permiso == 'NOMBRE'
                    ? t('message.youcanseeonlythecontactname')
                    : consultor.permiso == 'CELULAR'
                        ? t('message.youcanseeonlycellphone')
                        : consultor.permiso == 'NADA'
                            ? t('message.youcannotseecontactinformation')
                            : t('message.unknownpermission')

            consultor.estatusTable = consultor.estatus == 1
                ? t('message.active')
                : t('message.inactive')

            consultor.estatus = consultor.estatus == 1
            return consultor
        })
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

const updateOrNewConsultor = (item) => {
    if (item) {
        isEdit.value = true
        consultor.value = { ...item }
    } else {
        isEdit.value = false
        consultor.value = {}
    }
    dialog.value = true
}

const postOrPutConsultor = async () => {
    const { valid } = await form.value.validate()
    if (!valid) return

    try {
        consultor.value.isAdmin = false
        if (consultor.value.id) {
            await ConsultorService.put(consultor.value)
        } else {
            await ConsultorService.post(consultor.value)
            dialog.value = false
        }
        loadConsultores()
        showSuccessDialog(t('message.savedsuccessfully'))
    } catch (e) {
        showErrorDialogTemprary(e)
    }
}

const deleteConsultor = async (item) => {
    try {
        dialog.value = false
        const payload = { id: parseInt(item.id) }
        await ConsultorService.delete(payload)
        loadConsultores()
        showSuccessDialog(t('message.successfullyremoved'))
    } catch (e) {
        console.log(e)
        showErrorDialogTemprary(e)
    }
}

const darAltaBaja = async (item) => {
    try{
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
        loadConsultores()  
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

const filteredConsultores = computed(() => {
    return showActiveOnly.value
        ? consultores.value.filter(consultor => consultor.estatus)
        : consultores.value.filter(consultor => !consultor.estatus)
})

onMounted(() => {
    loadConsultores()
})

</script>

<template>
    <div class="page-shell">
        <header class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-account-tie-outline</v-icon>
                    Equipo
                </span>
                <h1>{{ $t('message.consultants') }}</h1>
                <p class="page-header-subtitle">Administra a los consultores que atienden las conversaciones.</p>
            </div>
            <div class="page-header-actions">
                <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="loadConsultores">
                    <v-icon start>mdi-refresh</v-icon>
                    Actualizar
                </v-btn>
                <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="updateOrNewConsultor()">
                    <v-icon start>mdi-account-plus</v-icon>
                    {{ $t('message.newconsultant') }}
                </v-btn>
            </div>
        </header>

        <section class="data-card">
            <div class="data-card__toolbar">
                <div class="data-card__toolbar-left">
                    <div class="filter-segmented">
                        <button type="button" :class="{ 'is-active': showActiveOnly }" @click="showActiveOnly = true">
                            Activos
                        </button>
                        <button type="button" :class="{ 'is-active': !showActiveOnly }" @click="showActiveOnly = false">
                            Inactivos
                        </button>
                    </div>
                </div>
                <div class="data-card__toolbar-right">
                    <v-text-field
                        v-model="search"
                        prepend-inner-icon="mdi-magnify"
                        placeholder="Buscar consultor…"
                        variant="outlined"
                        density="compact"
                        hide-details
                        rounded="lg"
                        clearable
                    />
                </div>
            </div>

            <v-data-table
                :items="filteredConsultores"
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
                    <button class="action-btn action-btn--edit" type="button" @click="updateOrNewConsultor(item)" :aria-label="$t('message.edit') || 'Editar'">
                        <v-icon size="18">mdi-pencil-outline</v-icon>
                    </button>
                    <button
                        type="button"
                        class="action-btn"
                        :class="item.estatus ? 'action-btn--danger' : 'action-btn--success'"
                        @click="darAltaBaja(item)"
                        :aria-label="item.estatus ? 'Dar de baja' : 'Dar de alta'"
                    >
                        <v-icon size="18">{{ item.estatus ? 'mdi-account-off-outline' : 'mdi-account-check-outline' }}</v-icon>
                    </button>
                </template>

                <template v-slot:no-data>
                    <div class="empty-state">
                        <v-icon size="32" color="surface-variant">mdi-account-search-outline</v-icon>
                        <span>No se encontraron consultores.</span>
                    </div>
                </template>
            </v-data-table>
        </section>

        <v-dialog max-width="700" v-model="dialog" class="sichat-dialog">
            <v-card>
                <div class="sichat-dialog-header">
                    <div class="sichat-dialog-title">
                        {{ isEdit ? $t('message.editconsultant') : $t('message.newconsultant') }}
                    </div>
                    <v-btn icon variant="text" size="small" @click="dialog = false">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </div>
                <div class="sichat-dialog-body">
                    <v-form @submit.prevent="postOrPutConsultor" ref="form">
                        <v-text-field
                            prepend-inner-icon="mdi-account-outline"
                            v-model="consultor.name"
                            :rules="[required, maxLength(255)].flat()"
                            :label="$t('message.consultantname')"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            class="mb-3"
                        />
                        <v-text-field
                            prepend-inner-icon="mdi-email-outline"
                            v-model="consultor.email"
                            :rules="[required, email].flat()"
                            type="email"
                            :label="$t('message.consultantemail')"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            class="mb-3"
                        />
                        <v-text-field
                            v-model="consultor.pass"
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
                        <v-text-field
                            prepend-inner-icon="mdi-text-short"
                            v-model="consultor.descripcion"
                            :label="$t('message.consultantdescription')"
                            :rules="maxLength(72)"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            class="mb-3"
                        />
                        <v-select
                            prepend-inner-icon="mdi-shield-key-outline"
                            v-model="consultor.permiso"
                            :label="$t('message.consultantpermissions')"
                            :rules="required"
                            :items="permisosConsultor"
                            item-title="title"
                            item-value="value"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            class="mb-3"
                        />
                        <v-select
                            prepend-inner-icon="mdi-information-outline"
                            v-model="consultor.estatus"
                            :label="$t('message.consultantstatus')"
                            :rules="required"
                            :items="estatusConsultor"
                            item-title="title"
                            item-value="value"
                            variant="outlined"
                            density="comfortable"
                            rounded="lg"
                            class="mb-3"
                        />
                        <MicrosipResourceSelect
                            :model-value="consultor.vendedor_microsip_id || null"
                            endpoint="/microsip/vendedores"
                            label="Vendedor Microsip (opcional)"
                            icon="mdi-account-tie"
                            item-title="nombre"
                            item-value="vendedorId"
                            hint="Si se asigna, este vendedor se usa en los pedidos generados por este consultor."
                            persistent-hint
                            clearable
                            @update:model-value="consultor.vendedor_microsip_id = $event || null"
                        />
                        <v-btn
                            :loading="loading"
                            class="mt-6 sichat-primary-action"
                            rounded="lg"
                            block
                            size="large"
                            elevation="0"
                            type="submit"
                        >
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
    z-index: 100000;
}
</style>

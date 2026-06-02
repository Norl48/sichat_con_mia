<script setup>
import { ref, onMounted } from 'vue'
import { showErrorDialogTemprary, showSuccessDialog, showDataTableDeleteConfirmDialog } from '@/Utils/Dialogs.js'
import GruposService from '@/services/GruposService'
import { required, maxLength } from '@/Utils/Rules'
import { useI18n } from 'vue-i18n'
import { anchoPantalla, tamañoTitulos } from '@/Utils/Helpers';

const { t } = useI18n()

const emit = defineEmits(['closeDialog']) 

const closeDialog = () => {
    emit('closeDialog')
};

const dialog = ref(false)
const grupo = ref({})
const grupos = ref([])
const loading = ref(false)
const form = ref(null)
const isEdit = ref(false)
const search = ref('')

const headers = [
    { title: t('message.contactname'), key: 'name', align: 'center' },
    { title: t('message.actions'), key: 'acciones', align: 'center' },
]

onMounted(() => {
    loadGrupos()
})

const loadGrupos = async () => {
    loading.value = true
    try {
        const response = await GruposService.getAll()
        grupos.value = response.data.dataset
    } catch (e) {
        console.error(e)
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

const updateOrNewGrupo = (item) => {
    console.log(item);
    if (item != null) {
        isEdit.value = true
        grupo.value = { ...item }
    } else {
        isEdit.value = false
        grupo.value = { name: '', description: '' }
    }
    dialog.value = true
}

const postOrPutGrupo = async () => {
    const { valid } = await form.value.validate()
    if (!valid) return

    try {
        if (grupo.value.id) {
            await GruposService.put(grupo.value.id, grupo.value)
        } else {
            await GruposService.post(grupo.value)
        }
        dialog.value = false
        loadGrupos()
        showSuccessDialog(t('message.savedsuccessfully'))
    } catch (e) {
        showErrorDialogTemprary(e)
    }
}

const deleteGrupo = async (item) => {

    closeDialog()

    const isConfirmed = await showDataTableDeleteConfirmDialog()
    if (!isConfirmed) return

    try {
        await GruposService.delete(item.id)
        loadGrupos()
        showSuccessDialog(t('message.successfullyremoved'))
    } catch (e) {
        showErrorDialogTemprary(e)
    }
}

const getSearchValue = (object, string) => {
    const parts = string.split('.')
    let value = object
    for (let part of parts) {
        if (!value) return undefined
        value = value[part]
    }
    return value
}

</script>

<template>
    <div class="page-shell">
        <header class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-account-group-outline</v-icon>
                    Segmentación
                </span>
                <h1>{{ $t('message.groups') }}</h1>
                <p class="page-header-subtitle">Organiza a tus contactos en grupos para enviar campañas dirigidas.</p>
            </div>
            <div class="page-header-actions">
                <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="loadGrupos">
                    <v-icon start>mdi-refresh</v-icon>
                    Actualizar
                </v-btn>
                <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="updateOrNewGrupo(null)">
                    <v-icon start>mdi-plus</v-icon>
                    {{ $t('message.newgroup') }}
                </v-btn>
            </div>
        </header>

        <section class="data-card">
            <div class="data-card__toolbar">
                <div class="data-card__toolbar-right" style="width: 100%;">
                    <v-text-field
                        v-model="search"
                        prepend-inner-icon="mdi-magnify"
                        placeholder="Buscar grupo…"
                        variant="outlined"
                        density="compact"
                        hide-details
                        rounded="lg"
                        clearable
                    />
                </div>
            </div>

            <v-data-table
                :items="grupos"
                :search="search"
                :loading="loading"
                :headers="headers"
                :items-per-page="10"
                :items-per-page-options="[10, 25, 50]"
            >
                <template v-slot:loading>
                    <v-skeleton-loader type="table-row@5" />
                </template>

                <template v-slot:item.acciones="{ item }">
                    <button class="action-btn action-btn--edit" type="button" @click="updateOrNewGrupo(item)" aria-label="Editar">
                        <v-icon size="18">mdi-pencil-outline</v-icon>
                    </button>
                    <button class="action-btn action-btn--danger" type="button" @click="deleteGrupo(item)" aria-label="Eliminar">
                        <v-icon size="18">mdi-trash-can-outline</v-icon>
                    </button>
                </template>

                <template v-slot:no-data>
                    <div class="empty-state">
                        <v-icon size="32" color="surface-variant">mdi-account-group-outline</v-icon>
                        <span>No hay grupos creados.</span>
                    </div>
                </template>
            </v-data-table>
        </section>

        <v-dialog max-width="500" v-model="dialog" class="sichat-dialog">
            <v-card>
                <div class="sichat-dialog-header">
                    <div class="sichat-dialog-title">
                        {{ isEdit ? $t('message.editgroup') : $t('message.newgroup') }}
                    </div>
                    <v-btn icon variant="text" size="small" @click="dialog = false">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </div>
                <div class="sichat-dialog-body">
                    <v-form ref="form" @submit.prevent="postOrPutGrupo">
                        <v-text-field
                            v-model="grupo.name"
                            :rules="[required, maxLength(255)].flat()"
                            :label="$t('message.groupname')"
                            prepend-inner-icon="mdi-account-group-outline"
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
    </div>
</template>

<style scoped>
.swal2-container {
    z-index: 20000 !important;
}
</style>

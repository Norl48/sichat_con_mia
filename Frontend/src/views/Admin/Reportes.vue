<script setup>
import { ref, onMounted, watch } from 'vue'
import ConsultorService from '@/services/ConsultorService';
import ContactosService from '@/services/ContactosService';
import CampaignService from '@/services/Plantilas-CampaniasService'
import axios from 'axios';
import { debounce } from 'lodash';
import { useI18n } from 'vue-i18n'
import { required } from '@/Utils/Rules'
import { showErrorDialogTemprary } from '@/Utils/Dialogs';
import { anchoPantalla, tamañoTitulos } from '@/Utils/Helpers';

const { t, locale } = useI18n()
const reporte = ref('')
const contactos = ref([])
const consultores = ref([])
const searchContactos = ref('');
const loading = ref(false)
const campaigns = ref()
const campaign = ref()
const form1 = ref(null)
const form2 = ref(null)
const form3 = ref(null)
const data = ref({
    tipo: null,
    contacto_id: null,
    usuario_id: null,
    fecha_inicio: null,
    fecha_fin: null
})

onMounted(() => {
    loadConsultores()
    loadContactos()
    loadCampaigns()
})

const loadCampaigns = async () => {
    loading.value = true
    try {
        const response = await CampaignService.getCampaigns()

        campaigns.value = await response.data.dataset ?? null
        console.log(campaigns.value);
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

const loadConsultores = async () => {
    loading.value = true

    try {
        const response = await ConsultorService.get();
        consultores.value = await response.data.dataset
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}

const loadContactos = async () => {
    loading.value = true
    try {
        const response = await ContactosService.getAllReportes();
        contactos.value = await response.data.dataset
    } catch (e) {
        showErrorDialogTemprary(e)
    } finally {
        loading.value = false
    }
}



const exportConversacion = async (formato) => {
    const { valid } = await form3.value.validate()
    if (!valid) return
    axios.post(`/exportar/conversaciones/${formato}`, data.value, {
        responseType: 'blob'
    })
        .then(response => {
            const url = window.URL.createObjectURL(new Blob([response.data]));
            const link = document.createElement('a');
            link.href = url;
            link.setAttribute('download',
                `conversaciones.${formato === 'excel' ? 'xlsx' : 'pdf'}`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        })
        .catch(error => {
            showErrorDialogTemprary(error)
        });
}
const exportCampaign = async (formato) => {
    const { valid } = await form1.value.validate()
    if (!valid) return

    axios.post(`/campaigns/report/${campaign.value}/${formato}`, {}, {
        responseType: 'blob'
    })
        .then(response => {
            const contentDisposition = response.headers['content-disposition'];
            const contentType = response.headers['content-type'];

            console.log('Content Disposition:', contentDisposition);
            console.log('Content Type:', contentType);

            const url = window.URL.createObjectURL(new Blob([response.data]));
            const link = document.createElement('a');
            link.href = url;
            link.setAttribute('download', `campaña.${formato === 'excel' ? 'xlsx' : 'pdf'}`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        })
        .catch(error => {
            showErrorDialogTemprary(error);
        });
};

const exportSurveys = async (formato) => {
    const { valid } = await form2.value.validate()
    console.log(valid);
    if (!valid) return

    axios.post(`/exportar/encuestas/${formato}`, data.value, {
        responseType: 'blob'
    })
        .then(response => {
            const url = window.URL.createObjectURL(new Blob([response.data]));
            const link = document.createElement('a');
            link.href = url;
            link.setAttribute('download',
                `encuesta.${formato === 'excel' ? 'xlsx' : 'pdf'}`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        })
        .catch(error => {
            showErrorDialogTemprary(error)
        });
}
</script>

<template>
    <div class="page-shell">
        <header class="page-header">
            <div class="page-header-text">
                <span class="sichat-brand-pill">
                    <v-icon size="14">mdi-chart-box-outline</v-icon>
                    Exportación
                </span>
                <h1>{{ $t('message.reports') }}</h1>
                <p class="page-header-subtitle">Genera reportes en PDF o Excel de encuestas, campañas y conversaciones.</p>
            </div>
        </header>

        <div class="report-type-tabs">
            <button
                type="button"
                class="report-tab"
                :class="{ 'is-active': reporte === 'Encuesta' }"
                :disabled="loading"
                @click="reporte = 'Encuesta'"
            >
                <v-icon size="20">mdi-poll</v-icon>
                <span>{{ $t('message.survey') }}</span>
            </button>
            <button
                type="button"
                class="report-tab"
                :class="{ 'is-active': reporte === 'Campaign' }"
                :disabled="loading"
                @click="reporte = 'Campaign'"
            >
                <v-icon size="20">mdi-bullhorn-outline</v-icon>
                <span>{{ $t('message.campaigns') }}</span>
            </button>
            <button
                type="button"
                class="report-tab"
                :class="{ 'is-active': reporte === 'Conversaciones' }"
                :disabled="loading"
                @click="reporte = 'Conversaciones'"
            >
                <v-icon size="20">mdi-message-text-outline</v-icon>
                <span>{{ $t('message.conversations') }}</span>
            </button>
        </div>

        <section v-if="reporte === 'Encuesta'" class="data-card report-form">
            <div class="report-form__header">
                <v-icon color="sibot">mdi-poll</v-icon>
                <h2>{{ $t('message.survey') }}</h2>
            </div>
            <v-form ref="form2" @submit.prevent="exportSurveys('pdf')" class="report-form__body">
                <div class="form-grid form-grid--2col">
                    <v-select
                        :items="[$t('message.peruser'), 'General']"
                        :label="$t('message.selectthetype')"
                        v-model="data.tipo"
                        :rules="required"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        prepend-inner-icon="mdi-filter-variant"
                    />
                    <v-autocomplete
                        v-if="data.tipo !== 'General'"
                        :items="consultores"
                        v-model="data.usuario_id"
                        label="Selecciona el consultor"
                        item-value="id"
                        item-title="name"
                        :rules="required"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        prepend-inner-icon="mdi-account-outline"
                    />
                </div>
                <div class="form-grid form-grid--2col">
                    <v-text-field
                        :label="$t('message.startdate')"
                        type="date"
                        v-model="data.fecha_inicio"
                        :rules="required"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        prepend-inner-icon="mdi-calendar-start"
                    />
                    <v-text-field
                        :label="$t('message.enddate')"
                        type="date"
                        v-model="data.fecha_fin"
                        :rules="required"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        prepend-inner-icon="mdi-calendar-end"
                    />
                </div>
                <div class="report-form__actions">
                    <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="exportSurveys('pdf')">
                        <v-icon start>mdi-file-pdf-box</v-icon>
                        {{ $t('message.exportpdf') }}
                    </v-btn>
                    <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="exportSurveys('excel')">
                        <v-icon start>mdi-microsoft-excel</v-icon>
                        {{ $t('message.exportexcel') }}
                    </v-btn>
                </div>
            </v-form>
        </section>

        <section v-if="reporte === 'Campaign'" class="data-card report-form">
            <div class="report-form__header">
                <v-icon color="sibot">mdi-bullhorn-outline</v-icon>
                <h2>Campañas</h2>
            </div>
            <v-form ref="form1" @submit.prevent="exportCampaign('pdf')" class="report-form__body">
                <v-autocomplete
                    :items="campaigns"
                    v-model="campaign"
                    :label="$t('message.selectthecampaign')"
                    item-value="id"
                    item-title="name"
                    :rules="required"
                    variant="outlined"
                    density="comfortable"
                    rounded="lg"
                    prepend-inner-icon="mdi-bullhorn-outline"
                />
                <div class="report-form__actions">
                    <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="exportCampaign('pdf')">
                        <v-icon start>mdi-file-pdf-box</v-icon>
                        {{ $t('message.exportpdf') }}
                    </v-btn>
                    <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="exportCampaign('excel')">
                        <v-icon start>mdi-microsoft-excel</v-icon>
                        {{ $t('message.exportexcel') }}
                    </v-btn>
                </div>
            </v-form>
        </section>

        <section v-if="reporte === 'Conversaciones'" class="data-card report-form">
            <div class="report-form__header">
                <v-icon color="sibot">mdi-message-text-outline</v-icon>
                <h2>{{ $t('message.conversations') }}</h2>
            </div>
            <v-form ref="form3" @submit.prevent="exportConversacion('pdf')" class="report-form__body">
                <div class="form-grid form-grid--2col">
                    <v-autocomplete
                        :items="consultores"
                        v-model="data.usuario_id"
                        label="Selecciona el consultor"
                        item-value="id"
                        item-title="name"
                        :rules="required"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        prepend-inner-icon="mdi-account-outline"
                    />
                    <v-autocomplete
                        v-model="data.contacto_id"
                        :label="$t('message.selectthecontact')"
                        item-value="id"
                        item-title="name"
                        :items="contactos"
                        :loading="loading"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        prepend-inner-icon="mdi-card-account-phone-outline"
                    />
                </div>
                <div class="form-grid form-grid--2col">
                    <v-text-field
                        :label="$t('message.startdate')"
                        type="date"
                        v-model="data.fecha_inicio"
                        :rules="required"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        prepend-inner-icon="mdi-calendar-start"
                    />
                    <v-text-field
                        :label="$t('message.enddate')"
                        type="date"
                        v-model="data.fecha_fin"
                        :rules="required"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        prepend-inner-icon="mdi-calendar-end"
                    />
                </div>
                <div class="report-form__actions">
                    <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="exportConversacion('pdf')">
                        <v-icon start>mdi-file-pdf-box</v-icon>
                        {{ $t('message.exportpdf') }}
                    </v-btn>
                    <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="exportConversacion('excel')">
                        <v-icon start>mdi-microsoft-excel</v-icon>
                        {{ $t('message.exportexcel') }}
                    </v-btn>
                </div>
            </v-form>
        </section>
    </div>
</template>

<style scoped>
.report-type-tabs {
    background: var(--sichat-surface);
    border: 1px solid var(--sichat-border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    display: grid;
    gap: var(--space-2);
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    padding: var(--space-2);
}

.report-tab {
    align-items: center;
    background: transparent;
    border: 1px solid transparent;
    border-radius: var(--radius-md);
    color: var(--sichat-muted);
    cursor: pointer;
    display: flex;
    font-size: var(--font-size-sm);
    font-weight: 700;
    gap: var(--space-2);
    justify-content: center;
    min-height: 56px;
    padding: 0 var(--space-4);
    transition: background-color var(--duration-base) var(--ease-out),
                color var(--duration-base) var(--ease-out),
                border-color var(--duration-base) var(--ease-out);
}

.report-tab:hover:not(:disabled):not(.is-active) {
    background: var(--sichat-surface-sunken);
    color: var(--sichat-ink);
}

.report-tab.is-active {
    background: var(--sichat-teal-soft);
    border-color: color-mix(in srgb, var(--sichat-teal) 30%, transparent);
    color: var(--sichat-teal-dark);
}

.report-tab:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.v-theme--dark .report-tab.is-active {
    color: #c9f4ec;
}

.report-form__header {
    align-items: center;
    border-bottom: 1px solid var(--sichat-border);
    display: flex;
    gap: var(--space-2);
    padding: var(--space-5);
}

.report-form__header h2 {
    color: var(--sichat-ink);
    font-size: var(--font-size-lg);
    font-weight: 800;
    letter-spacing: -0.01em;
    margin: 0;
}

.report-form__body {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    padding: var(--space-5);
}

.report-form__actions {
    border-top: 1px dashed var(--sichat-border);
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-3);
    justify-content: flex-end;
    padding-top: var(--space-4);
}

@media (max-width: 600px) {
    .report-form__actions {
        flex-direction: column-reverse;
    }
    .report-form__actions .v-btn {
        width: 100%;
    }
}
</style>

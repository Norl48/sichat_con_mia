<script setup>
import { ref, onMounted } from 'vue'
import { showErrorDialogTemprary } from '@/Utils/Dialogs.js'
import CampaignService from '@/services/Plantilas-CampaniasService'
import SendCampaign from '@/components/General/SendCampaign.vue'

const selectedDateTime = ref('')  // Variable para almacenar la fecha y hora seleccionadas
const search = ref('')
const searchInfo = ref('')
const campaigns = ref([])
const plantilla = ref({})
const dialog = ref(false)
const dialogInfo = ref(false)
const loadingInfo = ref(false)


const loading = ref(false)

const headers = [
  { title: 'Nombre de la campaña', key: 'name', align: 'center' },
  { title: 'Numero de contactos a los que se les envio', key: 'sended_to', align: 'center' },
  { title: 'Fecha y hora de envio', key: 'timestamp_for_delivery', align: 'center' },
  { title: 'Acciones', key: 'acciones', align: 'center' },
]
const headersInfo = [
  { title: 'Nombre de contacto', key: 'contact.name', align: 'center' },
  { title: 'Celular de contacto', key: 'contact.phone', align: 'center' },
  { title: 'Mensaje', key: 'value', align: 'center' },
  { title: 'Estatus', key: 'status', align: 'center' }
]


const formatDateTime = (datetime) => {
  if (!datetime) return '';

  const options = {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: 'numeric',
    minute: 'numeric',
    hour12: true // Para mostrar en formato de 12 horas (AM/PM)
  };

  const date = new Date(datetime);
  return new Intl.DateTimeFormat('es-MX', options).format(date); // Cambia 'es-MX' si necesitas otro idioma
}


const loadCampaigns = async () => {
  loading.value = true
  try {
    const response = await CampaignService.getCampaigns()
    console.log(response.data.dataset);
    if (response.data && response.data.dataset) {
      campaigns.value = response.data.dataset.map((campaign) => {
        campaign.timestamp_for_delivery = formatDateTime(campaign.timestamp_for_delivery); // Formatear fecha y hora

       /* campaign.messages.map((mess) => {
          if (mess.status == 1) mess.status = 'Enviado'
          if (mess.status == 2) mess.status = 'Enviado'
          if (mess.status == 3) mess.status = 'Entregado'
          if (mess.status == 4) mess.status = 'Leído'
          if (mess.status == 5) mess.status = 'Failed'
          return mess
        })*/
        return campaign
      })
    } else {
      showErrorDialogTemprary("No se encontraron campañas")
    }
  } catch (e) {
    showErrorDialogTemprary(e)
  } finally {
    loading.value = false
  }
}

const openInfo = async (item) => {
  dialogInfo.value = true

  try{
    loadingInfo.value = true
    console.log(item);
    const id = item.id
    const res =  await CampaignService.getInfoCampaign(id)
    console.log(res.data.dataset);
    
    plantilla.value = res.data.dataset
    plantilla.value.timestamp_for_delivery = formatDateTime(plantilla.value.timestamp_for_delivery);
    plantilla.value.messages.map((mess) => {
          if (mess.status == 1) mess.status = 'Enviado'
          if (mess.status == 2) mess.status = 'Enviado'
          if (mess.status == 3) mess.status = 'Entregado'
          if (mess.status == 4) mess.status = 'Leído'
          if (mess.status == 5) mess.status = 'Failed'
          return mess
        })
  }
  catch(e){
    showErrorDialogTemprary(e)
  }
  finally{
    loadingInfo.value = false
  }
}

onMounted(() => {
  loadCampaigns();
})

const closeDialogEmit = () => {
  dialog.value = false;
  loadCampaigns()
}
const cerrarDialogInfo = () => {
  dialogInfo.value = false;
  plantilla.value = []
}


</script>

<template>
  <div class="page-shell">
    <header class="page-header page-header--orange">
      <div class="page-header-text">
        <span class="sichat-brand-pill">
          <v-icon size="14">mdi-bullhorn-outline</v-icon>
          Difusión
        </span>
        <h1>Campañas</h1>
        <p class="page-header-subtitle">Envía plantillas masivas a grupos de contactos y mide su impacto.</p>
      </div>
      <div class="page-header-actions">
        <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="loadCampaigns">
          <v-icon start>mdi-refresh</v-icon>
          Actualizar
        </v-btn>
        <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="dialog = true">
          <v-icon start>mdi-plus</v-icon>
          Nueva campaña
        </v-btn>
      </div>
    </header>

    <section class="data-card">
      <div class="data-card__toolbar">
        <div class="data-card__toolbar-right" style="width: 100%;">
          <v-text-field
            v-model="search"
            prepend-inner-icon="mdi-magnify"
            placeholder="Buscar campaña…"
            variant="outlined"
            density="compact"
            hide-details
            rounded="lg"
            clearable
          />
        </div>
      </div>

      <v-data-table
        :loading="loading"
        :headers="headers"
        :items="campaigns"
        :search="search"
        sort-desc-icon="timestamp_for_delivery"
        :mobile="$vuetify.display.mobile"
      >
        <template v-slot:loading>
          <v-skeleton-loader type="table-row@5" />
        </template>
        <template v-slot:item.acciones="{ item }">
          <button
            class="action-btn action-btn--view"
            type="button"
            v-tooltip="{ text: 'Ver información de la campaña' }"
            @click="openInfo(item)"
            aria-label="Ver información"
          >
            <v-icon size="18">mdi-eye-outline</v-icon>
          </button>
        </template>
        <template v-slot:no-data>
          <div class="empty-state">
            <v-icon size="32" color="surface-variant">mdi-bullhorn-outline</v-icon>
            <span>Aún no hay campañas enviadas.</span>
          </div>
        </template>
      </v-data-table>
    </section>
  </div>

  <v-dialog v-model="dialog" persistent class="sichat-dialog" max-width="900">
    <v-card>
      <div class="sichat-dialog-header">
        <div class="sichat-dialog-title">Crear nueva campaña</div>
        <v-btn icon variant="text" size="small" @click="dialog = false">
          <v-icon>mdi-close</v-icon>
        </v-btn>
      </div>
      <div class="sichat-dialog-body">
        <SendCampaign @closeDialogEmit="closeDialogEmit()" />
      </div>
    </v-card>
  </v-dialog>

  <v-dialog v-model="dialogInfo" persistent max-width="100vw" max-height="100vh" class="sichat-dialog campaign-info-dialog">
    <v-skeleton-loader v-if="loadingInfo" type="table" height="90vh" />
    <v-card v-else class="campaign-info-card">
      <div class="sichat-dialog-header">
        <div class="sichat-dialog-title">
          <v-icon size="20" color="sibot" class="me-2">mdi-bullhorn-outline</v-icon>
          {{ plantilla.name }}
        </div>
        <v-btn icon variant="text" size="small" @click="cerrarDialogInfo()">
          <v-icon>mdi-close</v-icon>
        </v-btn>
      </div>

      <div class="sichat-dialog-body campaign-info-body">
        <div class="campaign-kpis">
          <article class="campaign-kpi">
            <div class="campaign-kpi-top">
              <span class="campaign-kpi-label">Plantilla</span>
              <div class="campaign-kpi-icon accent-orange">
                <v-icon size="18">mdi-file-document-outline</v-icon>
              </div>
            </div>
            <div class="campaign-kpi-value campaign-kpi-value--text">{{ plantilla.template_name }}</div>
            <div class="campaign-kpi-detail">{{ plantilla.timestamp_for_delivery }}</div>
          </article>

          <article class="campaign-kpi">
            <div class="campaign-kpi-top">
              <span class="campaign-kpi-label">Contactos</span>
              <div class="campaign-kpi-icon accent-blue">
                <v-icon size="18">mdi-card-account-phone-outline</v-icon>
              </div>
            </div>
            <div class="campaign-kpi-value">{{ plantilla.send }}</div>
            <div class="campaign-kpi-detail">
              {{ plantilla.total_contacts ? ((plantilla.send / plantilla.total_contacts) * 100).toFixed(2) : '0.00' }}% de tus contactos totales
            </div>
          </article>

          <article class="campaign-kpi">
            <div class="campaign-kpi-top">
              <span class="campaign-kpi-label">Entregado a</span>
              <div class="campaign-kpi-icon accent-teal">
                <v-icon size="18">mdi-truck-check-outline</v-icon>
              </div>
            </div>
            <div class="campaign-kpi-value">{{ plantilla.delivered_to }}</div>
            <div class="campaign-kpi-detail">
              {{ plantilla.send > 0 ? ((plantilla.sended_to / plantilla.send) * 100).toFixed(2) : '0.00' }}% de los que se enviaron
            </div>
          </article>

          <article class="campaign-kpi">
            <div class="campaign-kpi-top">
              <span class="campaign-kpi-label">Leído por</span>
              <div class="campaign-kpi-icon accent-green">
                <v-icon size="18">mdi-check-all</v-icon>
              </div>
            </div>
            <div class="campaign-kpi-value">
              {{ (plantilla.sended_to > 0 && plantilla.read_by >= 0) ? ((plantilla.read_by / plantilla.sended_to) * 100).toFixed(2) : '0.00' }}%
            </div>
            <div class="campaign-kpi-detail">
              {{ plantilla.read_by }} de {{ plantilla.sended_to }} lo leyeron
            </div>
          </article>
        </div>

        <section class="data-card">
          <div class="data-card__toolbar">
            <div class="data-card__toolbar-left">
              <strong class="campaign-messages-title">Mensajes enviados</strong>
            </div>
            <div class="data-card__toolbar-right">
              <v-text-field
                v-model="searchInfo"
                prepend-inner-icon="mdi-magnify"
                placeholder="Buscar mensaje…"
                variant="outlined"
                density="compact"
                hide-details
                rounded="lg"
                clearable
              />
            </div>
          </div>

          <v-data-table
            :items="plantilla.messages"
            :headers="headersInfo"
            :search="searchInfo"
            :mobile="$vuetify.display.mobile"
          >
            <template v-slot:item.status="{ item }">
              <span v-if="item.status === 'Enviado'" class="status-pill status-pill--info">
                <v-icon size="14">mdi-check</v-icon> Enviado
              </span>
              <span v-else-if="item.status === 'Entregado'" class="status-pill status-pill--teal">
                <v-icon size="14">mdi-check-all</v-icon> Entregado
              </span>
              <span v-else-if="item.status === 'Leído'" class="status-pill status-pill--success">
                <v-icon size="14">mdi-check-all</v-icon> Leído
              </span>
              <span v-else-if="item.status === 'Failed'" class="status-pill status-pill--danger">
                <v-icon size="14">mdi-alert-circle-outline</v-icon> Falló
              </span>
            </template>
            <template v-slot:no-data>
              <div class="empty-state">
                <v-icon size="32" color="surface-variant">mdi-message-text-outline</v-icon>
                <span>No se encontraron mensajes relacionados a la campaña.</span>
              </div>
            </template>
          </v-data-table>
        </section>
      </div>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.swal2-container {
  z-index: 10000;
}

.campaign-info-card {
  display: flex;
  flex-direction: column;
  height: 100vh;
}

.campaign-info-body {
  display: flex;
  flex-direction: column;
  flex: 1;
  gap: var(--space-5);
  overflow-y: auto;
}

.campaign-kpis {
  display: grid;
  gap: var(--space-4);
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
}

.campaign-kpi {
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: var(--space-5);
}

.campaign-kpi-top {
  align-items: flex-start;
  display: flex;
  gap: var(--space-3);
  justify-content: space-between;
}

.campaign-kpi-label {
  color: var(--sichat-muted);
  font-size: var(--font-size-xs);
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.campaign-kpi-icon {
  align-items: center;
  border-radius: var(--radius-md);
  color: #fff;
  display: inline-flex;
  height: 36px;
  justify-content: center;
  width: 36px;
}

.campaign-kpi-value {
  color: var(--sichat-ink);
  font-size: 1.8rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: 1;
}

.campaign-kpi-value--text {
  font-size: 1.05rem;
  word-break: break-word;
}

.campaign-kpi-detail {
  color: var(--sichat-muted);
  font-size: var(--font-size-sm);
  margin-top: auto;
}

.campaign-messages-title {
  color: var(--sichat-ink);
  font-size: var(--font-size-md);
  font-weight: 800;
}
</style>

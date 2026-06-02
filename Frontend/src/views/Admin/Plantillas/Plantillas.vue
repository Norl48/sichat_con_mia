<template>
  <div class="page-shell">
    <header class="page-header">
      <div class="page-header-text">
        <span class="sichat-brand-pill">
          <v-icon size="14">mdi-file-document-outline</v-icon>
          WhatsApp Business
        </span>
        <h1>Plantillas</h1>
        <p class="page-header-subtitle">Sincroniza y administra las plantillas aprobadas en Meta.</p>
      </div>
      <div class="page-header-actions">
        <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="fetchPlantillas">
          <v-icon start>mdi-cloud-sync-outline</v-icon>
          Sincronizar desde Meta
        </v-btn>
        <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="loadPlantillas">
          <v-icon start>mdi-refresh</v-icon>
          Recargar
        </v-btn>
        <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="openDialogCreate()">
          <v-icon start>mdi-plus</v-icon>
          Crear template
        </v-btn>
      </div>
    </header>

    <section class="data-card">
      <div class="data-card__toolbar">
        <div class="data-card__toolbar-right" style="width: 100%;">
          <v-text-field
            v-model="search"
            prepend-inner-icon="mdi-magnify"
            placeholder="Buscar plantilla…"
            variant="outlined"
            density="compact"
            hide-details
            rounded="lg"
            clearable
          />
        </div>
      </div>

      <v-data-table
        :items="plantillas"
        :search="search"
        :loading="loading"
        :headers="headers"
        :items-per-page="10"
        :items-per-page-options="[10, 25, 50]"
      >
        <template v-slot:loading>
          <v-skeleton-loader type="table-row@5" />
        </template>

        <template v-slot:item.estatus="{ item }">
          <span class="status-pill" :class="estatusPillClass(item.estatus)">{{ item.estatus }}</span>
        </template>

        <template v-slot:item.acciones="{ item }">
          <button class="action-btn action-btn--view" type="button" @click="previewTemplate(item)" aria-label="Vista previa">
            <v-icon size="18">mdi-eye-outline</v-icon>
          </button>
          <button class="action-btn action-btn--edit" type="button" @click="editarTemplate(item)" aria-label="Editar">
            <v-icon size="18">mdi-pencil-outline</v-icon>
          </button>
          <button class="action-btn action-btn--delete" type="button" @click="eliminarTemplate(item)" aria-label="Eliminar"
            :style="deletingId === item.id ? 'opacity:.4;pointer-events:none' : ''">
            <v-icon size="18">mdi-delete-outline</v-icon>
          </button>
        </template>

        <template v-slot:no-data>
          <div class="empty-state">
            <v-icon size="32" color="surface-variant">mdi-file-document-outline</v-icon>
            <span>No se encontraron plantillas.</span>
          </div>
        </template>
      </v-data-table>
    </section>

    <v-dialog v-model="dialog" max-width="540" class="sichat-dialog">
      <v-card>
        <div class="sichat-dialog-header">
          <div class="sichat-dialog-title">
            <v-icon size="20" class="me-2">mdi-eye-outline</v-icon>
            Vista previa de la plantilla
          </div>
          <v-btn icon variant="text" size="small" @click="dialog = false">
            <v-icon>mdi-close</v-icon>
          </v-btn>
        </div>
        <v-card-text>
          <v-col :class="userStore.modo == 1 ? 'bg-whatsapp' : 'bg-whatsapp-dark'" class="rounded-xl p-4"
            style="min-height: 400px; position: relative; overflow-y: auto;">
            <div v-for="(component, index) in selectedTemplate.components" :key="index"
              class="mb-4 d-flex flex-column align-start ms-6">
              <!-- HEADER: DOCUMENT -->
              <!-- <div v-if="component.type == 'HEADER' && component.format == 'DOCUMENT'" class="bubble">
                <v-img :src="component.example.header_handle[0]" width="200" class="rounded-sm mb-2"></v-img>

                <span class="text-caption text-grey-darken-5">Documento adjunto</span>
              </div> -->
              <div v-if="component.type == 'HEADER' && component.format == 'DOCUMENT'" class="bubble">
                <iframe :src="component.example.header_handle[0]" width="100%" height="200" frameborder="0"
                  class="rounded-sm mb-2"></iframe>
                <v-btn variant="tonal" rounded="lg" size="small"
                  :href="component.example.header_handle[0]" target="_blank" rel="noopener">
                  <v-icon start size="14">mdi-open-in-new</v-icon>
                  Abrir documento
                </v-btn>
              </div>

              <!-- HEADER: IMAGE -->
              <div v-if="component.type == 'HEADER' && component.format == 'IMAGE'" class="bubble p-0 overflow-hidden">
                <v-img :src="component.example.header_handle[0]" width="200" class="rounded-sm mb-2"></v-img>
                <v-btn variant="tonal" rounded="lg" size="small"
                  :href="component.example.header_handle[0]" target="_blank" rel="noopener">
                  <v-icon start size="14">mdi-open-in-new</v-icon>
                  Abrir imagen
                </v-btn>
              </div>

              <!-- HEADER: VIDEO -->
              <div v-if="component.type == 'HEADER' && component.format == 'VIDEO'" class="bubble p-0 overflow-hidden">
                <video :src="component.example.header_handle[0]" width="100%" height="240" controls
                  class="rounded-sm mb-2"></video>

                <v-btn variant="tonal" rounded="lg" size="small"
                  :href="component.example.header_handle[0]" target="_blank" rel="noopener">
                  <v-icon start size="14">mdi-open-in-new</v-icon>
                  Abrir video
                </v-btn>
              </div>


              <!-- HEADER: TEXT -->
              <div v-if="component.type == 'HEADER' && component.format == 'TEXT'" class="bubble">
                <h4 class="font-weight-bold mb-0">{{ component.text }}</h4>
              </div>

              <!-- BODY -->
              <div v-if="component.type == 'BODY'" class="bubble">
                <p class="mb-0">{{ component.text }}</p>
              </div>

              <!-- FOOTER -->
              <div v-if="component.type == 'FOOTER'" class="bubble-footer text-caption">
                <p class="mb-0">{{ component.text }}</p>
              </div>
            </div>
          </v-col>
        </v-card-text>
        <v-card-actions class="px-5 pb-4">
          <v-spacer />
          <v-btn variant="tonal" rounded="lg" @click="dialog = false">Cerrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
      <DialogCrearTemplate ref="refDialogCrearTemplate" @created="loadPlantillas"/>
      <DialogEditarTemplate ref="refDialogEditarTemplate" @updated="loadPlantillas"/>

  </div>
</template>

<script setup>
import { ref } from 'vue'
import { showErrorDialogTemprary, showDataTableDeleteConfirmDialog, showSuccessDialog } from '@/Utils/Dialogs.js'
import PlantillasService from '@/services/Plantilas-CampaniasService'
import UserStore from '@/stores/UserStore';
import env from '@/env';
import DialogCrearTemplate from './DialogCrearTemplate.vue';
import DialogEditarTemplate from './DialogEditarTemplate.vue';


const refDialogCrearTemplate  = ref(null)
const refDialogEditarTemplate = ref(null)
const deletingId = ref(null)
const userStore = UserStore();
const headers = [
  { title: 'Nombre', key: 'name', align: 'start' },
  { title: 'Categoría', key: 'category', align: 'start' },
  { title: 'Idioma', key: 'language', align: 'center' },
  { title: 'Estatus', key: 'estatus', align: 'center' },
  { title: 'Acciones', key: 'acciones', align: 'center', sortable: false },
]

const estatusPillClass = (estatus) => {
  const e = (estatus || '').toString().toUpperCase()
  if (e === 'APPROVED' || e === 'APROBADO' || e === 'ACTIVO') return 'status-pill--success'
  if (e === 'PENDING' || e === 'PENDIENTE') return 'status-pill--warning'
  if (e === 'REJECTED' || e === 'RECHAZADO' || e === 'FAILED') return 'status-pill--danger'
  return 'status-pill--info'
}

const dialog = ref(false)
const dialogCreate = ref(false)
const selectedTemplate = ref(null)
const plantillas = ref([])
const loading = ref(false)
const search = ref('')

const fetchPlantillas = async () => {
  loading.value = true;
  try {
    await PlantillasService.getPlantillasFromWhatsapp();
    loadPlantillas();
  } catch (e) {
    showErrorDialogTemprary(e);
  } finally {
    loading.value = false;
  }
};

const loadPlantillas = async () => {
  loading.value = true;
  try {
    const response = await PlantillasService.getPlantillas();
    plantillas.value = response.data?.dataset?.data || [];
  } catch (e) {
    showErrorDialogTemprary(e);
  } finally {
    loading.value = false;
  }
};

const previewTemplate = (template) => {
  selectedTemplate.value = template
  dialog.value = true
}

const openDialogCreate = () => {
  refDialogCrearTemplate.value.openDialog()
}

const editarTemplate = (item) => {
  refDialogEditarTemplate.value.openDialog(item)
}

const eliminarTemplate = async (item) => {
  const ok = await showDataTableDeleteConfirmDialog()
  if (!ok) return
  deletingId.value = item.id
  try {
    await PlantillasService.delete_template(item.id)
    showSuccessDialog('Plantilla eliminada correctamente.')
    await loadPlantillas()
  } catch (e) {
    showErrorDialogTemprary(e)
  } finally {
    deletingId.value = null
  }
}

loadPlantillas()
</script>

<style scoped>
.card-shadow-green {
  box-shadow: 0 4px 14px rgba(var(--card-shadow-green), 0.85) !important;
}

.bg-whatsapp {
  background: url("https://i.ibb.co/JFTdbBs/Default-Whats-App-background-for-people-who-lost-it-Requested-by-u-Marvin-der-kuhle.jpg");
  background-size: cover;
}

.bg-whatsapp-dark {
  background: url("https://i.pinimg.com/236x/0a/75/5a/0a755a111030c39fca13d9fa38931f20.jpg?nii=t");
  background-size: cover;
}

.bubble {
  position: relative;
  background-color: #319a46;
  color: black;
  max-width: 80%;
  padding: 12px 16px;
  border-radius: 16px 16px 16px 4px;
  box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
}

.bubble::after {
  content: "";
  position: absolute;
  bottom: 0;
  left: -10px;
  width: 20px;
  height: 20px;
  background-color: #319a46;
  clip-path: polygon(0 0, 90% 50%, 0 100%);
  filter: drop-shadow(0 1px 1px rgba(0, 0, 0, 0.1));
}

.bubble-footer {
  background: transparent;
  color: #a0a0a0;
  font-size: 0.75rem;
  margin-left: 10px;
}
</style>

<script setup>
import { ref } from 'vue';
import ContactosService from '@/services/ContactosService';
import { showErrorDialogTemprary, showSuccessDialog, showErrorDialog } from '@/Utils/Dialogs.js';

const fileInput = ref(null); // Referencia para el input de archivo
const errorDetails = ref(null)
const selectedFile = ref(null); // Guardar el archivo seleccionado
const mostrarErrores = ref(false)
const loading = ref(false)
const loadingDownload = ref(false)

const formatFileSize = (bytes) => {
  if (!bytes) return '';
  const units = ['B', 'KB', 'MB', 'GB'];
  let i = 0;
  let size = bytes;
  while (size >= 1024 && i < units.length - 1) {
    size /= 1024;
    i++;
  }
  return `${size.toFixed(size < 10 && i > 0 ? 1 : 0)} ${units[i]}`;
};
// Activar el input para seleccionar el archivo
const openFileInput = () => {
  fileInput.value.click();
};

// Manejar la carga del archivo
const handleFileUpload = async () => {
  if (!selectedFile.value) {
    showErrorDialogTemprary("Por favor selecciona un archivo.");
    return;
  }

  const formData = new FormData();
  formData.append('file', selectedFile.value);

  try {
    loading.value = true
    const response = await ContactosService.importContacts(formData);
    console.log(response);
    showSuccessDialog("Contactos importados correctamente.");

  } catch (error) {
    console.error(error);

    // Verificar si hay errores en la respuesta
    const message = error.response?.data?.message || "Error al importar contactos.";
    const errors = error.response?.data?.errors || [];

    // Mostrar mensaje principal
    // let errorDetails = `${message}\n\n`;

    // Recorrer los errores y construir un mensaje detallado
    // errors.forEach((err, index) => {
    //   errorDetails += `Error en fila ${index + 1}:\n`;
    //   errorDetails += `Datos: ${JSON.stringify(err.row)}\n`;
    //   errorDetails += `Errores:\n - ${err.errors.join("\n - ")}\n\n`;
    // });

    // Mostrar los errores en pantalla
    mostrarErrores.value = true
    errorDetails.value = errors
    // showErrorDialog(errorDetails);
  } finally {
    loading.value = false
  }

};

const downloadExcelExample = async () => {
  try {
    const response = await ContactosService.excelEjemplo();


    const url = window.URL.createObjectURL(new Blob([response.data]));
    const link = document.createElement('a');
    link.href = url;
    link.setAttribute('download', 'excelEjemplo.xls');
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);

    showSuccessDialog("Excel descargado correctamente.");
  } catch (error) {
    console.error(error);
    showErrorDialogTemprary(error.response?.data?.message || "Error al descargar.");
  }
};


const downloadErrorsPDF = async () => {
  loadingDownload.value = true;
  if (!errorDetails.value || errorDetails.value.length === 0) {
    showErrorDialogTemprary("No hay errores para descargar.");
    loadingDownload.value = false;
    return;
  }

  try {
    const response = await ContactosService.downloadExcelWithErrors({ errors: errorDetails.value });

    const url = window.URL.createObjectURL(new Blob([response.data], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" }));

    const link = document.createElement("a");

    link.href = url;
    link.setAttribute("download", "ErroresImportacion.xlsx");
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);

    showSuccessDialog("Archivo Excel descargado correctamente.");
  } catch (error) {
    console.error(error);
    showErrorDialogTemprary(error.response?.data?.message || "Error al descargar el archivo Excel.");
  } finally {
    loadingDownload.value = false; // Asegúrate de detener el estado de carga al final
  }
};

</script>

<template>
  <div class="page-shell">
    <header class="page-header">
      <div class="page-header-text">
        <span class="sichat-brand-pill">
          <v-icon size="14">mdi-file-import-outline</v-icon>
          Importación masiva
        </span>
        <h1>Importar contactos</h1>
        <p class="page-header-subtitle">Carga contactos en lote desde un archivo Excel con las columnas indicadas.</p>
      </div>
      <div class="page-header-actions">
        <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="downloadExcelExample">
          <v-icon start>mdi-download-outline</v-icon>
          Descargar ejemplo
        </v-btn>
      </div>
    </header>

    <section class="data-card import-card">
      <div class="import-instructions">
        <v-icon size="20" color="info">mdi-information-outline</v-icon>
        <div>
          <strong>Formato esperado</strong>
          <p>Columnas requeridas: <code>nombre</code>, <code>telefono</code> y <code>grupo</code>. El teléfono no debe incluir código de área (10 dígitos).</p>
        </div>
      </div>

      <div class="import-dropzone" :class="{ 'has-file': selectedFile }">
        <v-icon size="48" :color="selectedFile ? 'sibot' : 'surface-variant'">
          {{ selectedFile ? 'mdi-file-excel-outline' : 'mdi-cloud-upload-outline' }}
        </v-icon>
        <div class="import-dropzone-text">
          <strong v-if="selectedFile">{{ selectedFile.name }}</strong>
          <strong v-else>Selecciona un archivo Excel</strong>
          <span v-if="selectedFile">{{ formatFileSize(selectedFile.size) }}</span>
          <span v-else>.xls o .xlsx</span>
        </div>
        <v-file-input
          v-model="selectedFile"
          accept=".xls,.xlsx"
          variant="outlined"
          density="comfortable"
          rounded="lg"
          prepend-icon=""
          prepend-inner-icon="mdi-paperclip"
          label="Archivo"
          hide-details
          class="import-file-field"
        />
      </div>

      <div class="import-actions">
        <v-btn
          class="sichat-primary-action"
          rounded="lg"
          size="large"
          elevation="0"
          :loading="loading"
          :disabled="loading || !selectedFile"
          @click="handleFileUpload"
        >
          <v-icon start>mdi-upload</v-icon>
          Importar contactos
        </v-btn>
        <v-btn
          v-if="mostrarErrores"
          variant="tonal"
          color="warning"
          rounded="lg"
          size="large"
          :loading="loadingDownload"
          :disabled="loadingDownload"
          @click="downloadErrorsPDF"
        >
          <v-icon start>mdi-alert-circle-outline</v-icon>
          Descargar errores en Excel
        </v-btn>
      </div>
    </section>

    <section v-if="mostrarErrores" class="data-card import-errors">
      <header class="import-errors-header">
        <v-icon color="danger">mdi-alert-circle-outline</v-icon>
        <div>
          <h2>{{ errorDetails?.length || 0 }} errores encontrados</h2>
          <p>Revisa cada fila y corrige los problemas en tu archivo Excel antes de volver a importar.</p>
        </div>
      </header>

      <div class="import-errors-body">
        <article v-for="(error, idx) in errorDetails" :key="idx" class="import-error-row">
          <div class="import-error-row-data">
            <div>
              <span class="import-error-label">Nombre</span>
              <strong>{{ error.row.nombre || '—' }}</strong>
            </div>
            <div>
              <span class="import-error-label">Teléfono</span>
              <strong>{{ error.row.telefono || '—' }}</strong>
            </div>
            <div>
              <span class="import-error-label">Grupo</span>
              <strong>{{ error.row.grupo || '—' }}</strong>
            </div>
          </div>
          <ul class="import-error-list">
            <li v-for="(eDetails, index) in error.errors" :key="index">
              <v-icon size="14" color="danger">mdi-alert-octagon-outline</v-icon>
              <span>{{ eDetails }}</span>
            </li>
          </ul>
        </article>
      </div>
    </section>
  </div>
</template>

<style scoped>
.swal2-container {
  z-index: 20000 !important;
}

.import-card {
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
  padding: var(--space-5);
}

.import-instructions {
  align-items: flex-start;
  background: var(--sichat-info-soft);
  border: 1px solid color-mix(in srgb, var(--sichat-info) 20%, transparent);
  border-radius: var(--radius-md);
  color: var(--sichat-info);
  display: flex;
  gap: var(--space-3);
  padding: var(--space-3) var(--space-4);
}

.import-instructions strong {
  color: var(--sichat-ink);
  display: block;
  font-size: var(--font-size-sm);
}

.import-instructions p {
  color: var(--sichat-muted);
  font-size: var(--font-size-sm);
  margin: 2px 0 0;
}

.import-instructions code {
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-sm);
  color: var(--sichat-ink);
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 0.78rem;
  padding: 1px 6px;
}

.import-dropzone {
  align-items: center;
  background: var(--sichat-surface-sunken);
  border: 2px dashed var(--sichat-border-strong);
  border-radius: var(--radius-lg);
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: var(--space-8) var(--space-5);
  text-align: center;
  transition: border-color var(--duration-base) var(--ease-out),
              background-color var(--duration-base) var(--ease-out);
}

.import-dropzone.has-file {
  background: var(--sichat-teal-soft);
  border-color: color-mix(in srgb, var(--sichat-teal) 40%, transparent);
  border-style: solid;
}

.import-dropzone-text {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.import-dropzone-text strong {
  color: var(--sichat-ink);
  font-size: var(--font-size-md);
  word-break: break-word;
}

.import-dropzone-text span {
  color: var(--sichat-muted);
  font-size: var(--font-size-sm);
}

.import-file-field {
  max-width: 320px;
  width: 100%;
}

.import-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  justify-content: flex-end;
}

@media (max-width: 600px) {
  .import-actions {
    flex-direction: column;
  }
  .import-actions .v-btn {
    width: 100%;
  }
}

/* Errors panel */
.import-errors {
  padding: 0;
}

.import-errors-header {
  align-items: center;
  border-bottom: 1px solid var(--sichat-border);
  display: flex;
  gap: var(--space-3);
  padding: var(--space-5);
}

.import-errors-header h2 {
  color: var(--sichat-ink);
  font-size: var(--font-size-lg);
  font-weight: 800;
  letter-spacing: -0.01em;
  margin: 0;
}

.import-errors-header p {
  color: var(--sichat-muted);
  font-size: var(--font-size-sm);
  margin: 2px 0 0;
}

.import-errors-body {
  display: flex;
  flex-direction: column;
}

.import-error-row {
  border-bottom: 1px solid var(--sichat-border);
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: var(--space-4) var(--space-5);
}

.import-error-row:last-child {
  border-bottom: none;
}

.import-error-row-data {
  display: grid;
  gap: var(--space-4);
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
}

.import-error-row-data > div {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.import-error-row-data strong {
  color: var(--sichat-ink);
  font-size: var(--font-size-sm);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.import-error-label {
  color: var(--sichat-muted);
  font-size: var(--font-size-xs);
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.import-error-list {
  background: var(--sichat-danger-soft);
  border-radius: var(--radius-md);
  display: flex;
  flex-direction: column;
  gap: 6px;
  list-style: none;
  margin: 0;
  padding: var(--space-3) var(--space-4);
}

.import-error-list li {
  align-items: center;
  color: var(--sichat-danger);
  display: flex;
  font-size: var(--font-size-sm);
  font-weight: 600;
  gap: var(--space-2);
}
</style>

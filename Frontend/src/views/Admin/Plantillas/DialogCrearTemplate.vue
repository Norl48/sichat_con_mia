<template>
  <v-dialog v-model="dialog" max-width="860" persistent class="sichat-dialog">
    <v-card class="ct-card">
      <div class="sichat-dialog-header">
        <div class="sichat-dialog-title">
          <v-icon size="20" class="me-2">mdi-tools</v-icon>
          Crear plantilla de WhatsApp
        </div>
        <v-btn icon variant="text" size="small" @click="dialog = false">
          <v-icon>mdi-close</v-icon>
        </v-btn>
      </div>

      <div class="sichat-dialog-body ct-body">
        <v-form ref="form" lazy-validation class="ct-form">
          <!-- INFORMACION GENERAL -->
          <section class="ct-section">
            <span class="ct-label">Información general</span>
            <v-text-field
              v-model="template.name"
              label="Nombre (ej: promo_junio)"
              :rules="[v => !!v || 'Obligatorio']"
              variant="outlined"
              density="comfortable"
              rounded="lg"
            />
            <div class="ct-row">
              <v-select
                v-model="template.language"
                :items="languages"
                label="Idioma"
                :rules="[v => !!v || 'Selecciona un idioma']"
                variant="outlined"
                density="comfortable"
                rounded="lg"
              />
              <v-select
                v-model="template.category"
                :items="categories"
                label="Categoría"
                :rules="[v => !!v || 'Selecciona una categoría']"
                variant="outlined"
                density="comfortable"
                rounded="lg"
              />
            </div>
          </section>

          <!-- COMPONENTES -->
          <section class="ct-section">
            <span class="ct-label">Componentes</span>

            <!-- HEADER -->
            <div class="ct-block">
              <v-checkbox
                v-model="components.header.enabled"
                label="Incluir encabezado (header)"
                color="sibot"
                density="compact"
                hide-details
              />
              <v-expand-transition>
                <div v-if="components.header.enabled" class="ct-block-body">
                  <v-select
                    v-model="components.header.format"
                    label="Formato del header"
                    :items="['TEXT', 'IMAGE', 'VIDEO', 'DOCUMENT']"
                    variant="outlined"
                    density="comfortable"
                    rounded="lg"
                    hide-details
                  />
                  <v-text-field
                    v-if="components.header.format === 'TEXT'"
                    v-model="components.header.text"
                    label="Texto del header (máx 60 caracteres)"
                    :counter="60"
                    variant="outlined"
                    density="comfortable"
                    rounded="lg"
                  />
                  <v-file-input
                    v-if="['IMAGE', 'VIDEO', 'DOCUMENT'].includes(components.header.format)"
                    v-model="components.header.file"
                    :label="`Selecciona archivo ${components.header.format.toLowerCase()}`"
                    accept="application/pdf,image/jpeg,image/jpg,image/png,video/mp4"
                    prepend-icon="mdi-upload"
                    variant="outlined"
                    density="comfortable"
                    rounded="lg"
                    show-size
                  />
                  <v-alert
                    v-if="['IMAGE', 'VIDEO', 'DOCUMENT'].includes(components.header.format)"
                    type="info"
                    density="compact"
                    variant="tonal"
                    rounded="lg"
                  >
                    El archivo se enviará a Meta como ejemplo para obtener el media ID.
                  </v-alert>
                </div>
              </v-expand-transition>
            </div>

            <!-- BODY -->
            <div class="ct-block">
              <span class="ct-block-title">Cuerpo del mensaje (obligatorio)</span>
              <v-textarea
                v-model="components.body.text"
                label="Escribe el cuerpo. Usa {{1}} o {{nombre}} para variables."
                :counter="1024"
                :rules="[v => !!v || 'Requerido']"
                variant="outlined"
                rounded="lg"
                rows="4"
                auto-grow
                @blur="detectarParametros"
              />
              <div v-if="parametrosBody.length" class="ct-params">
                <span class="ct-block-subtitle">Ejemplos para los parámetros detectados</span>
                <div class="ct-row">
                  <v-text-field
                    v-for="(param, index) in parametrosBody"
                    :key="index"
                    v-model="param.example"
                    :label="param.label"
                    :rules="[v => !!v || 'Requerido']"
                    variant="outlined"
                    density="comfortable"
                    rounded="lg"
                    hide-details
                  />
                </div>
              </div>
            </div>

            <!-- FOOTER -->
            <div class="ct-block">
              <v-checkbox
                v-model="components.footer.enabled"
                label="Incluir pie (footer)"
                color="sibot"
                density="compact"
                hide-details
              />
              <v-expand-transition>
                <v-text-field
                  v-if="components.footer.enabled"
                  v-model="components.footer.text"
                  label="Texto del footer (máx 60)"
                  :counter="60"
                  variant="outlined"
                  density="comfortable"
                  rounded="lg"
                />
              </v-expand-transition>
            </div>

            <!-- BOTONES -->
            <div class="ct-block">
              <v-checkbox
                v-model="components.buttons.enabled"
                label="Incluir botones"
                color="sibot"
                density="compact"
                hide-details
              />
              <v-expand-transition>
                <div v-if="components.buttons.enabled" class="ct-buttons">
                  <div v-for="(btn, i) in components.buttons.items" :key="i" class="ct-button-card">
                    <div class="ct-button-fields">
                      <v-select
                        v-model="btn.type"
                        label="Tipo de botón"
                        :items="['QUICK_REPLY', 'URL', 'PHONE_NUMBER', 'COPY_CODE']"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                      />
                      <v-text-field
                        v-model="btn.text"
                        label="Texto del botón (máx. 25)"
                        :counter="25"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                      />
                      <v-text-field
                        v-if="btn.type === 'URL'"
                        v-model="btn.url"
                        label="URL"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                      />
                      <v-text-field
                        v-if="btn.type === 'URL'"
                        v-model="btn.example"
                        label="Ejemplo de variable URL (opcional)"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                      />
                      <v-text-field
                        v-if="btn.type === 'PHONE_NUMBER'"
                        v-model="btn.phone_number"
                        label="Número de teléfono"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                      />
                      <v-text-field
                        v-if="btn.type === 'COPY_CODE'"
                        v-model="btn.example"
                        label="Texto a copiar (máx. 15)"
                        :counter="15"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                      />
                      <v-text-field
                        v-if="btn.type === 'FLOW'"
                        v-model="btn.flow_id"
                        label="Flow ID"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                      />
                      <v-text-field
                        v-if="btn.type === 'FLOW'"
                        v-model="btn.icon"
                        label="Icono (opcional)"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                      />
                      <v-select
                        v-if="btn.type === 'FLOW'"
                        v-model="btn.flow_action"
                        label="Acción"
                        :items="['navigate', 'data_exchange']"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                      />
                      <v-text-field
                        v-if="btn.type === 'FLOW'"
                        v-model="btn.navigate_screen"
                        label="Pantalla de navegación (opcional)"
                        variant="outlined"
                        density="comfortable"
                        rounded="lg"
                        hide-details
                      />
                    </div>
                    <v-btn icon variant="text" color="error" size="small" @click="removeButton(i)">
                      <v-icon>mdi-delete-outline</v-icon>
                    </v-btn>
                  </div>
                  <v-btn
                    class="ct-add-btn"
                    variant="tonal"
                    color="sibot"
                    rounded="lg"
                    @click="addButton"
                    :disabled="components.buttons.items.length >= 10"
                  >
                    <v-icon start>mdi-plus</v-icon>
                    Agregar botón
                  </v-btn>
                </div>
              </v-expand-transition>
            </div>
          </section>
        </v-form>
      </div>

      <div class="ct-footer">
        <v-btn variant="tonal" rounded="lg" size="large" @click="dialog = false">
          <v-icon start>mdi-close</v-icon>
          Cancelar
        </v-btn>
        <v-btn
          class="sichat-primary-action"
          rounded="lg"
          size="large"
          elevation="0"
          :loading="loading"
          :disabled="loading"
          @click="guardarTemplate"
        >
          <v-icon start>mdi-check</v-icon>
          Crear plantilla
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import PlantilasCampaniasService from '@/services/Plantilas-CampaniasService'
import { showErrorDialog, showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs'
import { ref, reactive, computed, watch, nextTick } from 'vue'

const dialog = ref(false)
const form = ref(null)
const loading = ref(false)
const languages = ['es', 'en', 'pt', 'de', 'it', 'fr']
const categories = ['MARKETING', 'UTILITY', 'AUTHENTICATION']
const parametrosBody = ref([])

const template = reactive({ name: '', language: '', category: '' })

const components = reactive({
  header: { enabled: false, format: 'TEXT', text: '', file: null },
  body: { text: '' },
  footer: { enabled: false, text: '' },
  buttons: { enabled: false, items: [] }
})

const addButton = () => {
  if (components.buttons.items.length < 10) {
    components.buttons.items.push({ type: 'QUICK_REPLY', text: '' })
  }
}

const removeButton = (index) => {
  components.buttons.items.splice(index, 1)
}

const detectarParametros = () => {
  const matches = [...(components.body.text || '').matchAll(/{{(.*?)}}/g)]
  const previos = parametrosBody.value
  parametrosBody.value = matches.map(m => {
    const value = m[1]
    // Conservar el ejemplo ya escrito si el parametro sigue existiendo, para
    // poder re-detectar (incluso al guardar) sin borrar lo capturado.
    const previo = previos.find(p => p.name === value)
    return {
      name: value,
      example: previo ? previo.example : '',
      label: isNaN(parseInt(value)) ? `Ejemplo para “${value}”` : `Ejemplo para parámetro #${value}`
    }
  })
}

const guardarTemplate = async () => {
  // Re-detectar antes de validar: si el usuario escribio variables y dio
  // Crear sin desenfocar el body, igual se exigen sus ejemplos.
  detectarParametros()
  await nextTick()

  const { valid } = await form.value.validate()
  if (!valid) return

  const formData = new FormData()
  formData.append('name', template.name)
  formData.append('language', template.language)
  formData.append('category', template.category)

  const componentsToSend = []
  let componentIndex = 0

  // HEADER
  if (components.header.enabled) {
    const header = { type: 'HEADER', format: components.header.format }

    if (components.header.format === 'TEXT') {
      header.text = components.header.text
      header.example = { header_text: [components.header.text] }
    }

    if (['IMAGE', 'VIDEO', 'DOCUMENT'].includes(components.header.format)) {
      if (components.header.file) {
        // Solo mandamos el archivo, el backend se encarga de subirlo a Facebook
        formData.append(`components[${componentIndex}][file]`, components.header.file)
        header.example = { header_handle: ['placeholder'] }
      }
    }

    formData.append(`components[${componentIndex}][type]`, header.type)
    formData.append(`components[${componentIndex}][format]`, header.format)
    if (header.text) formData.append(`components[${componentIndex}][text]`, header.text)
    if (header.example)
      formData.append(`components[${componentIndex}][example]`, JSON.stringify(header.example))

    componentIndex++
  }

  // BODY
  const isNamedParams = parametrosBody.value.some(p => isNaN(parseInt(p.name)))
  const body = {
    type: 'BODY',
    text: components.body.text,
    example: {}
  }

  if (isNamedParams) {
    body.example.body_text_named_params = parametrosBody.value.map(p => ({
      param_name: p.name,
      example: p.example
    }))
  } else {
    body.example.body_text = [parametrosBody.value.map(p => p.example)]
  }

  formData.append(`components[${componentIndex}][type]`, body.type)
  formData.append(`components[${componentIndex}][text]`, body.text)
  formData.append(`components[${componentIndex}][example]`, JSON.stringify(body.example))
  componentIndex++

  // FOOTER
  if (components.footer.enabled) {
    formData.append(`components[${componentIndex}][type]`, 'FOOTER')
    formData.append(`components[${componentIndex}][text]`, components.footer.text)
    componentIndex++
  }

  // BUTTONS
  if (components.buttons.enabled) {
    formData.append(`components[${componentIndex}][type]`, 'BUTTONS')
    formData.append(
      `components[${componentIndex}][buttons]`,
      JSON.stringify(
        components.buttons.items.map(btn => {
          const b = { type: btn.type, text: btn.text }
          if (btn.type === 'URL') {
            b.url = btn.url
            if (btn.example) b.example = [btn.example]
          }
          if (btn.type === 'PHONE_NUMBER') b.phone_number = btn.phone_number
          if (btn.type === 'COPY_CODE') b.example = btn.example
          if (btn.type === 'FLOW') {
            b.flow_id = btn.flow_id
            b.icon = btn.icon
            b.flow_action = btn.flow_action
            b.navigate_screen = btn.navigate_screen
          }
          return b
        })
      )
    )
    componentIndex++
  }

  loading.value = true
  try {
    const response = await PlantilasCampaniasService.create_template(formData)
    console.log(response)
    showSuccessDialog('Plantilla creada correctamente')
    dialog.value = false
  } catch (error) {
    showErrorDialogTemprary(error)
  } finally {
    loading.value = false
  }
}

const openDialog = () => {
  dialog.value = true
}

defineExpose({ openDialog })


</script>

<style scoped>
/* La card es columna con tope de alto: header y footer fijos, el cuerpo
   desplaza. Asi un formulario largo no empuja los botones fuera de pantalla. */
.ct-card {
  display: flex;
  flex-direction: column;
  max-height: 90vh;
}

.ct-body {
  flex: 1;
  overflow-y: auto;
}

.ct-form {
  display: flex;
  flex-direction: column;
  gap: var(--space-6);
}

.ct-section {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.ct-label {
  color: var(--sichat-muted);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.ct-row {
  display: grid;
  gap: var(--space-4);
  grid-template-columns: 1fr 1fr;
}

@media (max-width: 640px) {
  .ct-row {
    grid-template-columns: 1fr;
  }
}

.ct-block {
  background: var(--sichat-surface-alt);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-md);
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: var(--space-4);
}

.ct-block-body,
.ct-params,
.ct-buttons {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
}

.ct-block-title {
  color: var(--sichat-ink);
  font-size: var(--font-size-sm);
  font-weight: 700;
}

.ct-block-subtitle {
  color: var(--sichat-muted);
  font-size: var(--font-size-sm);
  font-weight: 600;
}

.ct-button-card {
  align-items: flex-start;
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-md);
  display: flex;
  gap: var(--space-3);
  padding: var(--space-4);
}

.ct-button-fields {
  display: grid;
  flex: 1;
  gap: var(--space-3);
  grid-template-columns: 1fr 1fr;
}

@media (max-width: 640px) {
  .ct-button-fields {
    grid-template-columns: 1fr;
  }
}

.ct-add-btn {
  align-self: center;
}

.ct-footer {
  align-items: center;
  border-top: 1px solid var(--sichat-border);
  display: flex;
  gap: var(--space-3);
  justify-content: flex-end;
  padding: var(--space-4) var(--space-5);
}
</style>
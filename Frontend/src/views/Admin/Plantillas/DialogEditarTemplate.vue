<template>
  <v-dialog v-model="dialog" max-width="860" persistent class="sichat-dialog">
    <v-card class="ct-card">
      <div class="sichat-dialog-header">
        <div class="sichat-dialog-title">
          <v-icon size="20" class="me-2">mdi-pencil-outline</v-icon>
          Editar plantilla — <span class="ct-name">{{ templateId.name }}</span>
        </div>
        <v-btn icon variant="text" size="small" @click="dialog = false">
          <v-icon>mdi-close</v-icon>
        </v-btn>
      </div>

      <div class="sichat-dialog-body ct-body">
        <v-alert type="info" variant="tonal" density="compact" rounded="lg" class="mb-4">
          Al guardar la plantilla quedará en estado <strong>PENDIENTE</strong> mientras Meta la revisa de nuevo.
        </v-alert>

        <v-form ref="form" lazy-validation class="ct-form">
          <!-- HEADER -->
          <div class="ct-block">
            <v-checkbox v-model="components.header.enabled" label="Incluir encabezado (header)"
              color="sibot" density="compact" hide-details />
            <v-expand-transition>
              <div v-if="components.header.enabled" class="ct-block-body">
                <v-select v-model="components.header.format" label="Formato del header"
                  :items="['TEXT', 'IMAGE', 'VIDEO', 'DOCUMENT']"
                  variant="outlined" density="comfortable" rounded="lg" hide-details />
                <v-text-field v-if="components.header.format === 'TEXT'"
                  v-model="components.header.text" label="Texto del header (máx 60 caracteres)"
                  :counter="60" variant="outlined" density="comfortable" rounded="lg" />
                <v-file-input v-if="['IMAGE','VIDEO','DOCUMENT'].includes(components.header.format)"
                  v-model="components.header.file"
                  :label="`Selecciona archivo ${components.header.format.toLowerCase()} (opcional: dejar vacío para conservar)`"
                  accept="application/pdf,image/jpeg,image/jpg,image/png,video/mp4"
                  prepend-icon="mdi-upload" variant="outlined" density="comfortable" rounded="lg" show-size />
              </div>
            </v-expand-transition>
          </div>

          <!-- BODY -->
          <div class="ct-block">
            <span class="ct-block-title">Cuerpo del mensaje (obligatorio)</span>
            <v-textarea v-model="components.body.text"
              label="Escribe el cuerpo. Usa {{1}} o {{nombre}} para variables."
              :counter="1024" :rules="[v => !!v || 'Requerido']"
              variant="outlined" rounded="lg" rows="4" auto-grow />
            <!-- Los ejemplos no son obligatorios al editar: Meta ya los tiene del create original -->
          </div>

          <!-- FOOTER -->
          <div class="ct-block">
            <v-checkbox v-model="components.footer.enabled" label="Incluir pie (footer)"
              color="sibot" density="compact" hide-details />
            <v-expand-transition>
              <v-text-field v-if="components.footer.enabled" v-model="components.footer.text"
                label="Texto del footer (máx 60)" :counter="60"
                variant="outlined" density="comfortable" rounded="lg" />
            </v-expand-transition>
          </div>

          <!-- BOTONES -->
          <div class="ct-block">
            <v-checkbox v-model="components.buttons.enabled" label="Incluir botones"
              color="sibot" density="compact" hide-details />
            <v-expand-transition>
              <div v-if="components.buttons.enabled" class="ct-buttons">
                <div v-for="(btn, i) in components.buttons.items" :key="i" class="ct-button-card">
                  <div class="ct-button-fields">
                    <v-select v-model="btn.type" label="Tipo de botón"
                      :items="['QUICK_REPLY', 'URL', 'PHONE_NUMBER', 'COPY_CODE']"
                      variant="outlined" density="comfortable" rounded="lg" hide-details />
                    <v-text-field v-model="btn.text" label="Texto del botón (máx. 25)" :counter="25"
                      variant="outlined" density="comfortable" rounded="lg" />
                    <v-text-field v-if="btn.type === 'URL'" v-model="btn.url" label="URL"
                      variant="outlined" density="comfortable" rounded="lg" hide-details />
                    <v-text-field v-if="btn.type === 'PHONE_NUMBER'" v-model="btn.phone_number"
                      label="Número de teléfono" variant="outlined" density="comfortable" rounded="lg" hide-details />
                    <v-text-field v-if="btn.type === 'COPY_CODE'" v-model="btn.example"
                      label="Texto a copiar (máx. 15)" :counter="15"
                      variant="outlined" density="comfortable" rounded="lg" />
                  </div>
                  <v-btn icon variant="text" color="error" size="small" @click="removeButton(i)">
                    <v-icon>mdi-delete-outline</v-icon>
                  </v-btn>
                </div>
                <v-btn class="ct-add-btn" variant="tonal" color="sibot" rounded="lg"
                  @click="addButton" :disabled="components.buttons.items.length >= 10">
                  <v-icon start>mdi-plus</v-icon> Agregar botón
                </v-btn>
              </div>
            </v-expand-transition>
          </div>
        </v-form>
      </div>

      <div class="ct-footer">
        <v-btn variant="tonal" rounded="lg" size="large" :disabled="loading" @click="dialog = false">
          <v-icon start>mdi-close</v-icon> Cancelar
        </v-btn>
        <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0"
          :loading="loading" :disabled="loading" @click="guardar">
          <v-icon start>mdi-content-save-outline</v-icon> Guardar cambios
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, reactive, nextTick } from 'vue'
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs'
import PlantillasService from '@/services/Plantilas-CampaniasService'

const emit  = defineEmits(['updated'])
const dialog  = ref(false)
const form    = ref(null)
const loading = ref(false)
const parametrosBody = ref([])

const templateId = ref({ id: null, name: '' })

const components = reactive({
  header:  { enabled: false, format: 'TEXT', text: '', file: null },
  body:    { text: '' },
  footer:  { enabled: false, text: '' },
  buttons: { enabled: false, items: [] },
})

const addButton    = () => components.buttons.items.push({ type: 'QUICK_REPLY', text: '' })
const removeButton = (i) => components.buttons.items.splice(i, 1)

const detectarParametros = () => {
  const matches = [...(components.body.text || '').matchAll(/{{(.*?)}}/g)]
  const prev    = parametrosBody.value
  parametrosBody.value = matches.map(m => {
    const v = m[1]
    const p = prev.find(x => x.name === v)
    return {
      name:    v,
      example: p ? p.example : '',
      label:   isNaN(parseInt(v)) ? `Ejemplo para "${v}"` : `Ejemplo para parámetro #${v}`,
    }
  })
}

const openDialog = (item) => {
  templateId.value = { id: item.id, name: item.name }

  // Poblar componentes desde los datos actuales de la plantilla
  const comps = Array.isArray(item.components) ? item.components : (JSON.parse(item.components || '[]'))

  const header  = comps.find(c => c.type === 'HEADER')
  const body    = comps.find(c => c.type === 'BODY')
  const footer  = comps.find(c => c.type === 'FOOTER')
  const buttons = comps.find(c => c.type === 'BUTTONS')

  components.header.enabled = !!header
  components.header.format  = header?.format ?? 'TEXT'
  components.header.text    = header?.text   ?? ''
  components.header.file    = null

  components.body.text = body?.text ?? ''

  components.footer.enabled = !!footer
  components.footer.text    = footer?.text ?? ''

  components.buttons.enabled = !!buttons
  components.buttons.items   = (buttons?.buttons ?? []).map(b => ({ ...b }))

  parametrosBody.value = []
  detectarParametros()
  dialog.value = true
}

const guardar = async () => {
  detectarParametros()
  await nextTick()
  const { valid } = await form.value.validate()
  if (!valid) return

  const formData  = new FormData()
  const comps     = []
  let idx = 0

  if (components.header.enabled) {
    const h = { type: 'HEADER', format: components.header.format }
    if (components.header.format === 'TEXT') {
      h.text    = components.header.text
      h.example = { header_text: [components.header.text] }
    }
    if (['IMAGE', 'VIDEO', 'DOCUMENT'].includes(components.header.format) && components.header.file) {
      formData.append(`components[${idx}][file]`, components.header.file)
      h.example = { header_handle: ['placeholder'] }
    }
    formData.append(`components[${idx}][type]`,   h.type)
    formData.append(`components[${idx}][format]`,  h.format)
    if (h.text)    formData.append(`components[${idx}][text]`,    h.text)
    if (h.example) formData.append(`components[${idx}][example]`, JSON.stringify(h.example))
    idx++
  }

  formData.append(`components[${idx}][type]`, 'BODY')
  formData.append(`components[${idx}][text]`, components.body.text)
  // No enviamos example al editar: Meta ya tiene los ejemplos del create original.
  idx++

  if (components.footer.enabled) {
    formData.append(`components[${idx}][type]`, 'FOOTER')
    formData.append(`components[${idx}][text]`, components.footer.text)
    idx++
  }

  if (components.buttons.enabled) {
    formData.append(`components[${idx}][type]`, 'BUTTONS')
    formData.append(`components[${idx}][buttons]`, JSON.stringify(
      components.buttons.items.map(b => {
        const btn = { type: b.type, text: b.text }
        if (b.type === 'URL') { btn.url = b.url; if (b.example) btn.example = [b.example] }
        if (b.type === 'PHONE_NUMBER') btn.phone_number = b.phone_number
        if (b.type === 'COPY_CODE')   btn.example = b.example
        return btn
      })
    ))
  }

  loading.value = true
  try {
    await PlantillasService.update_template(templateId.value.id, formData)
    showSuccessDialog('Plantilla actualizada. Meta la revisará nuevamente.')
    dialog.value = false
    emit('updated')
  } catch (e) {
    showErrorDialogTemprary(e)
  } finally {
    loading.value = false
  }
}

defineExpose({ openDialog })
</script>

<style scoped>
.ct-card { display: flex; flex-direction: column; max-height: 90vh; }
.ct-body { flex: 1; overflow-y: auto; }
.ct-name { font-size: 0.9rem; color: var(--sichat-muted); font-weight: 400; }
.ct-form { display: flex; flex-direction: column; gap: var(--space-6); }
.ct-block { background: var(--sichat-surface-alt); border: 1px solid var(--sichat-border); border-radius: var(--radius-md); display: flex; flex-direction: column; gap: var(--space-3); padding: var(--space-4); }
.ct-block-body, .ct-params, .ct-buttons { display: flex; flex-direction: column; gap: var(--space-3); }
.ct-block-title { color: var(--sichat-ink); font-size: var(--font-size-sm); font-weight: 700; }
.ct-block-subtitle { color: var(--sichat-muted); font-size: var(--font-size-sm); font-weight: 600; }
.ct-row { display: grid; gap: var(--space-4); grid-template-columns: 1fr 1fr; }
.ct-button-card { align-items: flex-start; border: 1px solid var(--sichat-border); border-radius: var(--radius-md); display: flex; gap: var(--space-3); padding: var(--space-4); }
.ct-button-fields { display: grid; flex: 1; gap: var(--space-3); grid-template-columns: 1fr 1fr; }
.ct-add-btn { align-self: center; }
.ct-footer { align-items: center; border-top: 1px solid var(--sichat-border); display: flex; gap: var(--space-3); justify-content: flex-end; padding: var(--space-4) var(--space-5); }
</style>

<template>
    <div>
        <v-textarea
            :model-value="payload.prompt || ''"
            label="Personalidad / instrucciones del agente"
            rows="8"
            variant="outlined"
            density="compact"
            no-resize
            @update:model-value="update('prompt', $event)"
        />
        <div class="mia-hint">
            Quien es MIA y como trata al cliente. La herramienta buscar_en_ayuda se usa sola.
        </div>

        <v-select
            :model-value="payload.tone || 'neutral'"
            :items="toneOptions"
            item-title="label"
            item-value="value"
            label="Tono"
            density="compact"
            variant="outlined"
            @update:model-value="update('tone', $event)"
        />
        <div class="mia-hint">
            Como debe sonar MIA. Si tu persona ya describe el tono, deja Neutral.
        </div>

        <v-slider
            :model-value="payload.temperature ?? 0.3"
            label="Temperatura"
            min="0"
            max="1"
            step="0.1"
            thumb-label
            @update:model-value="update('temperature', $event)"
        />

        <v-text-field
            :model-value="payload.max_tool_iters || 6"
            type="number"
            min="1"
            max="12"
            label="Maximo de herramientas por turno"
            density="compact"
            variant="outlined"
            @update:model-value="updateNumber('max_tool_iters', $event)"
        />
        <div class="mia-hint">
            Freno anti-bucle. Al pasarse, sale por 'ai_error'.
        </div>

        <v-text-field
            :model-value="payload.summary_after_messages || 30"
            type="number"
            min="10"
            label="Resumir despues de N mensajes"
            density="compact"
            variant="outlined"
            @update:model-value="updateNumber('summary_after_messages', $event)"
        />

        <v-text-field
            :model-value="payload.summary_keep_recent || 10"
            type="number"
            min="4"
            label="Conservar ultimos N mensajes"
            density="compact"
            variant="outlined"
            @update:model-value="updateNumber('summary_keep_recent', $event)"
        />

        <v-text-field
            :model-value="payload.fallback_text || ''"
            label="Mensaje si la IA falla"
            density="compact"
            variant="outlined"
            @update:model-value="update('fallback_text', $event)"
        />

        <v-textarea
            :model-value="payload.wait_message || ''"
            label="Mensaje de espera (opcional)"
            placeholder="Ej: Un momento, estoy buscando en los manuales..."
            rows="2"
            auto-grow
            variant="outlined"
            density="compact"
            @update:model-value="update('wait_message', $event)"
        />
        <div class="mia-hint">
            Se envia al cliente mientras MIA procesa su mensaje. Dejalo vacio para omitirlo.
        </div>
    </div>
</template>

<script setup>
const props = defineProps({ payload: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:payload'])

const toneOptions = [
    { value: 'neutral', label: 'Neutral' },
    { value: 'formal', label: 'Formal' },
    { value: 'friendly', label: 'Amigable' },
]

function update(field, value) { emit('update:payload', { ...props.payload, [field]: value }) }
function updateNumber(field, value) {
    const parsed = Number.parseInt(value, 10)
    update(field, Number.isNaN(parsed) ? null : parsed)
}
</script>

<style scoped>
.mia-hint {
    font-size: 12px;
    color: #64748b;
    margin: -2px 0 14px;
    line-height: 1.3;
}
</style>

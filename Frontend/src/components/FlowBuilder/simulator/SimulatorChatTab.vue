<script setup>
import { computed, ref } from 'vue'

const props = defineProps({
    snapshot: { type: Object, default: null },
    disabled: { type: Boolean, default: false },
})
const emit = defineEmits(['send'])

const text = ref('')
const messages = computed(() => props.snapshot?.messages || [])

function sendText() {
    const body = text.value.trim()
    if (!body) return

    emit('send', { type: 'text', text: { body } })
    text.value = ''
}

function sendButton(button) {
    emit('send', {
        type: 'interactive',
        interactive: {
            type: 'button_reply',
            button_reply: { id: button.id, title: button.title },
        },
    })
}

function sendRow(row) {
    emit('send', {
        type: 'interactive',
        interactive: {
            type: 'list_reply',
            list_reply: { id: row.id, title: row.title },
        },
    })
}
</script>

<template>
    <div class="chat-tab">
        <v-alert
            v-if="snapshot?.status === 'failed'"
            type="error"
            variant="tonal"
            density="compact"
            icon="mdi-alert-circle"
            class="ma-2"
        >
            <strong>Simulacion detenida.</strong>
            {{ snapshot?.error_message || 'Error desconocido.' }}
            Revisa la configuracion del nodo que fallo en la pestana Logs y vuelve a intentar.
        </v-alert>

        <div class="chat-messages">
            <div v-if="!messages.length" class="empty-chat">
                Inicia la simulacion para ver los mensajes del bot.
            </div>

            <div v-for="message in messages" :key="message.id" class="bot-message">
                <div v-if="message.header" class="message-header">{{ message.header }}</div>
                <div v-if="message.text" class="message-text">{{ message.text }}</div>
                <div v-if="message.caption" class="message-caption">{{ message.caption }}</div>

                <div v-if="message.buttons?.length" class="message-actions">
                    <v-btn
                        v-for="button in message.buttons"
                        :key="button.id"
                        size="small"
                        variant="tonal"
                        color="sibot"
                        :disabled="disabled"
                        @click="sendButton(button)"
                    >
                        {{ button.title }}
                    </v-btn>
                </div>

                <div v-if="message.list_sections?.length" class="message-list">
                    <div v-for="section in message.list_sections" :key="section.title" class="message-list-section">
                        <div class="message-list-title">{{ section.title }}</div>
                        <button
                            v-for="row in section.rows"
                            :key="row.id"
                            class="message-list-row"
                            type="button"
                            :disabled="disabled"
                            @click="sendRow(row)"
                        >
                            <span>{{ row.title }}</span>
                            <small v-if="row.description">{{ row.description }}</small>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="chat-input">
            <v-text-field
                v-model="text"
                placeholder="Escribe como cliente..."
                density="compact"
                variant="outlined"
                hide-details
                :disabled="disabled"
                @keyup.enter="sendText"
            />
            <v-btn icon="mdi-send" color="sibot" :disabled="disabled || !text.trim()" @click="sendText" />
        </div>
    </div>
</template>

<style scoped>
.chat-tab {
    display: flex;
    flex-direction: column;
    height: 100%;
}

.chat-messages {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 12px;
}

.empty-chat {
    color: #64748b;
    font-size: 13px;
    text-align: center;
    padding: 28px 12px;
}

.bot-message {
    max-width: 92%;
    margin-bottom: 10px;
    padding: 10px;
    border-radius: 8px;
    background: #fff;
    border: 1px solid #dde3ea;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
}

.message-header {
    font-size: 12px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 4px;
}

.message-text,
.message-caption {
    white-space: pre-wrap;
    font-size: 13px;
    color: #0f172a;
}

.message-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 8px;
}

.message-list {
    display: grid;
    gap: 8px;
    margin-top: 8px;
}

.message-list-title {
    font-size: 12px;
    font-weight: 700;
    color: #475569;
    margin-bottom: 4px;
}

.message-list-row {
    display: grid;
    width: 100%;
    gap: 2px;
    padding: 8px;
    text-align: left;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    background: #f8fafc;
}

.message-list-row small {
    color: #64748b;
}

.chat-input {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 8px;
    padding: 10px;
    border-top: 1px solid #dde3ea;
    background: #fff;
}
</style>

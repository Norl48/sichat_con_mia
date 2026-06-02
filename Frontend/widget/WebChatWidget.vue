<template>
    <div v-if="!config && mode === 'dedicated'" class="wc-dedicated-status">
        {{ initError || 'Cargando chat...' }}
    </div>
    <div v-else-if="!config" class="wc-loading" />
    <div v-else-if="!config.is_active" />
    <div v-else class="wc-root" :data-position="config.position">
        <button v-if="!isOpen" class="wc-bubble" :style="bubbleStyle" type="button" aria-label="Abrir chat" @click="open">
            <BubbleIcon :name="config.bubble_icon" :color="config.text_color_on_primary" />
            <span v-if="unreadCount > 0" class="wc-unread">{{ unreadLabel }}</span>
        </button>

        <ChatPanel
            v-if="isOpen"
            :config="config"
            :messages="messages"
            :is-typing="isBotTyping"
            :is-loading="isLoading"
            :mode="mode"
            @send-text="sendText"
            @click-button="clickButton"
            @select-list="selectList"
            @close="close"
        />
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import ChatPanel from './components/ChatPanel.vue'
import BubbleIcon from './components/BubbleIcon.vue'
import { useWebChatApi } from './composables/useWebChatApi'
import { useWebChatRealtime } from './composables/useWebChatRealtime'

const props = defineProps({
    baseUrl: { type: String, required: true },
    companySlug: { type: String, required: true },
    mode: { type: String, default: 'embedded' },
})

const config = ref(null)
const isOpen = ref(false)
const messages = ref([])
const isBotTyping = ref(false)
const isLoading = ref(false)
const unreadCount = ref(0)
const visitorUuid = ref(null)
const initError = ref('')

const api = useWebChatApi(props.baseUrl)
const realtime = useWebChatRealtime()

const bubbleStyle = computed(() => ({
    backgroundColor: config.value?.primary_color || '#10b981',
    color: config.value?.text_color_on_primary || '#ffffff',
}))
const unreadLabel = computed(() => unreadCount.value > 9 ? '9+' : String(unreadCount.value))

onMounted(async () => {
    try {
        const cfg = await api.getConfig(props.companySlug)
        if (!cfg) {
            initError.value = 'No se encontro configuracion activa para este chat.'
            return
        }
        config.value = cfg
        if (config.value.open_on_load || props.mode === 'dedicated') {
            isOpen.value = true
        }

        const storageKey = 'sichat_visitor_uuid_' + props.companySlug
        const stored = localStorage.getItem(storageKey)
        const initResponse = await api.init(stored)
        visitorUuid.value = initResponse.visitor_uuid
        localStorage.setItem(storageKey, initResponse.visitor_uuid)

        const history = await api.history(visitorUuid.value)
        messages.value = history.data.map(normalizeMessage)

        if (initResponse.pusher?.key && initResponse.pusher?.cluster && initResponse.pusher?.channel) {
            realtime.subscribe({
                key: initResponse.pusher.key,
                cluster: initResponse.pusher.cluster,
                channel: initResponse.pusher.channel,
                authEndpoint: props.baseUrl + '/api/webchat/pusher/auth',
                visitorUuid: visitorUuid.value,
                onMessage: handleIncomingFromBot,
            })
        } else {
            console.warn('[Sichat WebChat] Pusher no configurado; el chat funcionara sin tiempo real.')
        }
    } catch (e) {
        console.error('[Sichat WebChat] init failed:', e)
        initError.value = 'No se pudo cargar el chat. Revisa la conexion con el backend.'
    }
})

onBeforeUnmount(() => {
    realtime.unsubscribe()
})

function normalizeMessage(message) {
    return {
        id: message.id || message.message_id,
        from: message.from,
        type: message.type,
        text: message.body || message.text || message.caption || '',
        media_url: message.media_url,
        buttons: message.buttons,
        list_sections: message.list_sections,
        list_button: message.list_button,
        sent_at: message.sent_at,
    }
}

function handleIncomingFromBot(payload) {
    isBotTyping.value = false
    messages.value.push(normalizeMessage({ ...payload, from: 'bot' }))
    if (!isOpen.value) {
        unreadCount.value += 1
        if (config.value.enable_sound) {
            playSound()
        }
    }
}

async function sendText(text) {
    if (!text || !text.trim()) return
    messages.value.push({ id: 'local_' + Date.now(), from: 'visitor', type: 'text', text })
    await sendPayload({ type: 'text', text })
}

async function clickButton({ id, title }) {
    messages.value.push({ id: 'local_' + Date.now(), from: 'visitor', type: 'text', text: title })
    await sendPayload({
        type: 'interactive',
        interactive: { type: 'button_reply', button_reply: { id, title } },
    })
}

async function selectList({ id, title }) {
    messages.value.push({ id: 'local_' + Date.now(), from: 'visitor', type: 'text', text: title })
    await sendPayload({
        type: 'interactive',
        interactive: { type: 'list_reply', list_reply: { id, title } },
    })
}

async function sendPayload(payload) {
    isBotTyping.value = Boolean(config.value.show_bot_typing_indicator)
    isLoading.value = true
    try {
        await api.message(visitorUuid.value, payload)
    } catch (e) {
        console.error('[Sichat WebChat] Send failed:', e)
        messages.value.push({ id: 'err_' + Date.now(), from: 'bot', type: 'text', text: 'Error al enviar. Intenta de nuevo.' })
    } finally {
        isLoading.value = false
        setTimeout(() => {
            isBotTyping.value = false
        }, 5000)
    }
}

function open() {
    isOpen.value = true
    unreadCount.value = 0
}

function close() {
    isOpen.value = false
}

function playSound() {
    try {
        const AudioContext = window.AudioContext || window.webkitAudioContext
        const ctx = new AudioContext()
        const osc = ctx.createOscillator()
        const gain = ctx.createGain()
        osc.connect(gain)
        gain.connect(ctx.destination)
        osc.frequency.value = 880
        gain.gain.setValueAtTime(0.1, ctx.currentTime)
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.15)
        osc.start()
        osc.stop(ctx.currentTime + 0.15)
    } catch (e) {
        console.warn('[Sichat WebChat] Audio no disponible:', e)
    }
}
</script>

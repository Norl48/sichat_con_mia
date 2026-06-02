<template>
    <div
        class="chat-messages-area"
        ref="messagesContainer"
        :class="{ 'is-drop-target': isDropTarget }"
        @scroll="onScroll"
        @dragover="onDragOver"
        @dragleave="onDragLeave"
        @drop="onDrop"
    >
        <div v-if="isDropTarget" class="chat-drop-hint">
            <v-icon size="28" color="sibot">mdi-tray-arrow-down</v-icon>
            <span>Suelta para enviar el artículo</span>
        </div>
        <div v-if="chatStore.loadingOlder" class="chat-load-older">
            <v-progress-circular indeterminate size="20" width="2" color="sibot" />
        </div>
        <template v-for="(messages, date) in displayedMessageGroups" :key="date">
            <span class="chat-date-label">{{ date }}</span>

            <div
                v-for="message in messages"
                :key="message.id"
                :id="`msg-${message.fb_message_id}`"
                class="chat-message"
                :class="[
                    message.is_message_by_contact == 0 ? 'sent' : 'received',
                    { 'from-agent': message.is_message_by_contact == 0 && !!message.sent_by_user_id },
                    { 'scroll-true': message.scroll }
                ]"
            >
                <div class="chat-message-bubble">
                    <!-- Etiqueta de remitente: solo en mensajes salientes escritos
                         por un agente humano (sent_by_user_id != null). El bot no
                         lleva etiqueta. -->
                    <div
                        v-if="message.is_message_by_contact == 0 && message.sent_by_user_id"
                        class="chat-message-sender"
                    >
                        <v-icon size="12">mdi-account</v-icon>
                        Agente
                    </div>

                    <!-- Audio -->
                    <audio
                        v-if="message.header_audio"
                        :src="mediaSrc(message, 'header_audio')"
                        controls
                        preload="none"
                        class="chat-media-audio"
                    />

                    <!-- Imagen -->
                    <template v-else-if="message.header_image">
                        <img
                            :src="mediaSrc(message, 'header_image')"
                            alt="Imagen"
                            loading="lazy"
                            decoding="async"
                            class="chat-media-image"
                            @click="openImage(mediaSrc(message, 'header_image'))"
                        />
                        <div v-if="message.value">
                            <div
                                v-if="message.contexto"
                                class="chat-context"
                                @click="scrollToMessageContext(message.contexto.fb_message_id)"
                            >
                                <div class="chat-context-header">
                                    <v-icon size="12">mdi-reply</v-icon>
                                    Respondiste a
                                </div>
                                <div class="chat-context-body">{{ message.contexto.value || 'Multimedia' }}</div>
                            </div>
                            <p class="mt-1 mb-0">{{ message.value }}</p>
                        </div>
                    </template>

                    <!-- Documento -->
                    <div v-else-if="message.header_document" class="chat-media-document">
                        <iframe
                            :src="`https://docs.google.com/gview?url=${mediaSrc(message, 'header_document')}&embedded=true`"
                            width="100%"
                            height="320"
                            frameborder="0"
                            loading="lazy"
                        />
                    </div>

                    <!-- Video -->
                    <video
                        v-else-if="message.header_video"
                        :src="mediaSrc(message, 'header_video')"
                        controls
                        preload="none"
                        class="chat-media-video"
                    />

                    <!-- Ubicación -->
                    <div
                        v-else-if="(typeof message.header_location === 'string') && message.header_location"
                        class="chat-location"
                    >
                        <span class="chat-location-label">
                            <v-icon size="16" color="sibot">mdi-map-marker-outline</v-icon>
                            Ubicación compartida
                        </span>
                        <div class="chat-location-map">
                            <iframe
                                :src="`https://www.openstreetmap.org/export/embed.html?bbox=${getCoords(message).lng - 0.005},${getCoords(message).lat - 0.005},${getCoords(message).lng + 0.005},${getCoords(message).lat + 0.005}&layer=mapnik&marker=${getCoords(message).lat},${getCoords(message).lng}`"
                                width="100%"
                                height="200"
                                frameborder="0"
                            />
                        </div>
                        <v-btn
                            variant="tonal"
                            color="sibot"
                            rounded="lg"
                            size="small"
                            :href="`https://www.google.com/maps?q=${getCoords(message).lat},${getCoords(message).lng}`"
                            target="_blank"
                            rel="noopener"
                        >
                            <v-icon start size="14">mdi-open-in-new</v-icon>
                            Abrir en Google Maps
                        </v-btn>
                    </div>

                    <!-- Botones / Listas (mensajes interactivos del bot) -->
                    <template v-else-if="componentsOf(message).kind">
                        <div
                            v-if="message.contexto"
                            class="chat-context"
                            @click="scrollToMessageContext(message.contexto.fb_message_id)"
                        >
                            <div class="chat-context-header">
                                <v-icon size="12">mdi-reply</v-icon>
                                Respondiste a
                            </div>
                            <div class="chat-context-body">{{ message.contexto.value || 'Multimedia' }}</div>
                        </div>
                        <p v-if="message.value" class="mb-2">{{ message.value }}</p>

                        <!-- Botones -->
                        <div
                            v-if="componentsOf(message).kind === 'buttons'"
                            class="chat-components chat-components-buttons"
                        >
                            <v-chip
                                v-for="(btn, i) in componentsOf(message).buttons"
                                :key="btn.id || i"
                                size="small"
                                variant="outlined"
                                color="sibot"
                                label
                            >
                                {{ btn.title || btn.id }}
                            </v-chip>
                        </div>

                        <!-- Lista -->
                        <div v-else class="chat-components chat-components-list">
                            <div
                                v-for="(section, si) in componentsOf(message).sections"
                                :key="si"
                                class="chat-list-section"
                            >
                                <div v-if="section.title" class="chat-list-section-title">
                                    {{ section.title }}
                                </div>
                                <div
                                    v-for="(row, ri) in (section.rows || [])"
                                    :key="row.id || ri"
                                    class="chat-list-row"
                                >
                                    <div class="chat-list-row-title">{{ row.title }}</div>
                                    <div v-if="row.description" class="chat-list-row-desc">
                                        {{ row.description }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Texto -->
                    <template v-else-if="message.value">
                        <div
                            v-if="message.contexto"
                            class="chat-context"
                            @click="scrollToMessageContext(message.contexto.fb_message_id)"
                        >
                            <div class="chat-context-header">
                                <v-icon size="12">mdi-reply</v-icon>
                                Respondiste a
                            </div>
                            <div class="chat-context-body">{{ message.contexto.value || 'Multimedia' }}</div>
                        </div>
                        <p class="mb-0">{{ message.value }}</p>
                    </template>

                    <!-- Metadata: hora + estado -->
                    <div class="chat-message-meta">
                        <template v-if="message.is_message_by_contact == 0">
                            <v-icon v-if="message.status == 0" size="14" class="chat-message-status-icon">mdi-clock-outline</v-icon>
                            <v-icon v-else-if="message.status == 1 || message.status == 2" size="14" class="chat-message-status-icon">mdi-check</v-icon>
                            <v-icon v-else-if="message.status == 3" size="14" class="chat-message-status-icon">mdi-check-all</v-icon>
                            <v-icon v-else-if="message.status == 4" size="14" class="chat-message-status-icon is-read">mdi-check-all</v-icon>
                            <v-icon v-else-if="message.status == 5" size="14" class="chat-message-status-icon is-failed">mdi-alert-circle-outline</v-icon>
                        </template>
                        <span>{{ new Date(message.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: false }) }}</span>
                    </div>
                </div>
            </div>
        </template>
        <div v-if="chatStore.messageSearch && !hasDisplayedMessages" class="chat-messages-empty">
            No se encontraron mensajes.
        </div>
    </div>

    <v-dialog v-model="dialogImage" max-width="900" class="sichat-dialog">
        <v-card>
            <div class="sichat-dialog-header">
                <div class="sichat-dialog-title">Vista previa</div>
                <v-btn icon variant="text" size="small" @click="dialogImage = false">
                    <v-icon>mdi-close</v-icon>
                </v-btn>
            </div>
            <v-img
                :src="imageDialog"
                :style="{ transform: `scale(${zoomLevel})`, transformOrigin: transformOrigin }"
                @wheel="handleZoomScroll"
            />
        </v-card>
    </v-dialog>
</template>

<script setup>
import { onMounted, ref, computed } from 'vue'
import { anchoPantalla, tamañoTitulos } from '@/Utils/Helpers';
import UserStore from '@/stores/UserStore';
import { useChatStore } from '@/stores/ChatStore';
import { useArticulosStore } from '@/stores/ArticulosStore';
import env from '@/env';
const chatStore = useChatStore();
const articulosStore = useArticulosStore();
const userStore = UserStore();
import { storeToRefs } from 'pinia'
const { messagesContainer } = storeToRefs(chatStore)

// Drop de un articulo arrastrado desde el panel de Articulos: se envia al
// instante. Solo reaccionamos si hay un articulo en arrastre (no a otros drags
// como pegar imagenes).
const isDropTarget = ref(false)

const onDragOver = (event) => {
    // types si esta disponible durante dragover (los valores no, por seguridad).
    if (!event.dataTransfer.types.includes('application/x-articulo')) return
    event.preventDefault()
    event.dataTransfer.dropEffect = 'copy'
    isDropTarget.value = true
}

const onDragLeave = () => {
    isDropTarget.value = false
}

const onDrop = async (event) => {
    const raw = event.dataTransfer.getData('application/x-articulo')
    if (!raw) return
    event.preventDefault()
    isDropTarget.value = false
    articulosStore.draggingArticulo = null
    let articulo
    try {
        articulo = JSON.parse(raw)
    } catch {
        return
    }
    await articulosStore.enviarArticulo(articulo)
}


const dialogImage = ref(); // Referencia para dialogImage
const zoomLevel = ref(.75); // Nivel de zoom
const transformOrigin = ref('center center'); // Origen de transformación para zoom
const zoomMode = ref(''); // Modo de zoom
const imageDialog = ref(''); // Diálogo de imagen

setTimeout(() => {
    const el = document.querySelector('.scroll-true')
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' })

        const inner = el.querySelector(':scope > *')
        if (inner) {
            inner.classList.add('highlight-message')
            inner.classList.add('marked-message') // borde verde persistente

            setTimeout(() => {
                inner.classList.remove('highlight-message')
            }, 2000)
        }
    }
}, 1000)

// Al acercarse al tope del historial, carga la pagina anterior. El umbral en
// px evita disparos en cada pixel; la busqueda activa desactiva la paginacion
// (el filtro opera solo sobre lo ya cargado).
const onScroll = (event) => {
    if (chatStore.messageSearch) return
    const el = event.target
    if (el.scrollTop <= 80) {
        chatStore.loadMensajesAntiguos()
    }
}

const scrollToMessageContext = (fbMessageId) => {
    const el = document.getElementById(`msg-${fbMessageId}`)
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' })
        el.classList.add('highlight-message')

        // Quitar el highlight después de un tiempo
        setTimeout(() => {
            el.classList.remove('highlight-message')
        }, 2000)
    }
}


const openImage = (image) => {
    imageDialog.value = image;
    dialogImage.value = true;
    zoomLevel.value = 1;
    transformOrigin.value = 'center center';
};

// Manejar zoom mediante scroll
const handleZoomScroll = (event) => {
    event.preventDefault(); // Prevenir comportamiento por defecto de scroll

    const img = event.target; // Referencia a la imagen
    const rect = img.getBoundingClientRect(); // Obtener posición y tamaño de la imagen

    const x = ((event.clientX - rect.left) / rect.width) * 100;
    const y = ((event.clientY - rect.top) / rect.height) * 100;

    transformOrigin.value = `${x}% ${y}%`;

    if (event.deltaY < 0) {
        zoomLevel.value = Math.min(zoomLevel.value + 0.1, 5); // Zoom in
    } else {
        zoomLevel.value = Math.max(zoomLevel.value - 0.1, 1); // Zoom out
    }
};

// Función para restablecer el zoom (no implementada)
const resetZoom = () => {
    zoomLevel.value = 1;
    transformOrigin.value = 'center center';
};


const getCoords = (message) => {
    try {
        const loc = JSON.parse(message.header_location)
        return { lat: loc.latitude, lng: loc.longitude }
    } catch {
        return { lat: 0, lng: 0 }
    }
}

// Arma el src de media según el canal: WhatsApp guarda un nombre de archivo
// relativo (necesita el prefijo del entorno); webchat guarda la URL completa.
const mediaSrc = (message, field) => {
    const raw = message?.[field]
    if (!raw) return ''
    if (/^https?:\/\//i.test(raw)) return raw          // URL absoluta (caso webchat)
    if (message?.channel === 'webchat') return raw      // webchat: usar tal cual
    const prefixByField = {
        header_image: env.imgWhatsapp_url,
        header_video: env.video_url,
        header_audio: env.audio_url,
        header_document: env.document,
    }
    return (prefixByField[field] || '') + raw
}

const messageSearchText = (message) => [
    message?.value,
    message?.message,
    message?.footer_text,
    message?.message_type,
].filter(Boolean).join(' ').toLowerCase()

const displayedMessageGroups = computed(() => {
    const search = chatStore.messageSearch?.trim().toLowerCase()
    if (!search) return chatStore.messages

    return Object.entries(chatStore.messages || {}).reduce((groups, [date, messages]) => {
        const filteredMessages = (messages || []).filter((message) =>
            messageSearchText(message).includes(search)
        )

        if (filteredMessages.length > 0) {
            groups[date] = filteredMessages
        }

        return groups
    }, {})
})

const hasDisplayedMessages = computed(() =>
    Object.values(displayedMessageGroups.value || {}).some((messages) => messages.length > 0)
)

// Decodifica message.components (JSON string) y distingue botones vs listas,
// con la misma heurística que el widget (WebChatHistoryResource).
const componentsOf = (message) => {
    const empty = { kind: null, buttons: [], sections: [] }
    let parsed = message?.components
    if (!parsed) return empty
    if (typeof parsed === 'string') {
        try { parsed = JSON.parse(parsed) } catch { return empty }
    }
    if (!Array.isArray(parsed) || parsed.length === 0) return empty
    const isList = parsed.some(s => s && typeof s === 'object' && 'rows' in s)
    return isList
        ? { kind: 'list', buttons: [], sections: parsed }
        : { kind: 'buttons', buttons: parsed, sections: [] }
}
</script>



<style scoped>
@import './../Styles/chat-styles.css';

.chat-media-audio {
    max-width: 280px;
    width: 100%;
}

.chat-load-older {
    display: flex;
    justify-content: center;
    padding: 8px 0;
}

/* Resaltado del area del chat mientras se arrastra un articulo encima. */
.chat-messages-area.is-drop-target {
    outline: 2px dashed rgb(var(--v-theme-sibot));
    outline-offset: -10px;
    background: color-mix(in srgb, rgb(var(--v-theme-sibot)) 6%, transparent);
}

.chat-drop-hint {
    align-items: center;
    background: color-mix(in srgb, rgb(var(--v-theme-sibot)) 14%, var(--sichat-surface));
    border: 1px solid rgb(var(--v-theme-sibot));
    border-radius: var(--radius-md);
    color: rgb(var(--v-theme-sibot));
    display: flex;
    flex-direction: column;
    font-size: var(--font-size-sm);
    font-weight: 600;
    gap: 4px;
    left: 50%;
    padding: var(--space-4) var(--space-6);
    pointer-events: none;
    position: sticky;
    top: 12px;
    transform: translateX(-50%);
    width: max-content;
    z-index: 2;
}

.chat-components {
    margin-top: 4px;
}

.chat-components-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.chat-components-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 200px;
}

.chat-list-section-title {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    opacity: 0.6;
    margin-bottom: 4px;
}

.chat-list-row {
    border: 1px solid rgba(0, 0, 0, 0.12);
    border-radius: 8px;
    padding: 6px 10px;
    margin-bottom: 4px;
}

.chat-list-row-title {
    font-size: 13px;
    font-weight: 500;
}

.chat-list-row-desc {
    font-size: 12px;
    opacity: 0.7;
}

/* Diferenciación remitente saliente: bot (teal, sin etiqueta) vs agente
   humano (acento naranja + etiqueta). El lado del contacto no se toca. */
.chat-message-sender {
    align-items: center;
    color: var(--sichat-orange);
    display: flex;
    font-size: 11px;
    font-weight: 600;
    gap: 3px;
    letter-spacing: 0.04em;
    margin-bottom: 4px;
    text-transform: uppercase;
}

.chat-message.sent.from-agent .chat-message-bubble {
    background: linear-gradient(135deg, color-mix(in srgb, var(--sichat-orange) 18%, transparent), color-mix(in srgb, var(--sichat-orange) 8%, transparent));
}

.v-theme--dark .chat-message.sent.from-agent .chat-message-bubble {
    background: linear-gradient(135deg, rgba(255, 127, 34, 0.22), rgba(255, 127, 34, 0.08));
}
</style>

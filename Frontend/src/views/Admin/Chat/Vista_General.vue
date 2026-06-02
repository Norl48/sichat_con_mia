<script setup>
// Importación de módulos y dependencias
import { ref, onMounted, computed, onUnmounted, onBeforeMount, watch } from 'vue';
import { pusher, initializePusher } from '@/plugins/pusher';
import ContactosService from '@/services/ContactosService';
import BotPhoneNumberService from '@/services/BotPhoneNumberService';
import UsuariosService from '@/services/UsuariosService';
import ConsultorService from '@/services/ConsultorService';
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs.js';
import env from '@/env';
import UserStore from '@/stores/UserStore';
import { nextTick } from 'vue'
import { anchoPantalla, tamañoTitulos } from '@/Utils/Helpers';
import { useChatStore } from '@/stores/ChatStore';
const chatStore = useChatStore();

// composables
import { useTimer } from '../Chat Functions/timer'
const { timer, startTimer, stopTimer } = useTimer()

import { useMessages } from '../Chat Functions/messages'
const {
  loadMensajes,
  handleFileUpload,
  messages,
  id_contacto,
  typeMessage,
  isReceiving,
  clear
} = useMessages()


import axios from 'axios';
import Mensajes from './Components/Mensajes.vue';
import Acciones from './Components/Acciones.vue';
import ArticulosView from './Components/Articulos.vue';
import { useRoute } from 'vue-router';

const AVATAR_PALETTE = [
  ['#128b7e', '#0b6158'],
  ['#ff7f22', '#c65b12'],
  ['#3b9eea', '#1576b8'],
  ['#4ade80', '#16a34a'],
  ['#a855f7', '#7e22ce'],
  ['#f59e0b', '#b45309'],
  ['#ec4899', '#be185d'],
  ['#64748b', '#334155'],
]

const hashString = (str) => {
  let h = 0
  for (let i = 0; i < (str?.length || 0); i++) h = (h * 31 + str.charCodeAt(i)) | 0
  return Math.abs(h)
}

const contactGradient = (contacto) => {
  if (!contacto) return AVATAR_PALETTE[0]
  const key = contacto.name || contacto.phone || String(contacto.id || '')
  const [a, b] = AVATAR_PALETTE[hashString(key) % AVATAR_PALETTE.length]
  return `linear-gradient(135deg, ${a}, ${b})`
}

const contactTimestamp = (contacto) => {
  const rawDate = contacto?.last_reply_at || contacto?.updated_at || contacto?.created_at
  if (!rawDate) return ''

  const date = new Date(rawDate)
  if (Number.isNaN(date.getTime())) return ''

  const today = new Date()
  const yesterday = new Date()
  yesterday.setDate(today.getDate() - 1)

  const sameDay = (a, b) =>
    a.getFullYear() === b.getFullYear()
    && a.getMonth() === b.getMonth()
    && a.getDate() === b.getDate()

  if (sameDay(date, today)) {
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: false })
  }

  if (sameDay(date, yesterday)) {
    return 'Ayer'
  }

  return date.toLocaleDateString([], { day: '2-digit', month: 'short' })
}

const searchableContactText = (contacto) => [
  contacto?.name,
  contacto?.phone,
  contacto?.last_message,
  contacto?.group_name,
].filter(Boolean).join(' ').toLowerCase()



// Definición de estados reactivos y referencias
const userStore = UserStore(); // Estado de usuario global
const consultores = ref([]); // Lista de contactos
const searchContact = ref(''); // Valor de búsqueda de contacto
const botPhoneNumbers = ref([]); // Números de WhatsApp activos para el filtro
const dialogReasignar = ref(false); // Diálogo de imagen

const botPhoneFilterOptions = computed(() => [
  { id: 'all', label: 'Todos los números' },
  ...botPhoneNumbers.value.map(n => ({ id: n.id, label: n.label })),
]);

const mensaje = ref('')
const nuevoConsultor = ref()
const usuarios = ref([])
const consultor = ref({})
const loadingInicio = ref(false)

const route = useRoute()

const actualizarConexion = async () => {
  if (userStore.user.isLogged && userStore.user.rol === 'CONSULTOR') {
    try {
      await ConsultorService.actualizarUltimaConexion({ id: userStore.user.id })
    } catch (e) {
      console.error('Error al actualizar el estado', e)
    }
  }
}

const playNotificationSound = () => {
  const audio = new Audio('https://cdn.pixabay.com/audio/2024/02/19/audio_e4043ea6be.mp3')
  audio.play()
}

// Función para cargar contactos al montar el componente
onMounted(async () => {
  const uc = route.query.uc
  const um = route.query.um

  chatStore.contactoSeleccionado = null
  chatStore.viewCarrito = false
  chatStore.botPhoneFilter = 'all'
  loadingInicio.value = true

  try {
    const { data } = await BotPhoneNumberService.list()
    botPhoneNumbers.value = (data.data || []).filter(n => n.is_active)
  } catch (e) {
    console.error('Error al cargar números de WhatsApp:', e)
  }

  await chatStore.loadContactos();
  await loadMensajes(chatStore.contactos)


  // Suscripción a Pusher para recibir mensajes en tiempo real

  loadingInicio.value = false

  await initializePusher()

  const channel = pusher.value.subscribe('chat');
  channel.bind('MessageSent', (newMessage) => {

    chatStore.loadContactos();
    if (chatStore.id_contacto) {
      loadMensajes(); // Cargar mensajes nuevamente
      chatStore.scrollToBottom(); // Desplazar al final
    }

    if (isReceiving.value) {
      if (!newMessage.is_change_status && newMessage.message.is_message_by_contact)
        playNotificationSound()
    } else {
      isReceiving.value = true
    }
  });
  pusher.value.connection.bind('ping', () => {
    if (chatStore.id_contacto) {
      loadMensajes(chatStore.contactos); // Llamar a la función con cada ping
    }
  });

  if (uc && um) {
    const contacto_busqueda = chatStore.contactos.find(it => it.id == uc)
    if (contacto_busqueda) {
      chatStore.um = um

      selectContacto(contacto_busqueda)
    }
  }
});



const loadingMessagesIcon = ref(false);
// Función para seleccionar un contacto
const selectContacto = async (contacto) => {
  chatStore.id_contacto = contacto.id;
  messages.value = []
  chatStore.messageSearch = ''
  chatStore.contactoSeleccionado = null;
  await loadMensajes(chatStore.contactos);

  chatStore.contactoSeleccionado = contacto;
  if (contacto.conversacion_activa) {

    startTimer(chatStore.contactoSeleccionado.inicio_conversacion);
  }

  await nextTick();
  chatStore.scrollToBottom();

  actualizarConexion()

};

// Computed para filtrar los contactos según la búsqueda
const filteredContactos = computed(() => {
  const search = searchContact.value?.trim().toLowerCase()
  if (!search) {

    return chatStore.contactos; // Si no hay búsqueda, mostrar todos los contactos
  }
  return chatStore.contactos.filter(contacto => searchableContactText(contacto).includes(search));
});

watch([() => chatStore.channelFilter, () => chatStore.botPhoneFilter], async () => {
  chatStore.contactoSeleccionado = null
  chatStore.id_contacto = false
  chatStore.messageSearch = ''
  await chatStore.loadContactos()
})

// Función para abrir imagen




const toggleConversacion = async () => {
  try {
    const payload = {
      id_contacto: chatStore.id_contacto,
      id_user: userStore.user.id,
    };

    stopTimer();
    if (chatStore.contactoSeleccionado.conversacion_activa) {
      await ContactosService.finalizarConversacion(payload);
      chatStore.contactoSeleccionado = null;
      showSuccessDialog("La conversación ha sido terminada.");
    } else {
      await ContactosService.iniciarConversacion(payload);
      chatStore.contactoSeleccionado.conversacion_activa = true;
      startTimer(new Date());
      showSuccessDialog("La conversación ha sido iniciada.");
    }

    actualizarConexion()
  } catch (e) {
    showErrorDialogTemprary(e);
  } finally {
    chatStore.loadContactos()
  }
};

const isMobile = ref(false);


const checkMobileView = () => {
  isMobile.value = window.innerWidth <= 768;
};


window.addEventListener('resize', checkMobileView);
onMounted(() => {
  checkMobileView();
});



const computedMaxHeight = computed(() => {
  return anchoPantalla() > 725 ? 'calc(100vh - 37vh)' : 'calc(100vh - 30vh)';
})


const reasignar = async () => {
  try {
    const payload = {
      'id_contact': chatStore.contactoSeleccionado.id,
      'id_user': nuevoConsultor.value,
      'mensaje': mensaje.value
    }

    const response = await ConsultorService.reasignar(payload)
    showSuccessDialog("Reasignado correctamente");
  }
  catch (e) {
    console.error(e)
    showErrorDialogTemprary(e);
  }
  finally {
    dialogReasignar.value = false
  }
}

const reasignarDialogo = async () => {
  try {
    const res = await ConsultorService.get()
    consultores.value = res.data.dataset
    console.log('consultores', consultores.value);
    console.log('consultoresPasado', chatStore.contactoSeleccionado.user_id);


    dialogReasignar.value = true

    consultor.value = consultores.value.find(
      consul => Number(consul.id) === Number(chatStore.contactoSeleccionado.user_id)
    );
    console.log('consultor', consultor.value)
  }
  catch (e) {
    console.error(e)
    showErrorDialogTemprary(e);
  }

}

const closeConversation = () => {
  chatStore.id_contacto = false
  chatStore.contactoSeleccionado = false
  chatStore.viewCarrito = false
  chatStore.messageSearch = ''
}







</script>


<template>
  <div class="chat-shell">
    <!-- ============ Lista de contactos ============ -->
    <aside
      class="chat-card chat-contacts"
      v-if="(!chatStore.viewCarrito || !chatStore.contactoSeleccionado) && (!chatStore.contactoSeleccionado || !isMobile)"
    >
      <div class="chat-contacts-header">
        <v-icon size="20" color="sibot">mdi-account-multiple-outline</v-icon>
        <h2>Contactos</h2>
      </div>
      <div class="chat-contacts-search">
        <v-text-field
          v-model="searchContact"
          prepend-inner-icon="mdi-magnify"
          placeholder="Buscar contacto…"
          variant="outlined"
          density="compact"
          hide-details
          rounded="lg"
          clearable
        />
        <v-btn-toggle
          v-model="chatStore.channelFilter"
          density="compact"
          variant="outlined"
          mandatory
          class="chat-channel-filter"
        >
          <v-btn size="x-small" value="all">Todos</v-btn>
          <v-btn size="x-small" value="whatsapp" prepend-icon="mdi-whatsapp">WhatsApp</v-btn>
          <v-btn size="x-small" value="webchat" prepend-icon="mdi-web">Web</v-btn>
        </v-btn-toggle>
        <v-select
          v-if="botPhoneNumbers.length > 0"
          v-model="chatStore.botPhoneFilter"
          :items="botPhoneFilterOptions"
          item-title="label"
          item-value="id"
          density="compact"
          variant="outlined"
          hide-details
          rounded="lg"
          prepend-inner-icon="mdi-whatsapp"
          class="chat-phone-filter mt-2"
        />
      </div>

      <div v-if="!loadingInicio" class="chat-contacts-list">
        <button
          v-for="contacto in filteredContactos"
          :key="contacto.id"
          type="button"
          class="chat-contact-item"
          :class="{ 'is-active': chatStore.contactoSeleccionado?.id === contacto.id }"
          @click="selectContacto(contacto)"
        >
          <div
            class="chat-contact-avatar"
            :style="{ background: contactGradient(contacto) }"
          >
            <span v-if="userStore.user.permiso == 'CELULAR'">#</span>
            <span v-else>{{ contacto.name?.substring(0, 1) }}</span>
          </div>
          <div class="chat-contact-body">
            <span class="chat-contact-name">
              <template v-if="userStore.user.permiso == 'CELULAR'">{{ contacto.phone.replace(/^52?1/, '') }}</template>
              <template v-else>{{ contacto.name }}</template>
            </span>
            <span class="chat-contact-last">{{ contacto.last_message || 'Sin mensajes aún' }}</span>
          </div>
          <div class="chat-contact-meta">
            <span v-if="contactTimestamp(contacto)" class="chat-contact-time">
              {{ contactTimestamp(contacto) }}
            </span>
            <v-icon
              :icon="contacto.webchat_visitor_id ? 'mdi-web' : 'mdi-whatsapp'"
              :color="contacto.webchat_visitor_id ? 'info' : 'success'"
              size="x-small"
            />
            <span v-if="contacto.unread_messages_count > 0" class="chat-contact-badge">
              {{ contacto.unread_messages_count > 99 ? '+99' : contacto.unread_messages_count }}
            </span>
            <span v-if="contacto.conversacion_activa" class="activity-status-dot" style="color: var(--sichat-success);" />
          </div>
        </button>
      </div>
      <div v-else class="chat-contacts-list">
        <v-skeleton-loader type="list-item-avatar@6" />
      </div>
    </aside>

    <!-- ============ Conversación ============ -->
    <section
      class="chat-card chat-conversation"
      v-if="chatStore.contactoSeleccionado || !isMobile"
    >
      <!-- Estado vacío -->
      <div v-if="!chatStore.contactoSeleccionado" class="chat-conversation-empty">
        <img src="/Sichat.png" alt="Sichat" />
        <p class="chat-conversation-empty-text">
          Selecciona un contacto a la izquierda para iniciar la conversación.
        </p>
      </div>

      <!-- Cabecera de conversación -->
      <template v-else>
        <header class="chat-conversation-header">
          <button v-if="isMobile" class="chat-composer-iconbtn" type="button" @click="closeConversation()" aria-label="Volver">
            <v-icon>mdi-arrow-left</v-icon>
          </button>

          <div class="chat-conversation-identity">
            <div
              class="chat-contact-avatar"
              :style="{ background: contactGradient(chatStore.contactoSeleccionado) }"
            >
              <span v-if="userStore.user.permiso == 'CELULAR'">#</span>
              <span v-else>{{ chatStore.contactoSeleccionado?.name?.substring(0, 1) }}</span>
            </div>
            <div class="d-flex flex-column" style="min-width: 0;">
              <span class="chat-conversation-name" v-if="userStore.user.permiso == 'TODO' || userStore.user.permiso == 'NOMBRE'">
                {{ chatStore.contactoSeleccionado?.name }}
              </span>
              <span class="chat-conversation-phone" v-if="userStore.user.permiso == 'TODO' || userStore.user.permiso == 'CELULAR'">
                {{ chatStore.contactoSeleccionado?.phone.replace(/^52?1/, '') }}
              </span>
            </div>
          </div>

          <v-text-field
            v-model="chatStore.messageSearch"
            class="chat-message-filter"
            prepend-inner-icon="mdi-magnify"
            placeholder="Filtrar mensajes..."
            variant="outlined"
            density="compact"
            hide-details
            rounded="lg"
            clearable
          />

          <div class="chat-conversation-actions">
            <span v-if="chatStore.contactoSeleccionado.is_chat_with_admin == 1" class="chat-admin-badge">
              <v-icon size="12">mdi-shield-account</v-icon>
              Modo admin
            </span>

            <span v-if="chatStore.contactoSeleccionado?.conversacion_activa" class="chat-timer">
              <span class="chat-timer-dot" />
              <span>{{ timer }}</span>
            </span>

            <!-- Botones rol consultor -->
            <template v-if="userStore.user.rol !== 'ADMIN'">
              <v-btn
                v-if="!chatStore.contactoSeleccionado.conversacion_activa"
                class="sichat-primary-action"
                rounded="lg"
                size="small"
                elevation="0"
                @click="toggleConversacion"
              >
                <v-icon start>mdi-timer-play-outline</v-icon>
                Iniciar
              </v-btn>
              <v-btn
                v-if="chatStore.contactoSeleccionado.conversacion_activa"
                color="error"
                variant="tonal"
                rounded="lg"
                size="small"
                @click="toggleConversacion"
              >
                <v-icon start>mdi-timer-stop-outline</v-icon>
                Terminar
              </v-btn>
            </template>

            <!-- Botones rol admin -->
            <template v-else>
              <v-btn
                v-if="chatStore.contactoSeleccionado.user_id && !chatStore.contactoSeleccionado.conversacion_activa"
                variant="tonal"
                color="sibot"
                rounded="lg"
                size="small"
                @click="reasignarDialogo()"
              >
                <v-icon start>mdi-account-switch-outline</v-icon>
                Reasignar
              </v-btn>
              <v-btn
                v-if="chatStore.contactoSeleccionado.conversacion_activa"
                color="error"
                variant="tonal"
                rounded="lg"
                size="small"
                @click="toggleConversacion"
              >
                <v-icon start>mdi-timer-stop-outline</v-icon>
                Terminar
              </v-btn>
            </template>

            <button
              v-if="env.AGENTE_DE_VENTAS"
              type="button"
              class="chat-composer-iconbtn"
              @click="chatStore.viewCarrito = !chatStore.viewCarrito"
              :aria-label="chatStore.viewCarrito ? 'Cerrar carrito' : 'Abrir carrito'"
            >
              <v-icon>{{ chatStore.viewCarrito ? 'mdi-cart-off' : 'mdi-cart-outline' }}</v-icon>
            </button>

            <button
              v-if="!chatStore.viewCarrito && !isMobile"
              type="button"
              class="chat-composer-iconbtn"
              @click="closeConversation()"
              aria-label="Cerrar conversación"
            >
              <v-icon>mdi-close</v-icon>
            </button>
          </div>
        </header>

        <!-- Mensajes -->
        <Mensajes />

        <!-- Composer -->
        <Acciones />
      </template>
    </section>

    <!-- ============ Carrito de artículos ============ -->
    <ArticulosView />

    <!-- ============ Dialog Reasignar ============ -->
    <v-dialog v-model="dialogReasignar" max-width="600" class="sichat-dialog">
      <v-card>
        <div class="sichat-dialog-header">
          <div class="sichat-dialog-title">
            <v-icon size="20" class="me-2">mdi-account-switch-outline</v-icon>
            Reasignar contacto
          </div>
          <v-btn icon variant="text" size="small" @click="dialogReasignar = false">
            <v-icon>mdi-close</v-icon>
          </v-btn>
        </div>
        <div class="sichat-dialog-body">
          <div class="reasignar-current">
            <span class="reasignar-label">Consultor actual</span>
            <strong>{{ consultor?.name || '—' }}</strong>
          </div>
          <v-autocomplete
            v-model="nuevoConsultor"
            :items="consultores"
            item-value="id"
            item-title="name"
            label="Nuevo consultor"
            prepend-inner-icon="mdi-account-outline"
            variant="outlined"
            density="comfortable"
            rounded="lg"
            class="mb-3"
          />
          <v-text-field
            v-model="mensaje"
            label="Motivo de la reasignación"
            prepend-inner-icon="mdi-comment-text-outline"
            variant="outlined"
            density="comfortable"
            rounded="lg"
          />
          <v-btn class="mt-4 sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="reasignar">
            <v-icon start>mdi-check</v-icon>
            Reasignar
          </v-btn>
        </div>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
@import './Styles/chat-styles.css';

.reasignar-current {
  background: var(--sichat-surface-sunken);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-md);
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin-bottom: var(--space-3);
  padding: var(--space-3) var(--space-4);
}

.reasignar-label {
  color: var(--sichat-muted);
  font-size: var(--font-size-xs);
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.reasignar-current strong {
  color: var(--sichat-ink);
  font-size: var(--font-size-md);
}
</style>

import { computed, ref, nextTick } from "vue";
import { defineStore } from "pinia";
import axios from "axios";
import ContactosService from "@/services/ContactosService";
import { showErrorDialogTemprary } from "@/Utils/Dialogs";
import UserStore from "./UserStore";
const userStore = UserStore();

export const useChatStore = defineStore(
  "ChatStore",
  () => {
    // Variables
    const loading = ref(false);
    const id_contacto = ref(false);
    const contactos = ref([]);
    const contacto = ref();
    const contactoSeleccionado = ref();
    const contactColors = ref([]);
    const messages = ref([]);
    const messagesContainer = ref(null);
    // Paginacion del historial: oldest_id es el id mas viejo cargado, has_more
    // indica si quedan mensajes anteriores por traer al hacer scroll arriba.
    const oldestId = ref(null);
    const hasMore = ref(false);
    const loadingOlder = ref(false);
    const viewCarrito = ref(false);
    const um = ref('');
    const channelFilter = ref('all');
    const botPhoneFilter = ref('all');
    const messageSearch = ref('');

    //=========================== Metodos =========================

    const scrollToBottom = () => {
      const container = messagesContainer.value;
      if (container) {
        container.scrollTop = container.scrollHeight; // Desplazar el contenedor de mensajes al final
      }
    };

    // Fusiona un bloque de mensajes mas viejos (mismo shape agrupado por fecha
    // { 'Y-m-d': [msgs asc] }) delante de los ya cargados. Las claves de fecha
    // 'Y-m-d' ordenan cronologicamente como strings; dentro de una fecha los
    // mensajes viejos (id menor) van primero.
    const prependGroups = (olderGroups) => {
      const dates = Array.from(
        new Set([...Object.keys(olderGroups || {}), ...Object.keys(messages.value || {})])
      ).sort();

      const merged = {};
      for (const date of dates) {
        const older = (olderGroups && olderGroups[date]) || [];
        const current = (messages.value && messages.value[date]) || [];
        merged[date] = [...older, ...current];
      }
      messages.value = merged;
    };

    // Carga la pagina anterior del historial conservando la posicion visual:
    // mide la altura antes de insertar y reajusta scrollTop despues para que
    // el mensaje que el usuario estaba viendo no salte.
    const loadMensajesAntiguos = async () => {
      if (!id_contacto.value || !hasMore.value || loadingOlder.value) return;

      loadingOlder.value = true;
      const container = messagesContainer.value;
      const prevHeight = container ? container.scrollHeight : 0;
      const prevTop = container ? container.scrollTop : 0;

      try {
        const response = await ContactosService.getMensajesConversacion({
          id_contacto: id_contacto.value,
          before_id: oldestId.value,
        });
        const dataset = response.data.dataset;
        prependGroups(dataset.messages || {});
        oldestId.value = dataset.oldest_id ?? oldestId.value;
        hasMore.value = !!dataset.has_more;

        await nextTick();
        if (container) {
          container.scrollTop = container.scrollHeight - prevHeight + prevTop;
        }
      } catch (e) {
        showErrorDialogTemprary(e);
      } finally {
        loadingOlder.value = false;
      }
    };

    const groupedMessages = computed(() => {
      let messagesModify = messages.value.reduce((groups, message) => {
        const createdAt = new Date(message.created_at);

        // Validar si la fecha es válida
        if (!isNaN(createdAt)) {
          const date = createdAt.toLocaleDateString(undefined, {
            day: "numeric",
            month: "long",
            year: "numeric",
          }); // Formato de fecha amigable

          if (!groups[date]) {
            groups[date] = []; // Crear grupo si no existe
          }
          groups[date].push(message); // Agregar mensaje al grupo de la fecha
        } else {
          // Manejo de mensajes con created_at no válido
          if (!groups["Invalid Date"]) {
            groups["Invalid Date"] = [];
          }
          groups["Invalid Date"].push(message);
        }

        return groups; // Retornar grupos de mensajes
      }, {});
      scrollToBottom();
      return messagesModify;
    });

    // Función para cargar contactos desde el backend
    const loadContactos = async () => {
      loading.value = true; // Mostrar estado de carga
      try {
        if (userStore.user.rol === "ADMIN") {
          const response = await ContactosService.getAllChat(1, channelFilter.value, botPhoneFilter.value); // Llamada al servicio de contactos
          contactos.value = await response.data.dataset.data; // Almacenar contactos obtenidos
        } else {
          const response = await ContactosService.getByConsultor(
            { ...userStore.user, channel: channelFilter.value, bot_phone_id: botPhoneFilter.value }
          );
          contactos.value = await response.data.dataset; // Almacenar contactos obtenidos
        }

        // rellenar con colores random los avatares de los contactos
        if (contactos.value.length !== contactColors.value.length) {
          contactos.value.forEach((it) => {
            if (!contactColors.value.find((it2) => it2.id === it.id)) {
              contactColors.value.push({
                id: it.id,
                color: getRandomRGBColor(),
              });
            }
          });
        }
      } catch (e) {
        showErrorDialogTemprary(e); // Mostrar error si ocurre
      } finally {
        loading.value = false; // Ocultar estado de carga
      }
    };


    const getRandomRGBColor = () => {
      return (
        "rgb(" +
        Math.random() * 255 +
        ", " +
        Math.random() * 255 +
        ", " +
        Math.random() * 255 +
        ")"
      );
    };

    return {
      loading,
      id_contacto,
      um,
      contactos,
      contacto,
      contactColors,
      contactoSeleccionado,
      messages,
      groupedMessages,
      messagesContainer,
      viewCarrito,
      channelFilter,
      botPhoneFilter,
      messageSearch,
      oldest_id: oldestId,
      has_more: hasMore,
      loadingOlder,
      loadContactos,
      scrollToBottom,
      loadMensajesAntiguos,
    };
  }
  // {
  //   persist: {
  //     key: "chat-store",
  //     storage: localStorage,
  //     paths: [],
  //   },
  // }
);

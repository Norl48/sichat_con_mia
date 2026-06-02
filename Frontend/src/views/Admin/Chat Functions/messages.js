import ContactosService from "@/services/ContactosService";
import {
  showConfirmDialog,
  showErrorDialogTemprary,
  showSuccessDialog,
} from "@/Utils/Dialogs";
import { computed, ref, nextTick } from "vue";
import { useChatStore } from "@/stores/ChatStore";
const chatStore = useChatStore();

export function useMessages() {
  const messages = ref([]); // Lista de mensajes
  const newMessage = ref(""); // Nuevo mensaje
  const selectedImage = ref(null); // Imagen seleccionada
  const recordedAudio = ref(null); // Audio grabado
  const audioChunks = ref([]); // Trozos de audio grabado
  const selectedDocument = ref(null); // Documento seleccionado
  const typeMessage = ref("text"); // Tipo de mensaje
  const isReceiving = ref(true); // Bandera para mensaje por consultor o admin
  const searchMessage = ref(""); // variable para buscar entre los mensajes

  // conjunto de setters para las variables
  const setAudioChunks = (value) => {
    audioChunks.value = value;
  };

  const addToAudioChunks = (value) => {
    audioChunks.value.push(value);
  };

  const setRecordedAudio = (value) => {
    recordedAudio.value = value;
  };

  const sendMessage = async (contactos) => {
    if (!newMessage.value.trim() || !chatStore.contactoSeleccionado) return;

    // Crear el mensaje con el mismo formato que el de la base de datos
    const payload = {
      id: Date.now(), // ID temporal
      created_at: new Date().toISOString(),
      is_message_by_contact: 0,
      message: newMessage.value,
      phone: chatStore.contactoSeleccionado.phone,
      ai_bot_has_replied: 0,
      bot_has_replied: 0,
      buttons: "[]",
      campaign_id: 1,
      company_id: null,
      components: "",
      contact_id: chatStore.contactoSeleccionado.id,
      error: "",
      estatus_atencion_filter: null,
      fb_message_id: null,
      footer_text: "",
      header_location: "",
      header_audio: null,
      header_document: "",
      header_image: "",
      header_video: "",
      is_campign_messages: 0,
      message_type: 1,
      read: 0,
      status: 0,
      value: newMessage.value,
    };
    const createdAt = new Date(payload.created_at).toISOString().split("T")[0];

    if (!chatStore.messages[createdAt]) {
      chatStore.messages[createdAt] = []; // Inicializa si no existe
    }

    chatStore.messages[createdAt].push(payload);


    newMessage.value = ""; // Limpiar el campo de entrada

    // await nextTick();
    chatStore.scrollToBottom();

    try {
      await ContactosService.enviarMensaje(payload);
      // loadMensajes();
    } catch (e) {
      if (e.response && e.response.status === 508) {
        showErrorDialogTemprary(
          "El servidor está sobrecargado. Por favor, intenta de nuevo más tarde."
        );
      }
      showErrorDialogTemprary(e);
      // Elimina el mensaje si falla el envío
      messages.value = messages.value.filter((msg) => msg.id !== payload.id);
    }
  };

  const sendImageMessage = async () => {
    if (!selectedImage.value || !chatStore.contactoSeleccionado) return;

    const formData = new FormData();
    formData.append("phone", chatStore.contactoSeleccionado.phone);
    formData.append("file", selectedImage.value);

    try {
      typeMessage.value = "text"; // Definir tipo de mensaje como texto
      newMessage.value = "";
      const response = await ContactosService.enviarImagen(formData); // Enviar imagen al backend

      if (response.status === 200) {
        selectedImage.value = null; // Limpiar la imagen seleccionada
        // await nextTick(); // Esperar actualización del DOM
        chatStore.scrollToBottom(); // Desplazar hacia abajo
      } else {
        showErrorDialogTemprary("Error al enviar la imagen."); // Mostrar error si ocurre
      }
    } catch (e) {
      showErrorDialogTemprary(e); // Mostrar error
    }
  };

  const sendAudioMessage = async (contactos) => {
    if (!recordedAudio.value || !chatStore.contactoSeleccionado) return; // Validar que exista audio grabado y contacto seleccionado

    const audioBlob = new Blob(audioChunks.value, { type: "audio/mp3" }); // Crear Blob de audio
    const formData = new FormData(); // Crear objeto FormData
    formData.append("phone", chatStore.contactoSeleccionado.phone); // Agregar teléfono
    formData.append("file", audioBlob, "audio.mp3"); // Agregar archivo de audio

    try {
      const response = await ContactosService.enviarAudio(formData); // Enviar audio al backend

      if (response.status === 200) {
        // Agregar mensaje de audio localmente

        const payload = {
          phone: chatStore.contactoSeleccionado.phone,
          file: recordedAudio.value,
          created_at: new Date().toISOString(),
          is_message_by_contact: false,
        };

        const createdAt = new Date(payload.created_at)
          .toISOString()
          .split("T")[0];

        if (!chatStore.messages[createdAt]) {
          chatStore.messages[createdAt] = []; // Inicializa si no existe
        }

        chatStore.messages[createdAt].push(payload);

        // Limpiar audio grabado
        recordedAudio.value = null;
        audioChunks.value = [];
        loadMensajes(contactos); // Recargar mensajes nuevamente
        // await nextTick(); // Esperar actualización del DOM
        chatStore.scrollToBottom(); // Desplazar al final
      } else {
        showErrorDialogTemprary("Error al enviar el audio."); // Mostrar error
      }
    } catch (e) {
      showErrorDialogTemprary(e); // Mostrar error
    }
  };

  const sendDocumentMessage = async (contactos) => {
    if (!selectedDocument.value || !chatStore.contactoSeleccionado) return; // Verificar si hay documento y contacto seleccionado

    const formData = new FormData(); // Crear objeto FormData
    formData.append("phone", chatStore.contactoSeleccionado.phone); // Agregar número de teléfono
    formData.append("file", selectedDocument.value); // Agregar documento seleccionado
    selectedDocument.value = null;
    newMessage.value = "";
    typeMessage.value = "text";
    try {
      const response = await ContactosService.enviarDocumento(formData); // Enviar documento al backend
      if (response.status === 200) {
        loadMensajes(contactos); // Recargar mensajes nuevamente
        selectedDocument.value = null;
        newMessage.value = ""; // Limpiar el documento seleccionado

        // await nextTick(); // Esperar actualización del DOM
        chatStore.scrollToBottom(); // Desplazar hacia abajo
      } else {
        showErrorDialogTemprary("Error al enviar el documento."); // Mostrar error si ocurre
      }
    } catch (e) {
      showErrorDialogTemprary(e); // Mostrar error
    }
  };

  const loadMensajes = async () => {
    if (!chatStore.id_contacto) {
      return; // Verificar si hay contacto seleccionado
    }

    chatStore.loading = true; // Mostrar estado de carga
    try {
      const payload = {
        id_contacto: chatStore.id_contacto,
      };
      const response = await ContactosService.getMensajesConversacion(payload); // Llamada a servicio

      const dataset = await response.data.dataset;
      chatStore.messages = dataset.messages || {}; // Asignar mensajes obtenidos (pagina inicial)
      chatStore.oldest_id = dataset.oldest_id ?? null; // cursor para cargar mas viejos
      chatStore.has_more = !!dataset.has_more; // hay historial anterior por cargar


      const index = chatStore.contactos?.findIndex(
        (it) => it.id === chatStore.id_contacto
      );
      if (index !== -1) {
        chatStore.contactos[index].unread_messages_count = 0;
      }

      if (chatStore.um) {
        const allMessages = Object.values(chatStore.messages).flat()
        const m = allMessages.find(it => it.id == chatStore.um)
        m.scroll = true
        
        chatStore.um = null
      } else {
        chatStore.scrollToBottom(); // Desplazar el contenedor de mensajes hacia abajo
      }

      // await nextTick(); // Espera a que se actualice el DOM
    } catch (e) {
      showErrorDialogTemprary(e); // Mostrar error si ocurre
    } finally {
      chatStore.loading = false; // Ocultar estado de carga
    }
  };

  const computedMessages = computed(() => {
    if (searchMessage.value) {
      return messages.value.filter((it) =>
        it.value.toLowerCase().includes(searchMessage.value.toLowerCase())
      );
    }

    return messages.value;
  });

  const handleFileUpload = (event, fileFromPaste = null) => {
    const file = fileFromPaste || event?.target?.files[0];
    // newMessage.value.filename = file.name
    typeMessage.value = "imagen";
    if (file) {
      selectedImage.value = file; // Almacenar la imagen seleccionada
    }
    if (fileFromPaste) {
      sendImageMessage();
    }
  };

  const previewImageUrl = ref("");
  // Función para manejar la carga de archivo de documento
  const handleFileUploadDocument = (event) => {
    const file = event.target.files[0]; // Obtener el archivo cargado
    const validTypes = [
      "application/pdf",
      "application/vnd.ms-excel",
      "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
      "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
    ];

    if (file && validTypes.includes(file.type)) {
      selectedDocument.value = file; // Almacenar el documento seleccionado
    } else {
      showErrorDialogTemprary(
        "Tipo de archivo no soportado. Solo se permiten archivos PDF, XLS o DOCX."
      ); // Mostrar error si el archivo no es válido
    }
  };

  const clear = () => {
    (selectedImage.value = null),
      (selectedDocument.value = null),
      (newMessage.value = "");
  };

  return {
    sendMessage,
    sendImageMessage,
    sendAudioMessage,
    sendDocumentMessage,
    loadMensajes,
    handleFileUpload,
    handleFileUploadDocument,
    // groupedMessages,
    messages,
    newMessage,
    selectedImage,
    recordedAudio,
    audioChunks,
    selectedDocument,
    typeMessage,
    isReceiving,
    searchMessage,
    computedMessages,
    setAudioChunks,
    addToAudioChunks,
    setRecordedAudio,
    clear,
  };
}

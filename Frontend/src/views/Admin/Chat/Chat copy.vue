<script setup>
// Importación de módulos y dependencias
import { ref, onMounted, computed, onUnmounted, onBeforeMount } from 'vue';
import { pusher, initializePusher } from '@/plugins/pusher';
import ContactosService from '@/services/ContactosService';
import UsuariosService from '@/services/UsuariosService';
import ConsultorService from '@/services/ConsultorService';
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs.js';
import env from '@/env';
import UserStore from '@/stores/UserStore';
import { nextTick } from 'vue'
import { anchoPantalla, tamañoTitulos } from '@/Utils/Helpers';

// composables
import { useTimer } from '../../views/Admin/Chat Functions/timer'
const { timer, startTimer, stopTimer } = useTimer()

import { useMessages } from '../../views/Admin/Chat Functions/messages'
const {
  sendMessage,
  sendImageMessage,
  sendAudioMessage,
  sendDocumentMessage,
  loadMensajes,
  scrollToBottom,
  handleFileUpload,
  showPreview,
  handleFileUploadDocument,
  groupedMessages,
  messages,
  newMessage,
  contactoSeleccionado,
  recordedAudio,
  audioChunks,
  id_contacto,
  loading,
  messagesContainer,
  typeMessage,
  isReceiving,
  searchMessage,
  setAudioChunks,
  setRecordedAudio,
  addToAudioChunks,
  clear
} = useMessages()

import { useLocation } from '../../views/Admin/Chat Functions/location'
import axios from 'axios';
const {
  linkUbicacion,
  tipoUbicacion,
  sendLocationMessage,
  getAddressFromCoordinates,
  extractCoordinatesFromGoogleMapsLink,
  expandShortUrl,
  sendLocationFromLink
} = useLocation()
const videoFile = ref(null); // Archivo de video seleccionado
const videoCaption = ref(""); // Subtítulo opcional para el video

const handleFileUploadVideo = (event) => {
  const file = event.target.files[0]; // Seleccionar el archivo cargado
  if (!file) {
    showErrorDialogTemprary("No se seleccionó ningún archivo.");
    return;
  }

  // Validar extensiones permitidas
  const allowedExtensions = ["mp4", "avi", "mov", "mkv", "webm"];
  const fileExtension = file.name.split(".").pop().toLowerCase();

  if (!allowedExtensions.includes(fileExtension)) {
    showErrorDialogTemprary(
      "Solo se permiten archivos de video: .mp4, .avi, .mov, .mkv, .webm"
    );
    return;
  }

  videoFile.value = file; // Almacenar el archivo para enviarlo
};

const sendVideoFile = async () => {
  if (!videoFile.value) {
    showErrorDialogTemprary("No hay ningún archivo cargado para enviar.");
    return;
  }

  try {
    const formData = new FormData();
    formData.append("file", videoFile.value); // Archivo
    formData.append("phone", contactoSeleccionado.value.phone); // Teléfono del destinatario
    formData.append("caption", videoCaption.value); // Subtítulo opcional

    const response = await axios.post("send-video", formData, {
      headers: {
        "Content-Type": "multipart/form-data",
      },
    });

    if (response.data.status === "Success") {
      showSuccessDialog("Video enviado exitosamente.");
      videoFile.value = null; // Limpiar el archivo después del envío
      videoCaption.value = ""; // Limpiar el subtítulo
    }
  } catch (error) {
    showErrorDialogTemprary("Error al enviar el video: " + error.message);
  }
};


const mediaRecorder = ref(null)
const isRecording = ref(false)
const compressedFile = ref(null);

const startRecording = async (audioChunks, setAudioChunks, setRecordedAudio, addToAudioChunks) => {
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true }) // Solicitar acceso al micrófono
    mediaRecorder.value = new MediaRecorder(stream) // Crear MediaRecorder
    setAudioChunks([]) // Inicializar trozos de audio

    mediaRecorder.value.ondataavailable = (event) => {
      addToAudioChunks(event.data) // Almacenar trozos de audio
    }

    mediaRecorder.value.onstop = () => {
      const audioBlob = new Blob(audioChunks, { type: 'audio/mp3' }) // Crear Blob de audio
      setRecordedAudio(URL.createObjectURL(audioBlob)) // Crear URL para reproducir
    }

    mediaRecorder.value.start() // Iniciar grabación
    isRecording.value = true // Cambiar estado de grabación
  } catch (error) {
    showErrorDialogTemprary("Error al acceder al micrófono: " + error.message) // Mostrar error
  }
}

// Función para detener la grabación
const stopRecording = () => {
  mediaRecorder.value.stop() // Detener grabación
  isRecording.value = false // Cambiar estado de grabación
}

// Función para reproducir audio grabado
const playAudio = (recordedAudio) => {
  if (recordedAudio) {
    const audio = new Audio(recordedAudio) // Crear nuevo objeto de audio
    audio.play() // Reproducir audio
  }
}

// Definición de estados reactivos y referencias
const userStore = UserStore(); // Estado de usuario global
const contactos = ref([]); // Lista de contactos
const consultores = ref([]); // Lista de contactos
const searchContact = ref(''); // Valor de búsqueda de contacto
const imageDialog = ref(''); // Diálogo de imagen
const dialogReasignar = ref(false); // Diálogo de imagen
const dialogImage = ref(); // Referencia para dialogImage
const zoomLevel = ref(1); // Nivel de zoom
const transformOrigin = ref('center center'); // Origen de transformación para zoom
const zoomMode = ref(''); // Modo de zoom
const contactColors = ref([]); // Colores asociados a los contactos
const contacto = ref({})
const mensaje = ref('')
const nuevoConsultor = ref()
const usuarios = ref([])
const consultor = ref({})
const loadingInicio = ref(false)


const playNotificationSound = () => {
  const audio = new Audio('https://cdn.pixabay.com/audio/2024/02/19/audio_e4043ea6be.mp3')
  audio.play()
}

// Función para cargar contactos al montar el componente
onMounted(async () => {
  loadingInicio.value = true
  await loadContactos();
  await loadMensajes(contactos.value)

  // Suscripción a Pusher para recibir mensajes en tiempo real

  loadingInicio.value = false

  await initializePusher()

  const channel = pusher.value.subscribe('chat');
  channel.bind('MessageSent', () => {
    loadContactos();
    if (id_contacto.value) {
      loadMensajes(contactos.value); // Cargar mensajes nuevamente
      scrollToBottom(); // Desplazar al final
    }

    if (isReceiving.value) {
      playNotificationSound()
    } else {
      isReceiving.value = true
    }
  });
  pusher.value.connection.bind('ping', () => {
    if (id_contacto.value) {
      loadMensajes(contactos.value); // Llamar a la función con cada ping
    }
  });
});

// Función para cargar contactos desde el backend
const loadContactos = async () => {
  loading.value = true; // Mostrar estado de carga
  const page = 1
  try {
    if (userStore.user.rol === 'ADMIN') {
      const response = await ContactosService.getAllChat(page); // Llamada al servicio de contactos
      contactos.value = await response.data.dataset.data // Almacenar contactos obtenidos
    } else {
      const response = await ContactosService.getByConsultor(userStore.user);

      contactos.value = await response.data.dataset // Almacenar contactos obtenidos
    }

    // rellenar con colores random los avatares de los contactos
    if (contactos.value.length !== contactColors.value.length) {
      contactos.value.forEach(it => {
        if (!contactColors.value.find(it2 => it2.id === it.id)) {
          contactColors.value.push({
            id: it.id,
            color: getRandomRGBColor()
          })
        }
      })
    }

  } catch (e) {
    showErrorDialogTemprary(e); // Mostrar error si ocurre
  } finally {
    loading.value = false; // Ocultar estado de carga
  }
};

const loadingMessagesIcon = ref(false);
// Función para seleccionar un contacto
const selectContacto = async (contacto) => {
  id_contacto.value = contacto.id;
  messages.value = []
  contactoSeleccionado.value = null;
  await loadMensajes(contactos.value);

  contactoSeleccionado.value = contacto;
  console.log(contactoSeleccionado.value);
  if (contacto.conversacion_activa) {

    startTimer(contactoSeleccionado.value.inicio_conversacion);
  }

  await nextTick();
  scrollToBottom();

};

// Computed para filtrar los contactos según la búsqueda
const filteredContactos = computed(() => {
  if (!searchContact.value) {
    return contactos.value; // Si no hay búsqueda, mostrar todos los contactos
  }
  return contactos.value.filter(contacto =>
    contacto.name.toLowerCase().includes(searchContact.value.toLowerCase()) // Filtrar por nombre
  );
});

// Función para abrir imagen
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

const getRandomRGBColor = () => {
  return 'rgb(' + Math.random() * 255 + ', ' + Math.random() * 255 + ', ' + Math.random() * 255 + ')'
}

const toggleConversacion = async () => {
  try {
    const payload = {
      id_contacto: id_contacto.value,
      id_user: userStore.user.id,
    };

    if (contactoSeleccionado.value.conversacion_activa) {
      stopTimer();
      loadContactos()
      await ContactosService.finalizarConversacion(payload);
      contactoSeleccionado.value = null;
      loadContactos()
      showSuccessDialog("La conversación ha sido terminada.");
    } else {
      stopTimer()
      loadContactos()
      await ContactosService.iniciarConversacion(payload);
      contactoSeleccionado.value.conversacion_activa = true;
      startTimer(new Date());
      showSuccessDialog("La conversación ha sido iniciada.");
    }
  } catch (e) {
    showErrorDialogTemprary(e);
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

const setTypeMessage = (type) => {
  typeMessage.value = type;
  clear();
};

const reasignar = async () => {
  try {
    const payload = {
      'id_contact': contactoSeleccionado.value.id,
      'id_user': nuevoConsultor.value,
      'mensaje': mensaje.value
    }

    const response = await ConsultorService.reasignar(payload)
    console.log(response);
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
    console.log('consultoresPasado', contactoSeleccionado.value.user_id);


    dialogReasignar.value = true

    consultor.value = consultores.value.find(
      consul => Number(consul.id) === Number(contactoSeleccionado.value.user_id)
    );
    console.log('consultor', consultor.value)
  }
  catch (e) {
    console.error(e)
    showErrorDialogTemprary(e);
  }

}

const handlePaste = async (event) => {
  if (userStore.user.rol != 'ADMIN' && !contactoSeleccionado.value.conversacion_activa) {
    return;
  }
  const items = event.clipboardData?.items;
  if (!items) return;

  for (const item of items) {
    if (item.type.startsWith("image/")) {
      const file = item.getAsFile();
      if (file) {
        await handleFileUpload(null, file); // Enviar la imagen directamente
      }
      break;
    }
  }
};



onBeforeMount(() => {
  const inputField = document.querySelector('input[label="Escribe un mensaje o pega una imagen"]');
  if (inputField) {
    console.log('Se asigno el evento paste');
    inputField.addEventListener('paste', handlePaste);
  } else {
    console.warn('Campo de entrada no encontrado para agregar el evento paste.');
  }
});

onUnmounted(() => {
  const inputField = document.querySelector('input[label="Escribe un mensaje o pega una imagen"]');
  if (inputField) {
    inputField.removeEventListener('paste', handlePaste);
  }
});



const handleFileUploadCompressed = (event) => {
  const file = event.target.files[0]; // Selecciona el archivo cargado

  if (!file) {
    showErrorDialogTemprary("No se seleccionó ningún archivo.");
    return;
  }

  // Validar extensiones permitidas
  const allowedExtensions = ["zip", "rar", "7z", "gz", "tar", "bz2"];
  const fileExtension = file.name.split(".").pop().toLowerCase();

  if (!allowedExtensions.includes(fileExtension)) {
    showErrorDialogTemprary(
      "Solo se permiten archivos comprimidos: .zip, .rar, .7z, .gz, .tar, .bz2"
    );
    return;
  }

  compressedFile.value = file; // Almacena el archivo para enviarlo manualmente
};



const sendCompressedFile = async () => {
  if (!compressedFile.value) {
    showErrorDialogTemprary("No hay ningún archivo cargado para enviar.");
    return;
  }

  try {
    const formData = new FormData();
    formData.append("file", compressedFile.value); // Archivo
    formData.append("phone", contactoSeleccionado.value.phone); // Teléfono del destinatario

    // Realiza la petición para enviar el archivo
    const response = await axios.post("/send-compressed-file", formData, {
      headers: {
        "Content-Type": "multipart/form-data",
      },
    });

    showSuccessDialog("Archivo comprimido enviado exitosamente.");

    compressedFile.value = null; // Limpia el archivo después del envío
  } catch (error) {
    showErrorDialogTemprary(
      "Error al enviar el archivo comprimido: " + error.message
    );
  }
};
</script>


<template>
  <div class="mt-2">
    <v-row class="fill-height bg-primary">
      <v-col class="me-n2" lg="4">
        <v-card class="bg-primary ms-2 full-height-card" elevation="16" rounded="xl"
          v-if="!contactoSeleccionado || !isMobile">
          <v-card-title class="" :class="$vuetify.display.mobile ? ' text-h5' : ' text-h4'">
            Contactos
          </v-card-title>
          <v-card-text>

            <v-text-field label="Buscar contacto" v-model="searchContact" clearable />

            <div v-if="!loadingInicio" class="contact-list">
              <v-card v-for="contacto in filteredContactos" :key="contacto.id" @click="selectContacto(contacto)"
                class="mb-2 mx-1 d-flex align-center justify-between" elevation="4" rounded="lg">


                <v-avatar class="ma-2" size="40"
                  :style="{ backgroundColor: contactColors.find(it => it.id === contacto.id).color }">
                  <span v-if="userStore.user.permiso == 'CELULAR'" class="text-white">X</span>
                  <span v-else class="text-white">{{ contacto.name.substring(0, 1) }}</span>
                </v-avatar>
                <v-card-text>
                  <p class="font-weight-bold text-capitalize" v-if="userStore.user.permiso == 'CELULAR'">{{
                    contacto.phone.replace(/^52?1/, '') }}</p>
                  <p v-else class="font-weight-bold text-capitalize">{{ contacto.name }}</p>
                  <p
                    style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; width: 250px; padding-right: 10px;">
                    {{ contacto.last_message || 'No hay mensajes' }}
                  </p>
                </v-card-text>

                <template v-slot:actions>
                  <div class="ms-n10">
                    <v-badge v-if="contacto.unread_messages_count > 0" :content="contacto.unread_messages_count"
                      inline></v-badge>
                  </div>
                </template>


              </v-card>
            </div>
            <v-skeleton-loader v-else type="list-item-avatar@5" class="bg-primary"></v-skeleton-loader>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col class="me-2" v-if="contactoSeleccionado || !isMobile">
        <div class="me-6">
          <v-card v-if="contactoSeleccionado" class="bg-primary full-height-card" elevation="16" rounded="xl">
            <v-row class="">
              <v-col>
                <v-card class="bg-primary"  flat>
                  <v-card-title class="text-h6 d-flex justify-space-between align-center">
                    <div class="d-flex">
                      <div class="me-2">

                        <v-avatar class="ma-2" size="40" color="grey-lighten-2">
                          <span v-if="userStore.user.permiso == 'CELULAR'" class="text-white">X</span>
                          <span v-else class="text-white">{{ contactoSeleccionado?.name.substring(0, 1) }}</span>
                        </v-avatar>
                      </div>
                      <div>
                        <div v-if="userStore.user.permiso == 'TODO' || userStore.user.permiso == 'NOMBRE'">{{
                          contactoSeleccionado?.name }}</div>
                        <div v-if="userStore.user.permiso == 'CELULAR'" class="mt-5"></div>
                        <div class="ms-1 text-subtitle-2 d-flex justify-left"
                          v-if="userStore.user.permiso == 'TODO' || userStore.user.permiso == 'CELULAR'">{{
                            contactoSeleccionado?.phone.replace(/^52?1/, '') }}</div>
                      </div>
                      <div v-if="contactoSeleccionado.is_chat_with_admin == 1">
                        <v-tooltip text="Modo admin activo">
                          <template v-slot:activator="{ props }">
                            <v-badge inline class="m-14" color="red" v-bind="props">
                            </v-badge>
                          </template>
                        </v-tooltip>
                      </div>

                      <div>
                        <v-spacer></v-spacer>
                        <v-row class="ms-6  ">
                          <v-col v-if="contactoSeleccionado?.conversacion_activa"
                            :class="anchoPantalla() > 725 ? '' : ' mt-3 ms-n6 text-overline '">
                            <v-icon :class="anchoPantalla() > 725 ? '' : 'text-overline'">mdi-clock</v-icon>{{ timer }}
                            <v-btn color="error" @click="toggleConversacion" size="x-small"
                              v-if="contactoSeleccionado.conversacion_activa && anchoPantalla() < 725" class=" me-2">
                              <v-icon class="text-overline">
                                mdi-timer-remove
                              </v-icon>
                            </v-btn>
                          </v-col>
                          <v-col v-if="userStore.user.rol !== 'ADMIN'" class="d-flex justify-end ms-8">
                            <v-btn color="primary" @click="toggleConversacion"
                              v-if="!contactoSeleccionado.conversacion_activa && anchoPantalla() > 725" class="me-2">
                              Iniciar Conversación
                            </v-btn>
                            <v-btn color="green" @click="toggleConversacion"
                              v-if="!contactoSeleccionado.conversacion_activa && anchoPantalla() < 725" class="me-2">
                              <v-icon>
                                mdi-timer-play
                              </v-icon>
                            </v-btn>

                            <v-btn color="error" @click="toggleConversacion"
                              v-if="contactoSeleccionado.conversacion_activa && anchoPantalla() > 725" class="me-2">
                              Terminar Conversación
                            </v-btn>

                          </v-col>
                          <v-col v-if="userStore.user.rol == 'ADMIN'" class="d-flex justify-end ms-8">
                            <v-btn color="primary" @click="reasignarDialogo()"
                              v-if="contactoSeleccionado.user_id && anchoPantalla() > 725 && !contactoSeleccionado.conversacion_activa"
                              class="me-2 mt-3 me-6">
                              Reasignar
                            </v-btn>
                            <v-btn color="green" @click="toggleConversacion"
                              v-if="!contactoSeleccionado.conversacion_activa && anchoPantalla() < 725" class="me-2">
                              <v-icon>
                                mdi-timer-play
                              </v-icon>
                            </v-btn>

                            <v-btn color="error" @click="toggleConversacion"
                              v-if="contactoSeleccionado.conversacion_activa && anchoPantalla() > 725" class="me-2">
                              Terminar Conversación
                            </v-btn>

                          </v-col>
                        </v-row>
                      </div>
                    </div>

                    <!-- <v-row>
                      <v-col>
                        <v-text-field v-if="anchoPantalla() > 725" v-model="searchMessage" class="mt-2 mb-n3"
                          label="Buscar mensaje" variant="outlined"></v-text-field>
                      </v-col>
                    </v-row> -->


                    <v-btn icon @click="contactoSeleccionado = null" class="bg-primary" flat>
                      <v-icon>mdi-close</v-icon>
                    </v-btn>
                  </v-card-title>
                </v-card>
                <v-divider />
              </v-col>
            </v-row>

            <v-row :class="anchoPantalla() > 725 ? 'mt-n3' : ''">
              <v-col :class="userStore.modo ? 'bg-whatsapp' : 'bg-whatsapp-dark'">
                <div class="chat-container">
                  <div class="messages-container" :style="{ maxHeight: computedMaxHeight }" ref="messagesContainer">
                    <v-skeleton-loader v-if="loadingMessagesIcon" class="bg-primary" type="card"></v-skeleton-loader>
                    <div v-for="(messages, date) in groupedMessages" :key="date">
                      <div class="date-label">{{ date }}</div>
                      <div v-for="message in messages" :key="message.id" class="message"
                        :class="{ 'sent': message.is_message_by_contact == 0 }">

                        <div class="message-content my-6 text-black" v-if="message.value">
                          <p>{{ message.value }}</p>
                          <span class="message-time">
                            <v-icon v-if="message.status == 0">mdi-clock</v-icon>
                            <v-icon v-else-if="message.status == 2">mdi-check</v-icon>
                            <v-icon v-else-if="message.status == 3">mdi-check-all</v-icon>
                            <v-icon v-else-if="message.status == 4" class="text-blue">mdi-check-all</v-icon>
                            <v-icon v-else-if="message.status == 5" class="text-red">mdi-close-box</v-icon>

                            {{ new Date(message.created_at).toLocaleTimeString([], {
                              hour: '2-digit', minute: '2-digit',
                              hour12: false
                            }) }}
                          </span>
                        </div>

                        <div v-else-if="message.header_audio">
                          <audio :src="env.audio_url + message.header_audio" controls></audio>
                          <span class="message-time">
                            {{ new Date(message.created_at).toLocaleTimeString([], {
                              hour: '2-digit', minute: '2-digit',
                              hour12: false
                            }) }}
                          </span>
                        </div>

                        <div v-else-if="message.header_image">
                          <img :src="env.imgWhatsapp_url + message.header_image" alt="Imagen"
                            class="message-image cursor-pointer"
                            @click="openImage(env.imgWhatsapp_url + message.header_image)" />
                          <span class="message-time-file">
                            {{ new Date(message.created_at).toLocaleTimeString([], {
                              hour: '2-digit', minute: '2-digit',
                              hour12: false
                            }) }}
                          </span>
                        </div>

                        <div v-else-if="message.header_document">
                          <a class="whatsapp-doc" :href="env.document + message.header_document" target="_blank">
                            <div class="doc-icon">
                              <v-icon>mdi-file-document</v-icon>
                            </div>
                            <div>
                              <span>Documento</span>
                            </div>
                          </a>
                          <span class="message-time-file">
                            {{ new Date(message.created_at).toLocaleTimeString([], {
                              hour: '2-digit', minute: '2-digit',
                              hour12: false
                            }) }}
                          </span>
                        </div>

                        <div v-else-if="message.header_video">
                          <video :src="env.video_url + message.header_video" controls class="message-video">
                          </video>
                          <span class="message-time-file">
                            {{ new Date(message.created_at).toLocaleTimeString([], {
                              hour: '2-digit', minute: '2-digit',
                              hour12: false
                            }) }}
                          </span>
                        </div>


                        <div v-else-if="message.header_location">
                          <div class="location-message" v-if="typeof message.header_location === 'string'">
                            <p>
                              Ubicación compartida
                            </p>
                            <a :href="`https://www.google.com/maps?q=${JSON.parse(message.header_location).latitude},${JSON.parse(message.header_location).longitude}`"
                              target="_blank">
                              Ver en Google Maps
                            </a>
                            <span class="message-time">
                              {{ new Date(message.created_at).toLocaleTimeString([], {
                                hour: '2-digit',
                                minute: '2-digit',
                                hour12: false,
                              }) }}
                            </span>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </v-col>
            </v-row>
            <v-row class="pb-3 d-flex justify-center align-center">
              <v-divider></v-divider>
              <v-col lg="1" class="d-flex justify-center align-center">
                <v-menu location="top">
                  <template v-slot:activator="{ props }">
                    <v-btn color="transparent" :class="anchoPantalla() > 725 ? 'me-n3' : 'me-n3 ms-n12 mb-3'"
                      :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa" flat
                      icon v-bind="props">
                      <v-icon>mdi-plus</v-icon>
                    </v-btn>
                  </template>

                  <v-card outlined elevation="16" class="pa-3" rounded="xl">
                    <v-card-title class="text-h6 grey--text text-darken-2">
                      Selecciona una opción
                    </v-card-title>
                    <v-divider></v-divider>

                    <v-card-text>
                      <v-row :class="$vuetify.display.mobile ? 'd-block' : ''" class="mt-2">
                        <!-- Primera columna -->
                        <v-col lg="4" cols="12">
                          <v-list-item v-ripple @click="setTypeMessage('text')" class="hover-card">
                            <v-icon color="blue" class="me-2">mdi-text</v-icon>
                            Texto
                          </v-list-item>
                          <v-list-item v-ripple @click="setTypeMessage('audio')" class="hover-card">
                            <v-icon color="purple" class="me-2">mdi-microphone-outline</v-icon>
                            Audio
                          </v-list-item>
                          <v-list-item v-ripple @click="setTypeMessage('archivo_comprimido')" class="hover-card">
                            <v-icon color="orange" class="me-2">mdi-zip-box-outline</v-icon>
                            Archivo Comprimido
                          </v-list-item>
                        </v-col>

                        <!-- Segunda columna -->
                        <v-col lg="4" cols="12">
                          <v-list-item v-ripple @click="setTypeMessage('imagen')" class="hover-card">
                            <v-icon color="green" class="me-2">mdi-image-outline</v-icon>
                            Imagen
                          </v-list-item>
                          <v-list-item v-ripple @click="setTypeMessage('ubicacion')" class="hover-card">
                            <v-icon color="red" class="me-2">mdi-map-marker-outline</v-icon>
                            Ubicación
                          </v-list-item>
                        </v-col>

                        <!-- Tercera columna -->
                        <v-col lg="4" cols="12">
                          <v-list-item v-ripple @click="setTypeMessage('documento')" class="hover-card">
                            <v-icon color="teal" class="me-2">mdi-file-document-outline</v-icon>
                            Documento
                          </v-list-item>
                          <v-list-item v-ripple @click="setTypeMessage('video')" class="hover-card">
                            <v-icon color="pink" class="me-2">mdi-video-outline</v-icon>
                            Video
                          </v-list-item>
                        </v-col>
                      </v-row>
                    </v-card-text>
                  </v-card>
                </v-menu>


              </v-col>
              <v-col>
                <v-text-field
                  :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                  v-model="newMessage" label="Escribe un mensaje o pega una imagen"
                  @keyup.enter="sendMessage(contactos)" @paste="handlePaste" outlined hide-details
                  v-if="typeMessage == 'text'" :class="anchoPantalla() > 725 ? '' : 'me-n16 ms-n16'" />
                <div v-if="typeMessage === 'archivo_comprimido'" class="d-flex align-center">
                  <v-text-field label="Selecciona un archivo comprimido" @change="handleFileUploadCompressed"
                    type="file" accept=".zip,.rar,.7z,.gz,.tar,.bz2" />

                  <v-btn :readonly="!compressedFile" color="primary" class=" mb-4 ms-3" @click="sendCompressedFile">
                    <v-icon left>mdi-send</v-icon>
                  </v-btn>
                </div>

                <div v-if="typeMessage == 'audio'" class="d-flex align-center">
                  <v-row :class="anchoPantalla() > 725 ? '' : 'd-flex align-center'" v-if="anchoPantalla() > 725">
                    <v-col :class="anchoPantalla() > 725 ? '' : 'ms-6'">
                      <v-btn block color="sidevOscuro"
                        :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                        @click="isRecording ? stopRecording(recordedAudio) : startRecording(audioChunks, setAudioChunks, setRecordedAudio, addToAudioChunks)">
                        <v-icon>{{ isRecording ? 'mdi-microphone-off' : 'mdi-microphone' }}</v-icon>
                      </v-btn>
                    </v-col>
                    <v-col :class="anchoPantalla() > 725 ? '' : 'ms-6'">
                      <v-btn block color="primary" :disabled="!recordedAudio" @click="playAudio(recordedAudio)">
                        <v-icon>mdi-play</v-icon>
                      </v-btn>
                    </v-col>
                  </v-row>
                </div>
                <div v-if="typeMessage === 'video'" class="d-flex align-center">
                  <v-text-field label="Selecciona un archivo de video" @change="handleFileUploadVideo" type="file"
                    accept="video/*" outlined />
                  <v-btn :disabled="!videoFile" color="primary" :class="!$vuetify.display.mobile ? 'ms-3 mb-4' : ''" @click="sendVideoFile">
                    <v-icon left>mdi-send</v-icon> 
                  </v-btn>
                </div>


                <div v-if="typeMessage == 'audio' && anchoPantalla() < 725" class="d-flex align-center"
                  :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa">
                  <v-row :class="anchoPantalla() > 725 ? '' : 'd-flex align-center'" class="w-100">
                    <v-col :class="anchoPantalla() > 725 ? '' : 'ms-6'">
                      <div class="d-flex">
                        <v-btn block color="sidevOscuro" :class="anchoPantalla() > 725 ? '' : ' ms-n16'"
                          :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                          @click="isRecording ? stopRecording(recordedAudio) : startRecording(audioChunks, setAudioChunks, setRecordedAudio, addToAudioChunks)"
                          class="flex-grow-1">
                          <v-icon>{{ isRecording ? 'mdi-microphone-off' : 'mdi-microphone' }}</v-icon>
                        </v-btn>
                        <v-btn block color="primary" :disabled="!recordedAudio" @click="playAudio(recordedAudio)"
                          :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                          class="flex-grow-1" :class="anchoPantalla() > 725 ? '' : ' ms-6'">
                          <v-icon>mdi-play</v-icon>
                        </v-btn>
                      </div>
                    </v-col>
                  </v-row>
                </div>




                <div class="d-flex align-center justify-between">
                  <v-text-field v-if="typeMessage == 'documento'" v-model="newMessage" label="Selecciona el documento"
                    :disabled="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                    @change="handleFileUploadDocument" type="file" accept=".pdf,.xls,.xlsx,.doc,.docx"
                    :class="anchoPantalla() > 725 ? '' : 'ms-n16 me-n16'" />


                </div>

                <v-text-field v-model="newMessage" label="Selecciona la imagen" @change="handleFileUpload" outlined
                  :disabled="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                  hide-details v-if="typeMessage == 'imagen'" type="file" accept="image/*"
                  :class="anchoPantalla() > 725 ? '' : 'me-n16 ms-n16'" />
                <div v-if="typeMessage == 'ubicacion'">
                  <v-row :class="anchoPantalla() > 725 ? '' : 'ms-n16'">
                    <v-col v-if="tipoUbicacion == ''">
                      <v-btn color="sidevOscuro" block :class="anchoPantalla() > 725 ? '' : 'ms-6'"
                        :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                        @click="sendLocationMessage(loadMensajes, contactos, scrollToBottom, contactoSeleccionado)">Enviar
                        ubicacion actual</v-btn>
                    </v-col>
                    <v-col v-if="tipoUbicacion != ''">
                      <v-text-field :class="anchoPantalla() > 725 ? '' : 'me-n16 ms-n4'" label="Enlace de la ubicacion"
                        :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                        v-model="linkUbicacion" />
                    </v-col>
                    <v-col v-if="tipoUbicacion == ''">
                      <v-btn color="sibot" block @click="tipoUbicacion = 'link'"
                        :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                        :class="anchoPantalla() > 725 ? '' : 'ms-6'">Enlace de google maps</v-btn>
                    </v-col>
                  </v-row>
                </div>
              </v-col>

              <v-col lg="1" class="me-4 ms-n4">
                <v-btn color="transparent" flat @click="sendAudioMessage(contactos)" :disabled="!recordedAudio"
                  v-if="typeMessage == 'audio'" :class="anchoPantalla() > 725 ? 'ms-n1' : 'ms-12'">
                  <div class="py-2">
                    <v-icon>mdi-send</v-icon>
                  </div>
                </v-btn>
                <v-btn color="transparent" flat @click="sendDocumentMessage(contactos)"
                  v-if="typeMessage == 'documento'" :class="anchoPantalla() > 725 ? {} : 'me-n3 ms-12 mb-5'"
                  :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa">
                  <div class="py-2">
                    <v-icon>mdi-send</v-icon>
                  </div>
                </v-btn>
                <v-btn color="transparent" flat
                  :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                  @click="sendMessage(contactos)" v-if="typeMessage == 'text'"
                  :class="anchoPantalla() > 725 ? '' : 'me-n3 ms-12'">
                  <div class="py-2">
                    <v-icon>mdi-send</v-icon>
                  </div>
                </v-btn>
                <v-btn color="transparent" flat @click="sendImageMessage(contactos)" v-if="typeMessage == 'imagen'"
                  :class="anchoPantalla() > 725 ? '' : 'me-n3 ms-12'"
                  :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa">
                  <div class="py-2">
                    <v-icon>mdi-send</v-icon>
                  </div>
                </v-btn>
                <v-btn v-if="tipoUbicacion != '' && typeMessage == 'ubicacion'" color="transparent" flat
                  :class="anchoPantalla() > 725 ? '' : 'ms-16 mb-3'"
                  :readonly="userStore.user.rol == 'ADMIN' ? false : !contactoSeleccionado.conversacion_activa"
                  @click="sendLocationFromLink(scrollToBottom, contactoSeleccionado, messages)">
                  <div class="py-2">
                    <v-icon>mdi-send</v-icon>
                  </div>
                </v-btn>
              </v-col>
            </v-row>
          </v-card>
          <!-- Pantalla de sichat Sichat -->
          <v-card v-else class="bg-primary full-height-card" elevation="12" rounded="xl">
            <div class="d-flex justify-center align-center full-height-container">
              <img src="/Sichat.png" alt="Logo de la aplicación" height="220" class="login-image" />
            </div>
          </v-card>
          <v-dialog v-model="dialogImage" max-width="800">
            <v-card class="bg-primary" elevation="12" rounded="xl">
              <div class="image-container">
                <v-img :src="imageDialog"
                  :style="{ transform: `scale(${zoomLevel})`, transformOrigin: transformOrigin }"
                  @wheel="handleZoomScroll"></v-img>
              </div>
            </v-card>
          </v-dialog>

          <v-dialog v-model="dialogReasignar" max-width="800">
            <v-card class="bg-primary pa-5" elevation="12" style="border-radius: 12px;">
              <v-card-title class="text-center text-h5 mt-3">Reasignar contacto</v-card-title>

              <v-card-text>
                <span class="ms-2 mb-4 d-block"> Consultor actual: <strong>{{ consultor?.name }}</strong></span>

                <v-autocomplete label="Consultor" class="mb-4" v-model="nuevoConsultor" :items="consultores"
                  item-value="id" item-title="name" outlined></v-autocomplete>

                <v-text-field type="text" v-model="mensaje" label="Motivo de reasignación" outlined></v-text-field>
              </v-card-text>

              <v-card-actions class="d-flex justify-end">
                <v-btn @click="reasignar" class="bg-sidevOscuro text-white" style="min-width: 120px;">
                  Reasignar
                </v-btn>
              </v-card-actions>
            </v-card>

          </v-dialog>

        </div>
      </v-col>
    </v-row>

  </div>
</template>

<style scoped>
.whatsapp-doc {
  text-decoration: none;
  display: flex;
  align-items: center;
  background-color: #e6f7ff;
  padding: 10px;
  border-radius: 10px;
  max-width: 300px;
  color: black;
  font-family: Arial, sans-serif;
}

.doc-icon {
  margin-right: 10px;
}


.bg-whatsapp {
  background: url("https://i.ibb.co/JFTdbBs/Default-Whats-App-background-for-people-who-lost-it-Requested-by-u-Marvin-der-kuhle.jpg");
}

.bg-whatsapp-dark {
  background: url("https://i.pinimg.com/236x/0a/75/5a/0a755a111030c39fca13d9fa38931f20.jpg?nii=t");
}

.document-link {
  color: #1a73e8;
  text-decoration: underline;
  font-weight: bold;
}

.message-video {
  max-width: 250px;
  border-radius: 15px;
  margin-bottom: 5px;
}

.location-message {
  background-color: #e6f7ff;
  padding: 10px;
  border-radius: 10px;
  max-width: 100%;
  margin-bottom: 10px;
  display: inline-block;
  position: relative;
}

.location-message a {
  color: #1a73e8;
  text-decoration: underline;
}

.location-message p {
  margin: 0;
}

.chat-container {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  width: 100%;
  padding: 1rem;
  background-color: var(--v-theme-primary);
  border-radius: 8px;
  margin-left: 12px;
  min-height: 10vh;
}

.messages-container {
  flex-grow: 1;
  overflow-y: auto;
  margin-right: 16px;
  scrollbar-width: none;


  -ms-overflow-style: none;
}

.message {
  display: flex;
  justify-content: flex-start;
  margin-bottom: 0.5rem;
}

.sent {
  justify-content: flex-end;
}

.message-content {
  font-size: 1.05rem;
  background-color: #E0E0E0;
  padding: 10px 15px;
  border-radius: 12px;
  max-width: 62%;
  position: relative;
}

.message-image {
  max-width: 200px;
  /* Define un ancho máximo para las imágenes */
  border-radius: 15px;
}

.sent .message-content {
  background-color: #dcf8c6;
}

.message-content p {
  margin: 0;
}

.message-time {
  font-size: 0.70rem;
  color: #888;
  position: absolute;
  bottom: -1.2rem;
  right: 6px;
}

.message-time-file {
  font-size: 0.70rem;
  color: #888;
  bottom: -1.2rem;
  right: 6px;
}

.message-input-container {
  display: flex;
  align-items: center;
  padding: 10px;
  background-color: var(--v-theme-primary);
  border-top: 1px solid #ddd;
  position: sticky;
  bottom: 0;
}

.message-input-container v-text-field {
  flex-grow: 1;
}

.message-input-container v-btn {
  margin-left: 10px;
}

/* Estilo para la lista de contactos con scroll */
.contact-list {
  height:  calc(100vh - 20px);
  /* Altura máxima del contenedor de contactos */
  overflow-y: scroll;
  /* Scroll vertical */
  scrollbar-width: none;
  /* Para ocultar en Firefox */
  -ms-overflow-style: none;
  /* Para ocultar en IE y Edge */
}

/* Para ocultar el scroll en Chrome, Safari y otros navegadores basados en WebKit */
.contact-list::-webkit-scrollbar {
  display: none;
}

.fill-height {
  background-color: var(--v-theme-primary);
}

.date-label {
  text-align: center;
  margin: 10px 0;
  font-weight: bold;
  color: #555;
}



.full-height-card {
  height: calc(100vh - 20px);
}

.full-height-container {
  display: flex;
  justify-content: center;
  align-items: center;
  height: 90%;
}

.login-image {
  max-width: 100%;
  /* Asegura que la imagen no exceda el tamaño del contenedor */
  max-height: 100%;
  /* Mantiene la imagen dentro del contenedor si es muy grande */
}

.image-container {
  position: relative;
  width: 100%;
  height: 100%;
  /* Ajustar la altura según lo necesario */
  overflow: hidden;
  /* Asegura que la imagen no sobresalga del contenedor */
}

v-img {
  cursor: pointer;
  transition: transform 0.3s ease-in-out;
}

.tools-container {
  display: flex;
  justify-content: space-around;
  position: absolute;
  bottom: 10px;
  width: 100%;
  z-index: 2;
  /* Asegura que las herramientas estén siempre visibles */
}

.puntito-verde {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background-color: green;
}
</style>

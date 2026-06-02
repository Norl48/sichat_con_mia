<template>
    <div class="chat-composer">
        <!-- Menú de tipo de mensaje (+) -->
        <v-menu location="top start" :close-on-content-click="true">
            <template v-slot:activator="{ props }">
                <button
                    type="button"
                    class="chat-composer-iconbtn"
                    v-bind="props"
                    :disabled="isLockedForConsultor"
                    aria-label="Adjuntar"
                >
                    <v-icon>mdi-paperclip</v-icon>
                </button>
            </template>

            <v-card rounded="lg" elevation="8">
                <div class="chat-type-menu">
                    <button type="button" class="chat-type-option" @click="setTypeMessage('text')">
                        <v-icon color="info">mdi-text-box-outline</v-icon>
                        Texto
                    </button>
                    <button type="button" class="chat-type-option" @click="setTypeMessage('imagen')">
                        <v-icon color="success">mdi-image-outline</v-icon>
                        Imagen
                    </button>
                    <button type="button" class="chat-type-option" @click="setTypeMessage('documento')">
                        <v-icon color="sibot">mdi-file-document-outline</v-icon>
                        Documento
                    </button>
                    <button type="button" class="chat-type-option" @click="setTypeMessage('audio')">
                        <v-icon style="color: #a855f7">mdi-microphone-outline</v-icon>
                        Audio
                    </button>
                    <button type="button" class="chat-type-option" @click="setTypeMessage('video')">
                        <v-icon style="color: #ec4899">mdi-video-outline</v-icon>
                        Video
                    </button>
                    <button type="button" class="chat-type-option" @click="setTypeMessage('ubicacion')">
                        <v-icon color="error">mdi-map-marker-outline</v-icon>
                        Ubicación
                    </button>
                    <button type="button" class="chat-type-option" @click="setTypeMessage('archivo_comprimido')">
                        <v-icon color="warning">mdi-zip-box-outline</v-icon>
                        Archivo comprimido
                    </button>
                </div>
            </v-card>
        </v-menu>

        <!-- Campo principal según el tipo -->
        <div class="chat-composer-field">
            <!-- Texto -->
            <v-text-field
                v-if="typeMessage == 'text'"
                v-model="newMessage"
                :readonly="isLockedForConsultor"
                placeholder="Escribe un mensaje o pega una imagen…"
                variant="outlined"
                density="comfortable"
                rounded="lg"
                hide-details
                @keyup.enter="sendMessage(chatStore.contactos)"
                @paste="handlePaste"
            />

            <!-- Imagen -->
            <v-file-input
                v-else-if="typeMessage == 'imagen'"
                v-model="newMessage"
                :disabled="isLockedForConsultor"
                prepend-icon=""
                prepend-inner-icon="mdi-image-outline"
                placeholder="Selecciona una imagen"
                variant="outlined"
                density="comfortable"
                rounded="lg"
                hide-details
                accept="image/*"
                show-size
                @change="handleFileUpload"
            />

            <!-- Documento -->
            <v-file-input
                v-else-if="typeMessage == 'documento'"
                v-model="newMessage"
                :disabled="isLockedForConsultor"
                prepend-icon=""
                prepend-inner-icon="mdi-file-document-outline"
                placeholder="Selecciona un documento"
                variant="outlined"
                density="comfortable"
                rounded="lg"
                hide-details
                accept=".pdf,.xls,.xlsx,.doc,.docx"
                show-size
                @change="handleFileUploadDocument"
            />

            <!-- Audio: grabación -->
            <div v-else-if="typeMessage == 'audio'" class="d-flex align-center" style="gap: 8px;">
                <button
                    v-if="isRecording"
                    type="button"
                    class="chat-recording"
                    @click="stopRecording(recordedAudio)"
                >
                    <span class="chat-recording-dot" />
                    <span>Grabando… toca para detener</span>
                </button>
                <button
                    v-else
                    type="button"
                    class="chat-composer-iconbtn"
                    :disabled="isLockedForConsultor"
                    @click="startRecording(audioChunks, setAudioChunks, setRecordedAudio, addToAudioChunks)"
                    aria-label="Iniciar grabación"
                >
                    <v-icon>mdi-microphone</v-icon>
                </button>
                <button
                    v-if="recordedAudio"
                    type="button"
                    class="chat-composer-iconbtn"
                    @click="playAudio(recordedAudio)"
                    aria-label="Reproducir"
                >
                    <v-icon>mdi-play</v-icon>
                </button>
                <span v-if="recordedAudio" class="chat-conversation-phone" style="color: var(--sichat-success);">
                    <v-icon size="14" color="success">mdi-check</v-icon>
                    Audio listo para enviar
                </span>
            </div>

            <!-- Video -->
            <v-file-input
                v-else-if="typeMessage == 'video'"
                :disabled="isLockedForConsultor"
                prepend-icon=""
                prepend-inner-icon="mdi-video-outline"
                placeholder="Selecciona un video"
                variant="outlined"
                density="comfortable"
                rounded="lg"
                hide-details
                accept="video/*"
                show-size
                @change="handleFileUploadVideo"
            />

            <!-- Archivo comprimido -->
            <v-file-input
                v-else-if="typeMessage == 'archivo_comprimido'"
                :disabled="isLockedForConsultor"
                prepend-icon=""
                prepend-inner-icon="mdi-zip-box-outline"
                placeholder="Selecciona un archivo comprimido"
                variant="outlined"
                density="comfortable"
                rounded="lg"
                hide-details
                accept=".zip,.rar,.7z,.gz,.tar,.bz2"
                show-size
                @change="handleFileUploadCompressed"
            />

            <!-- Ubicación -->
            <div v-else-if="typeMessage == 'ubicacion'" class="d-flex align-center" style="gap: 8px;">
                <v-btn
                    v-if="tipoUbicacion == ''"
                    variant="tonal"
                    color="sibot"
                    rounded="lg"
                    :readonly="isLockedForConsultor"
                    @click="sendLocationMessage(loadMensajes, contactos, scrollToBottom, chatStore.contactoSeleccionado)"
                >
                    <v-icon start>mdi-crosshairs-gps</v-icon>
                    Enviar mi ubicación
                </v-btn>
                <v-btn
                    v-if="tipoUbicacion == ''"
                    variant="text"
                    rounded="lg"
                    :readonly="isLockedForConsultor"
                    @click="tipoUbicacion = 'link'"
                >
                    <v-icon start>mdi-link-variant</v-icon>
                    Pegar link de Google Maps
                </v-btn>
                <v-text-field
                    v-if="tipoUbicacion != ''"
                    v-model="linkUbicacion"
                    :readonly="isLockedForConsultor"
                    prepend-inner-icon="mdi-link-variant"
                    placeholder="Enlace de Google Maps"
                    variant="outlined"
                    density="comfortable"
                    rounded="lg"
                    hide-details
                    class="flex-grow-1"
                />
            </div>
        </div>

        <!-- Botón enviar (cambia según tipo) -->
        <button
            v-if="typeMessage == 'text'"
            type="button"
            class="chat-composer-send"
            :disabled="isLockedForConsultor || !newMessage"
            @click="sendMessage(chatStore.contactos)"
            aria-label="Enviar"
        >
            <v-icon>mdi-send</v-icon>
        </button>
        <button
            v-else-if="typeMessage == 'imagen'"
            type="button"
            class="chat-composer-send"
            :disabled="isLockedForConsultor || !newMessage"
            @click="sendImageMessage(contactos)"
            aria-label="Enviar imagen"
        >
            <v-icon>mdi-send</v-icon>
        </button>
        <button
            v-else-if="typeMessage == 'documento'"
            type="button"
            class="chat-composer-send"
            :disabled="isLockedForConsultor"
            @click="sendDocumentMessage(contactos)"
            aria-label="Enviar documento"
        >
            <v-icon>mdi-send</v-icon>
        </button>
        <button
            v-else-if="typeMessage == 'audio'"
            type="button"
            class="chat-composer-send"
            :disabled="!recordedAudio"
            @click="sendAudioMessage(contactos)"
            aria-label="Enviar audio"
        >
            <v-icon>mdi-send</v-icon>
        </button>
        <button
            v-else-if="typeMessage == 'video'"
            type="button"
            class="chat-composer-send"
            :disabled="!videoFile"
            @click="sendVideoFile"
            aria-label="Enviar video"
        >
            <v-icon>mdi-send</v-icon>
        </button>
        <button
            v-else-if="typeMessage == 'archivo_comprimido'"
            type="button"
            class="chat-composer-send"
            :disabled="!compressedFile"
            @click="sendCompressedFile"
            aria-label="Enviar archivo"
        >
            <v-icon>mdi-send</v-icon>
        </button>
        <button
            v-else-if="typeMessage == 'ubicacion' && tipoUbicacion != ''"
            type="button"
            class="chat-composer-send"
            :disabled="isLockedForConsultor || !linkUbicacion"
            @click="sendLocationFromLink(scrollToBottom, chatStore.contactoSeleccionado, messages)"
            aria-label="Enviar ubicación"
        >
            <v-icon>mdi-send</v-icon>
        </button>
    </div>
</template>

<script setup>
import { anchoPantalla, tamañoTitulos } from '@/Utils/Helpers';
import UserStore from '@/stores/UserStore';
import { useChatStore } from '@/stores/ChatStore';
import env from '@/env';
import { computed } from 'vue';
const chatStore = useChatStore();
const userStore = UserStore();
import { storeToRefs } from 'pinia'
const { messagesContainer } = storeToRefs(chatStore)
const compressedFile = ref(null);

// Para consultores, los controles se bloquean si no hay conversación activa.
// Los admins siempre pueden interactuar.
const isLockedForConsultor = computed(() => {
    if (userStore.user.rol === 'ADMIN') return false;
    return !chatStore.contactoSeleccionado?.conversacion_activa;
});


const setTypeMessage = (type) => {
    typeMessage.value = type;
    clear();
};


import { useMessages } from '@/views/Admin/Chat Functions/messages'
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
    recordedAudio,
    audioChunks,
    id_contacto,
    typeMessage,
    isReceiving,
    searchMessage,
    setAudioChunks,
    setRecordedAudio,
    addToAudioChunks,
    clear
} = useMessages()

import { useLocation } from '@/views/Admin/Chat Functions/location'
import { onBeforeMount, onUnmounted, ref } from 'vue';
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs';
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
        formData.append("phone", chatStore.contactoSeleccionado.phone); // Teléfono del destinatario

        // Realiza la petición para enviar el archivo
        const response = await axios.post("/send-compressed-file", formData, {
            headers: {
                "Content-Type": "multipart/form-data",
            },
        });

        showSuccessDialog("Archivo comprimido enviado exitosamente.");
        typeMessage.value = 'text'
        compressedFile.value = null;

    } catch (error) {
        showErrorDialogTemprary(
            "Error al enviar el archivo comprimido: " + error.message
        );
    }
};


const handlePaste = async (event) => {
    if (userStore.user.rol != 'ADMIN' && !chatStore.contactoSeleccionado.conversacion_activa) {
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
    }
});

onUnmounted(() => {
    const inputField = document.querySelector('input[label="Escribe un mensaje o pega una imagen"]');
    if (inputField) {
        inputField.removeEventListener('paste', handlePaste);
    }
});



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
        formData.append("phone", chatStore.contactoSeleccionado.phone); // Teléfono del destinatario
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

</script>



<style scoped>
@import './../Styles/chat-styles.css';
</style>

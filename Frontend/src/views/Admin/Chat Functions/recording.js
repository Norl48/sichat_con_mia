import { showErrorDialogTemprary } from '@/Utils/Dialogs'
import { ref } from 'vue'

export function useRecording() {
    const mediaRecorder = ref(null) // Almacenar el objeto MediaRecorder
    const isRecording = ref(false) // Estado de grabación de audio

    // Funciones para manejar la grabación de audio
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

    return { mediaRecorder, isRecording, startRecording, stopRecording, playAudio }
}
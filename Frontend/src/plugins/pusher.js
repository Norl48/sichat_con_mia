import { ref } from 'vue';
import Pusher from 'pusher-js';
import ConfiguracionService from '@/services/ConfiguracionService';
import { showConfirmDialog, showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs';

const pusher = ref(null);

async function initializePusher() {
  // Idempotente: una sola conexión Pusher compartida en toda la app.
  // Evita recrear la conexión (y perder las suscripciones del layout)
  // cada vez que se entra a la página de chat.
  if (pusher.value) {
    return;
  }
  try {

    const response = await ConfiguracionService.get();
    const pusherConfig = response.data.dataset.PUSHER;

    pusher.value = new Pusher(pusherConfig.PUSHER_APP_KEY, {
      cluster: 'us2',
      forceTLS: true,
    });

    Pusher.logToConsole = false;

  } catch (error) {
    console.log(error);
    showErrorDialogTemprary(error)
  }
}

export { pusher, initializePusher };

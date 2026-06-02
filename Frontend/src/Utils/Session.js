import axios from 'axios';
import router from '@/router';
import UserStore from '@/stores/UserStore';
import { showErrorDialogTemprary } from '@/Utils/Dialogs';

// Evita disparar varios toasts / redirecciones cuando varias peticiones
// fallan con 401 al mismo tiempo (sesión vencida).
let cerrandoSesion = false;

/**
 * Cierra la sesión localmente y redirige al login.
 * Se usa tanto desde el interceptor 401 de axios como desde el chequeo
 * de expiración por tiempo en el cliente.
 *
 * @param {string} [mensaje] Mensaje a mostrar (por defecto: sesión expirada).
 */
export const forceLogout = (mensaje) => {
  if (cerrandoSesion) return;
  cerrandoSesion = true;

  // Limpiar estado local sin llamar al backend (el token ya no sirve).
  localStorage.clear();
  delete axios.defaults.headers.common['API-KEY'];

  const userStore = UserStore();
  userStore.user.isLogged = false;

  showErrorDialogTemprary(mensaje || 'La sesión ha expirado, por favor inicia sesión de nuevo.');

  const redirigir = router.currentRoute.value.name === 'login'
    ? Promise.resolve()
    : router.push({ name: 'login' });

  Promise.resolve(redirigir).finally(() => {
    cerrandoSesion = false;
  });
};

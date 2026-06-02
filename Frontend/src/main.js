import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'
import piniaPluginPersistedstate from 'pinia-plugin-persistedstate';
import 'vuetify/styles'
import { createVuetify } from 'vuetify'
import 'bootstrap-icons/font/bootstrap-icons.css';
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'
import Diccionario from './Utils/Diccionario'
import '@mdi/font/css/materialdesignicons.css'
import './styles/brand.css'
import { createI18n } from 'vue-i18n'
import axios from 'axios'
import env from './env'
import { forceLogout } from './Utils/Session'

axios.defaults.headers.common["Cache-Control"] = "no-cache";
axios.defaults.headers.common["Pragma"] = "no-cache";
axios.defaults.headers.common["Expires"] = "0";
axios.defaults.baseURL = env.API_URL

axios.interceptors.request.use(config => {
  const token = localStorage.getItem('access_token'); // Recuperar el token del localStorage
  if (token) {
      config.headers['api-key'] = token; // Establecer la cabecera api-key
  }
  return config;
}, error => {
  return Promise.reject(error);
});

// Si el backend rechaza el token (sesión vencida / inválida) responde 401.
// Cerramos la sesión y enviamos al login automáticamente.
axios.interceptors.response.use(
  response => response,
  error => {
    const status = error.response?.status;
    const requestUrl = error.config?.url || '';
    const isLoginRequest = requestUrl.includes('/login');

    if (status === 401 && !isLoginRequest) {
      forceLogout(error.response?.data?.message);
    }

    return Promise.reject(error);
  }
);


const savedLocale = localStorage.getItem('user-locale') || 'es';

const i18n = createI18n({
  legacy: false,
  locale: savedLocale,
  fallbackLocale: 'es',
  messages: Diccionario
})

const vuetify = createVuetify({
  components,
  directives,
  theme: {
    themes: {
      light: {
        dark: false,
        colors: {
          primary: '#eeeeee',
          secondary: '#172421',
          bg: '#f5f8f7',
          hovermenu: '#dff5f1',
          botones: '#0b6158',
          sidevOscuro: '#c65b12',
          sidev: '#ff7f22',
          sidevMedio: '#ffad69',
          sidevClaro: '#fff0e4',
          sibot: '#128b7e',
          surface: '#ffffff',
          primary_green: '#128b7e'
        }
      },
      dark: {
        light: false,
        colors: {
          primary: '#111a18',
          secondary: '#f2fbf9',
          bg: '#0b1412',
          hovermenu: '#173832',
          botones: '#c9f4ec',
          sidevOscuro: '#ff7f22',
          sidev: '#ff9a4d',
          sidevMedio: '#bf6d34',
          sidevClaro: '#332017',
          sibot: '#31b6a7',
          surface: '#172421',
          primary_green: '#31b6a7'
        }
      },
    },
  }
})
const app = createApp(App)

const pinia = createPinia()
pinia.use(piniaPluginPersistedstate)
app.use(pinia)
app.use(router)
app.use(vuetify)
app.use(i18n)
app.mount('#app')

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import UserStore from '@/stores/UserStore';
import { useI18n } from 'vue-i18n'
import ContactosService from '@/services/ContactosService'
import { showErrorDialogTemprary } from '../../Utils/Dialogs';
import { useDisplay } from 'vuetify/lib/framework.mjs';
import Panel from './Dashboards/DashboardNormal.vue';
const isDashboardroute = computed(() => route.name == 'dashboard');
const display = useDisplay();
const newMessages = ref('');
const { t, locale } = useI18n();
const userStore = UserStore();
const rail = ref(true);
const sidebar = ref(true);
const sidebarExpanded = ref(false); // Propiedad para saber si las rutas estan expandidas
const expandedRoutes = ref({});  // Para controlar qué rutas están expandidas
const lastClickedRoute = ref('');  // Para detectar si se hace doble clic en la ruta padre

// Manejar hover para expandir el sidebar
const onHover = () => {
  if (rail.value) {
    sidebarExpanded.value = true;
  }
};

const onLeave = () => {
  if (rail.value) {
    sidebarExpanded.value = false;
    expandedRoutes.value = {}
  }
};

const toggleRouteExpand = (routeName, hasChildren, routePath) => {
  if (hasChildren) {
    // Si ya estaba expandido y haces clic otra vez, navega a la ruta padre
    if (expandedRoutes.value[routeName] && lastClickedRoute.value === routeName) {
      goToRoute(routePath); // Navegar a la ruta padre
    }
    // Alterna expansión
    expandedRoutes.value[routeName] = !expandedRoutes.value[routeName];
    lastClickedRoute.value = routeName;
  } else {
    goToRoute(routePath); // Si no tiene hijos, navegar directamente
  }
};

const loadNewMessages = async () => {
  try {
    const response = await ContactosService.mensajesPendientes();
    newMessages.value = response.data.dataset.unread_count > 99 ? '+99' : response.data.dataset.unread_count;
  } catch (e) {
    showErrorDialogTemprary(e);
  }
};

const burger = () => {
  if (display.mobile.value) {
    sidebar.value = !sidebar.value;
  } else {
    rail.value = !rail.value;
  }
};

onMounted(async () => {
  await userStore.setApiKey();
  await loadNewMessages();
  if (display.mobile.value) {
    sidebar.value = false;
  } else {
    rail.value = true;
  }
});

const goToRoute = (path) => {
  router.push(path);
};

const changeLanguage = () => {
  locale.value = locale.value == 'en' ? 'es' : 'en';
  localStorage.setItem('user-locale', locale.value);
};

const router = useRouter();
const route = useRoute();

const rutas = computed(() => {
  return router.options.routes[1].children.filter(route => !route.meta?.hidden);
});

const changeTheme = () => {
  userStore.modo = !userStore.modo;
};

const destroySession = () => {
  userStore.destroy();
  router.push({ name: 'login' });
};

defineExpose({
  loadNewMessages
});
</script>

<template>
  <v-app :theme="userStore.modo ? 'light' : 'dark'" class="bg-primary">
    <v-btn v-if="display.mobile.value && !sidebar" icon class="btn-float" color="secondary" @click="burger">
      <v-icon>mdi-menu</v-icon>
    </v-btn>
    <!-- Barra superior -->
    <!-- <v-app-bar app flat class="bg-transparent">
      <v-btn class="ms-4" icon @click="burger">
        <img src="/logo_sichat.png" alt="Logo de la aplicación" height="35" class="login-image" />
      </v-btn>

      <v-app-bar-title class="text-center ms-n16"></v-app-bar-title>

      <v-menu :close-on-content-click="false" location="bottom">
        <template v-slot:activator="{ props }">
          <div class="me-4 d-flex cursor-pointer" v-bind="props">
            <div class="me-6">
              <v-icon>mdi-account</v-icon> <span>{{ userStore.user.user }}</span>
            </div>
            <p>
              <v-icon class="ms-n4 mt-n1" color="secondary">mdi-menu-down</v-icon>
            </p>
          </div>
        </template>
<v-card min-width="300" rounded="xl" class="font-weight-bold">
  <v-list>
    <v-list-item v-ripple class="cursor-pointer no-select" @click="changeTheme">
      {{ $t('message.changeTheme') }}
    </v-list-item>
    <v-divider></v-divider>
    <v-list-item v-ripple class="cursor-pointer no-select" @click="changeLanguage">
      {{ $t('message.changeLanguage') }}
    </v-list-item>
    <v-divider></v-divider>
    <v-list-item v-ripple class="cursor-pointer no-select" @click="destroySession">
      {{ $t('message.closeSession') }}
    </v-list-item>
  </v-list>
</v-card>
</v-menu>
</v-app-bar> -->

    <!-- Barra lateral -->
    <v-navigation-drawer v-model="sidebar" app :rail="rail" expand-on-hover color="primary" border="none" elevation="12"
      :location="$vuetify.display.mobile ? 'bottom' : 'start'" @mouseover="onHover" @mouseleave="onLeave">
      <v-list>
        <v-list-item v-for="ruta in rutas" :key="ruta.name"
          :class="[(route.name == ruta.name) ? 'bg-hovermenu' : '', ruta?.children ? '' : 'hover-Color']"
          class="cursor-pointer">
          <div class="d-flex align-items-center" @click="toggleRouteExpand(ruta.name, ruta.children, ruta.path)">
            <div class="me-3 " style="position: relative; display: inline-block;">
              <v-icon large>{{ ruta.meta?.icon }}</v-icon>
            </div>
            <div class="d-flex">
              <v-list-item-title class="text-capitalize cursor-pointer">{{ ruta.meta?.title || ruta.name
                }}</v-list-item-title>
            </div>
          </div>

          <!-- Subrutas (se despliegan cuando el usuario expande la ruta) -->
          <v-list v-if="expandedRoutes[ruta.name]">
            <v-list-item v-for="rutaHija in ruta.children" :key="rutaHija.name" @click="goToRoute(rutaHija.path)"
              :class="route.name == rutaHija.name ? 'bg-hovermenu' : ''" class="hover-Color">
              <div class="d-flex align-items-center">
                <div class="me-3" style="position: relative; display: inline-block;">
                  <v-icon small>{{ rutaHija.meta?.icon }}</v-icon>
                </div>
                <v-list-item-title class="text-capitalize text-wrap">{{ rutaHija.meta?.title || rutaHija.name
                  }}</v-list-item-title>
              </div>
            </v-list-item>
          </v-list>
        </v-list-item>
      </v-list>
      <template v-slot:append>
        <div class="d-flex justify-space-around mb-3">
          <v-btn color="secondary" @click="changeTheme">
            <v-icon>mdi-theme-light-dark</v-icon>
          </v-btn>
          <v-btn color="secondary" @click="changeLanguage">
            <v-icon>mdi-translate</v-icon>
          </v-btn>
          <v-btn color="secondary" @click="destroySession">
            <v-icon>mdi-logout</v-icon>
          </v-btn>
        </div>
      </template>
    </v-navigation-drawer>
    <v-main v-if="isDashboardroute">
      <Panel></Panel>
    </v-main>
    <v-main>
      <router-view></router-view>
    </v-main>
  </v-app>
</template>

<style scoped>
.fill-height {
  min-height: 100vh;
  background-color: black;
  /* Para asegurarse de que ocupe toda la altura disponible */
}

.hover-Color:hover {
  background-color: #BDBDBD;
}

.btn-float {
  position: fixed;
  top: 16px;
  right: 16px;
  z-index: 1000; /* Para asegurarte de que esté encima de otros elementos */
}

</style>
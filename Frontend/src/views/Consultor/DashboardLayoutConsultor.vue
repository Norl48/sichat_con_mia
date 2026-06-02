<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { useDisplay } from 'vuetify';
import UserStore from '@/stores/UserStore';
import ConsultorService from '@/services/ConsultorService';

const display = useDisplay();
const { t, locale } = useI18n();
const userStore = UserStore();
const router = useRouter();
const route = useRoute();

const sidebar = ref(true);
const rail = ref(false);
const expandedRoutes = ref({});
let heartbeatHandle = null;

const isMobile = computed(() => display.mobile.value);

const rutas = computed(() => {
  const consultorRoute = router.options.routes.find(r => r.name === 'DashbaordConsultor');

  return (consultorRoute?.children ?? []).filter(r => !r.meta?.hidden);
});

const userInitial = computed(() => userStore.user.user?.substring(0, 1) || '?');

const labelOf = (r) => r.meta?.publicName || r.meta?.title || r.name;

const isRouteActive = (ruta) => {
  if (route.name === ruta.name) return true;
  return ruta.children?.some(rh => route.name === rh.name) ?? false;
};

const goToRoute = (path) => {
  router.push(path);
  if (isMobile.value) sidebar.value = false;
};

const toggleRouteExpand = (ruta) => {
  const hasChildren = !!ruta.children?.length;
  if (!hasChildren) {
    goToRoute(ruta.path);
    return;
  }
  if (rail.value && !isMobile.value) {
    rail.value = false;
    expandedRoutes.value[ruta.name] = true;
    return;
  }
  expandedRoutes.value[ruta.name] = !expandedRoutes.value[ruta.name];
};

const burger = () => {
  if (isMobile.value) {
    sidebar.value = !sidebar.value;
  } else {
    rail.value = !rail.value;
    if (rail.value) expandedRoutes.value = {};
  }
};

const changeTheme = () => {
  userStore.modo = !userStore.modo;
};

const changeLanguage = () => {
  locale.value = locale.value === 'en' ? 'es' : 'en';
  localStorage.setItem('user-locale', locale.value);
};

const destroySession = async () => {
  await userStore.destroy();
  router.push({ name: 'login' });
};

onMounted(async () => {
  await userStore.setApiKey();
  sidebar.value = !isMobile.value;
  rail.value = false;

  // Heartbeat: mantiene ultima_conexion fresca mientras el consultor tiene
  // el panel abierto (sin depender de que navegue). Es lo que permite que
  // el handoff a humano lo considere "online" y le asigne chats.
  const sendHeartbeat = () => {
    const uid = userStore.user?.id;
    if (!uid) return;
    ConsultorService.actualizarUltimaConexion({ id: uid }).catch(() => { /* noop */ });
  };
  sendHeartbeat();
  heartbeatHandle = setInterval(sendHeartbeat, 30_000);
});

onBeforeUnmount(() => {
  if (heartbeatHandle) clearInterval(heartbeatHandle);
});
</script>

<template>
  <v-app :theme="userStore.modo ? 'light' : 'dark'" class="sichat-app-shell">
    <v-btn
      v-if="isMobile && !sidebar"
      icon
      class="sichat-fab"
      size="large"
      @click="burger"
    >
      <v-icon>mdi-menu</v-icon>
    </v-btn>

    <v-navigation-drawer
      v-model="sidebar"
      :rail="rail && !isMobile"
      :rail-width="76"
      :width="268"
      :temporary="isMobile"
      :permanent="!isMobile"
      border="none"
      elevation="0"
      class="sichat-sidebar"
    >
      <div class="sichat-sidebar-brand">
        <button class="sichat-sidebar-brand-logo" type="button" @click="burger" aria-label="Menú">
          <img src="/logo_sichat.png" alt="Sichat" />
        </button>
        <div class="sichat-sidebar-brand-text">
          <strong>Sichat</strong>
          <span>Consultor</span>
        </div>
      </div>

      <div class="sichat-sidebar-section-label">Menú principal</div>

      <div class="sichat-sidebar-nav">
        <template v-for="ruta in rutas" :key="ruta.name">
          <div
            class="sichat-sidebar-item"
            :class="{ 'is-active': isRouteActive(ruta) }"
            @click="toggleRouteExpand(ruta)"
          >
            <span class="sichat-sidebar-item-icon">
              <v-icon :size="20">{{ ruta.meta?.icon }}</v-icon>
            </span>
            <span class="sichat-sidebar-item-label">{{ labelOf(ruta) }}</span>
            <v-icon
              v-if="ruta.children?.length"
              class="sichat-sidebar-item-chevron"
              :class="{ 'is-expanded': expandedRoutes[ruta.name] }"
              size="18"
            >
              mdi-chevron-down
            </v-icon>
          </div>

          <v-expand-transition>
            <div
              v-if="ruta.children?.length && expandedRoutes[ruta.name] && !rail"
              class="sichat-sidebar-children"
            >
              <div
                v-for="hija in ruta.children"
                :key="hija.name"
                class="sichat-sidebar-subitem"
                :class="{ 'is-active': route.name === hija.name }"
                @click="goToRoute(hija.path)"
              >
                <v-icon size="16">{{ hija.meta?.icon }}</v-icon>
                <span>{{ labelOf(hija) }}</span>
              </div>
            </div>
          </v-expand-transition>
        </template>
      </div>
    </v-navigation-drawer>

    <v-app-bar
      flat
      elevation="0"
      height="64"
      class="sichat-topbar-bar"
      color="transparent"
    >
      <div class="sichat-topbar-inner">
        <div class="sichat-topbar-left">
          <button
            class="sichat-topbar-iconbtn"
            type="button"
            @click="burger"
            :aria-label="rail ? 'Expandir menú' : 'Colapsar menú'"
          >
            <v-icon>{{ rail || isMobile ? 'mdi-menu' : 'mdi-menu-open' }}</v-icon>
          </button>
          <div class="sichat-topbar-title">
            {{ route.meta?.publicName || route.meta?.title || route.name }}
          </div>
        </div>

        <div class="sichat-topbar-actions">
          <button
            class="sichat-topbar-iconbtn"
            type="button"
            @click="changeTheme"
            :aria-label="t('message.changeTheme')"
          >
            <v-icon>{{ userStore.modo ? 'mdi-weather-night' : 'mdi-white-balance-sunny' }}</v-icon>
          </button>

          <button
            class="sichat-topbar-iconbtn"
            type="button"
            @click="changeLanguage"
            :aria-label="t('message.changeLanguage')"
          >
            <v-icon>mdi-translate</v-icon>
          </button>

          <v-menu offset="8" location="bottom end">
            <template v-slot:activator="{ props }">
              <div class="sichat-user-chip" v-bind="props">
                <span class="sichat-user-chip-avatar">{{ userInitial }}</span>
                <div class="d-none d-sm-flex flex-column">
                  <span class="sichat-user-chip-name">{{ userStore.user.user }}</span>
                  <span class="sichat-user-chip-role">Consultor</span>
                </div>
                <v-icon size="18" class="d-none d-sm-block">mdi-chevron-down</v-icon>
              </div>
            </template>
            <v-list min-width="220" rounded="lg" class="py-1">
              <v-list-item :title="userStore.user.user" subtitle="Consultor" lines="two">
                <template v-slot:prepend>
                  <span class="sichat-user-chip-avatar">{{ userInitial }}</span>
                </template>
              </v-list-item>
              <v-divider class="my-1" />
              <v-list-item link @click="changeTheme" :title="t('message.changeTheme')" prepend-icon="mdi-theme-light-dark" />
              <v-list-item link @click="changeLanguage" :title="t('message.changeLanguage')" prepend-icon="mdi-translate" />
              <v-divider class="my-1" />
              <v-list-item link @click="destroySession" :title="t('message.closeSession')" prepend-icon="mdi-logout" base-color="error" />
            </v-list>
          </v-menu>
        </div>
      </div>
    </v-app-bar>

    <v-main class="sichat-main">
      <div class="sichat-content">
        <router-view />
      </div>
    </v-main>
  </v-app>
</template>

<style scoped>
.sichat-topbar-bar {
  background: color-mix(in srgb, rgb(var(--v-theme-surface)) 80%, transparent) !important;
  backdrop-filter: saturate(180%) blur(12px);
  -webkit-backdrop-filter: saturate(180%) blur(12px);
  border-bottom: 1px solid var(--sichat-border) !important;
}

.sichat-topbar-inner {
  align-items: center;
  display: flex;
  gap: var(--space-4);
  padding: 0 var(--space-5);
  width: 100%;
}

.sichat-topbar-left {
  align-items: center;
  display: flex;
  gap: var(--space-3);
  min-width: 0;
}

.sichat-topbar-actions {
  align-items: center;
  display: flex;
  gap: var(--space-1);
  margin-left: auto;
}

.sichat-sidebar-nav {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

@media (max-width: 600px) {
  .sichat-topbar-inner {
    padding: 0 var(--space-3);
  }
  .sichat-topbar-title {
    font-size: var(--font-size-sm);
  }
}
</style>

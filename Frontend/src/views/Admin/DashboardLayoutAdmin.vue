<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { useDisplay } from 'vuetify';
import UserStore from '@/stores/UserStore';
import ContactosService from '@/services/ContactosService';
import ConsultorService from '@/services/ConsultorService';
import { pusher, initializePusher } from '@/plugins/pusher';
import { showErrorDialogTemprary } from '../../Utils/Dialogs';

const display = useDisplay();
const { t, locale } = useI18n();
const userStore = UserStore();
const router = useRouter();
const route = useRoute();

const sidebar = ref(true);
const rail = ref(false);
const expandedRoutes = ref({});
const newMessages = ref('');
let pollHandle = null;
let heartbeatHandle = null;
let unreadDebounce = null;
let badgeChannels = [];

const isMobile = computed(() => display.mobile.value);

const menuGroups = [
  { key: 'panel', name: 'menu-panel', title: 'Panel', icon: 'mdi-view-dashboard-outline' },
  { key: 'equipo', name: 'menu-equipo', title: 'Equipo', icon: 'mdi-account-group-outline' },
  { key: 'comunicacion', name: 'menu-comunicacion', title: 'Comunicacion', icon: 'mdi-message-processing-outline' },
  { key: 'automatizacion', name: 'menu-automatizacion', title: 'Automatizacion', icon: 'mdi-graph-outline' },
  { key: 'encuestas', name: 'menu-encuestas', title: 'Encuestas', icon: 'mdi-poll' },
  { key: 'microsip', name: 'menu-microsip', title: 'Microsip', icon: 'mdi-database-outline' },
  { key: 'sistema', name: 'menu-sistema', title: 'Sistema', icon: 'mdi-cog-outline' },
];

const menuGroupMap = menuGroups.reduce((groups, group) => {
  groups[group.key] = {
    name: group.name,
    path: null,
    meta: {
      icon: group.icon,
      title: group.title,
      isMenuGroup: true,
    },
    children: [],
  };
  return groups;
}, {});

const visibleMenuChildren = (ruta) => {
  const children = ruta.children?.filter(child => !child.meta?.hidden) ?? [];
  return [ruta, ...children.map(child => ({ ...child, children: [] }))];
};

const rutas = computed(() => {
  const directRoutes = [];
  const groupedRoutes = menuGroups.map(group => ({
    ...menuGroupMap[group.key],
    children: [],
  }));
  const groupedByKey = Object.fromEntries(groupedRoutes.map(group => [group.name.replace('menu-', ''), group]));
  const adminRoute = router.options.routes.find(ruta => ruta.name === 'dashboard');

  (adminRoute?.children ?? [])
    .filter(ruta => !ruta.meta?.hidden)
    .forEach((ruta) => {
      const groupKey = ruta.meta?.menuGroup;
      if (!groupKey || !groupedByKey[groupKey]) {
        directRoutes.push(ruta);
        return;
      }

      groupedByKey[groupKey].children.push(...visibleMenuChildren(ruta));
    });

  return [
    ...directRoutes,
    ...groupedRoutes.filter(group => group.children.length > 0),
  ];
});

const userInitial = computed(() => userStore.user.user?.substring(0, 1) || '?');

const hasActiveRoute = (ruta) => {
  if (route.name === ruta.name) return true;
  return ruta.children?.some(hasActiveRoute) ?? false;
};

const isRouteActive = (ruta) => {
  return hasActiveRoute(ruta);
};

const goToRoute = (path) => {
  router.push(path);
  if (isMobile.value) sidebar.value = false;
};

const navigateExternal = (href) => {
  const token = userStore.user?.token;
  const url = token ? `${href}?_t=${encodeURIComponent(token)}` : href;
  window.location.href = url;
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

const loadNewMessages = async ({ silent = false } = {}) => {
  try {
    const response = await ContactosService.mensajesPendientes();
    const count = response.data.dataset.unread_count;
    newMessages.value = count > 99 ? '+99' : (count > 0 ? String(count) : '');
  } catch (e) {
    // Los refrescos de fondo (poll/pusher) no deben abrir diálogos de error.
    if (!silent) showErrorDialogTemprary(e);
  }
};

// Coalesce ráfagas de eventos Pusher en un solo refresh del badge.
const scheduleUnreadRefresh = () => {
  if (unreadDebounce) clearTimeout(unreadDebounce);
  unreadDebounce = setTimeout(() => loadNewMessages({ silent: true }), 1200);
};

const subscribeUnreadRealtime = async () => {
  try {
    await initializePusher();
    if (!pusher.value) return;
    const chat = pusher.value.subscribe('chat');
    chat.bind('MessageSent', scheduleUnreadRefresh);
    const chatUpdate = pusher.value.subscribe('chatupdate');
    chatUpdate.bind('Chatlistchange', scheduleUnreadRefresh);
    badgeChannels = [
      { ch: chat, ev: 'MessageSent', name: 'chat' },
      { ch: chatUpdate, ev: 'Chatlistchange', name: 'chatupdate' },
    ];
  } catch (e) {
    // Sin realtime el badge sigue funcionando vía el poll de 60s.
    console.warn('Badge realtime no disponible:', e);
  }
};

onMounted(async () => {
  await userStore.setApiKey();
  await loadNewMessages();
  subscribeUnreadRealtime();
  sidebar.value = !isMobile.value;
  rail.value = false;
  expandedRoutes.value = rutas.value.reduce((expanded, ruta) => {
    if (ruta.meta?.isMenuGroup) expanded[ruta.name] = true;
    return expanded;
  }, {});
  pollHandle = setInterval(() => loadNewMessages({ silent: true }), 60_000);

  // Heartbeat: mantiene users.ultima_conexion fresca mientras el panel esta
  // abierto (en cualquier seccion), no solo al navegar/cargar la bandeja.
  // Asi el handoff a humano (pickLeastBusy) ve el estado real de actividad.
  const sendHeartbeat = () => {
    const uid = userStore.user?.id;
    if (!uid) return;
    ConsultorService.actualizarUltimaConexion({ id: uid }).catch(() => { /* noop */ });
  };
  sendHeartbeat();
  heartbeatHandle = setInterval(sendHeartbeat, 30_000);
});

onBeforeUnmount(() => {
  if (pollHandle) clearInterval(pollHandle);
  if (heartbeatHandle) clearInterval(heartbeatHandle);
  if (unreadDebounce) clearTimeout(unreadDebounce);
  badgeChannels.forEach(({ ch, ev }) => {
    try { ch.unbind(ev, scheduleUnreadRefresh); } catch (e) { /* noop */ }
  });
  badgeChannels = [];
});

defineExpose({ loadNewMessages });
</script>

<template>
  <v-app :theme="userStore.modo ? 'light' : 'dark'" class="sichat-app-shell">
    <!-- FAB para abrir sidebar en móvil cuando está oculto -->
    <v-btn
      v-if="isMobile && !sidebar"
      icon
      class="sichat-fab"
      size="large"
      @click="burger"
    >
      <v-icon>mdi-menu</v-icon>
    </v-btn>

    <!-- Sidebar -->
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
        <button class="sichat-sidebar-brand-logo" type="button" @click="burger" :aria-label="t('message.toggleMenu') || 'Menú'">
          <img src="/logo_sichat.png" alt="Sichat" />
        </button>
        <div class="sichat-sidebar-brand-text">
          <strong>Sichat</strong>
          <span>Administración</span>
        </div>
      </div>

      <div class="sichat-sidebar-section-label">Menú principal</div>

      <div class="sichat-sidebar-nav">
        <template v-for="ruta in rutas" :key="ruta.name">
          <div
            class="sichat-sidebar-item"
            :class="{ 'is-active': isRouteActive(ruta), 'is-group': ruta.meta?.isMenuGroup }"
            @click="toggleRouteExpand(ruta)"
          >
            <span class="sichat-sidebar-item-icon">
              <v-icon :size="20">{{ ruta.meta?.icon }}</v-icon>
            </span>
            <span class="sichat-sidebar-item-label">
              {{ ruta.meta?.title || ruta.name }}
            </span>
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
                @click="hija.meta?.externalHref ? navigateExternal(hija.meta.externalHref) : goToRoute(hija.path)"
              >
                <v-icon size="16">{{ hija.meta?.icon }}</v-icon>
                <span>{{ hija.meta?.title || hija.name }}</span>
              </div>
            </div>
          </v-expand-transition>
        </template>
      </div>
    </v-navigation-drawer>

    <!-- Topbar global -->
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
            {{ route.meta?.title || route.name }}
          </div>
        </div>

        <div class="sichat-topbar-actions">
          <button
            class="sichat-topbar-iconbtn"
            type="button"
            @click="goToRoute('/chat')"
            :aria-label="t('message.openChats') || 'Abrir chats'"
          >
            <v-icon>mdi-message-text-outline</v-icon>
            <span v-if="newMessages" class="sichat-badge">{{ newMessages }}</span>
          </button>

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
                  <span class="sichat-user-chip-role">Administrador</span>
                </div>
                <v-icon size="18" class="d-none d-sm-block">mdi-chevron-down</v-icon>
              </div>
            </template>
            <v-list min-width="220" rounded="lg" class="py-1">
              <v-list-item :title="userStore.user.user" subtitle="Administrador" lines="two">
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

.sichat-sidebar-item.is-group {
  margin-top: var(--space-1);
  opacity: 0.95;
}

.sichat-sidebar-item.is-group .sichat-sidebar-item-label {
  font-size: var(--font-size-sm);
  font-weight: 800;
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

<template>
  <div class="activity-page">
    <header class="activity-header">
      <div class="activity-header-text">
        <span class="sichat-brand-pill">
          <v-icon size="14">mdi-access-point-network</v-icon>
          Conexión de consultores
        </span>
        <h1>Estado de conexión</h1>
        <p class="activity-subtitle">Quién está conectado en este momento y cuándo se conectó por última vez.</p>
      </div>
      <div class="activity-live">
        <span class="activity-live-dot" />
        <span>En vivo</span>
      </div>
    </header>

    <div v-if="consultores.length" class="activity-grid">
      <div
        v-for="consultor in consultores"
        :key="consultor.nombre"
        class="activity-card"
        :class="{ 'is-inactive': !consultor.conectado }"
      >
        <div class="activity-card-head">
          <div class="activity-avatar" :style="avatarStyle(consultor.nombre)">
            <span>{{ initialOf(consultor.nombre) }}</span>
            <span class="activity-avatar-status" :class="consultor.conectado ? 'is-active' : 'is-inactive'" />
          </div>
          <div class="activity-card-id">
            <div class="activity-name">{{ consultor.nombre }}</div>
            <span class="activity-status-chip" :class="consultor.conectado ? 'is-active' : 'is-inactive'">
              <span class="activity-status-dot" />
              {{ consultor.conectado ? 'Conectado' : 'Desconectado' }}
            </span>
          </div>
        </div>

        <div class="activity-card-body">
          <div class="activity-row">
            <span class="activity-row-label">
              <v-icon size="14">mdi-login-variant</v-icon>
              Último inicio de sesión
            </span>
            <span class="activity-row-value">{{ formatFecha(consultor.ultimo_inicio) }}</span>
          </div>
        </div>
      </div>
    </div>

    <div v-else class="activity-empty">
      <v-icon size="40" color="surface-variant">mdi-access-point-network-off</v-icon>
      <p>Sin registros de conexión por ahora.</p>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import DashboardService from '@/services/DashboardService';

const consultores = ref([]);

const loadConsultores = async () => {
  try {
    const response = await DashboardService.getConsultoresConexion();
    consultores.value = response.data.dataset;
  } catch (error) {
    console.error('Error al obtener los consultores', error);
  }
};

const formatFecha = (fecha) => {
  if (!fecha) return 'Sin registro';
  const date = new Date(fecha);
  return date.toLocaleString('es-MX', {
    day: '2-digit', month: 'short', year: 'numeric',
    hour: '2-digit', minute: '2-digit',
  });
};

const initialOf = (name) => name?.charAt(0).toUpperCase() || '?';

const PALETTE = [
  ['#128b7e', '#0b6158'],
  ['#ff7f22', '#c65b12'],
  ['#3b9eea', '#1576b8'],
  ['#4ade80', '#16a34a'],
  ['#a855f7', '#7e22ce'],
  ['#f59e0b', '#b45309'],
];

const hashCode = (str) => {
  let h = 0;
  for (let i = 0; i < (str?.length || 0); i++) h = (h * 31 + str.charCodeAt(i)) | 0;
  return Math.abs(h);
};

const avatarStyle = (name) => {
  const [a, b] = PALETTE[hashCode(name) % PALETTE.length];
  return { background: `linear-gradient(135deg, ${a}, ${b})` };
};

onMounted(() => {
  loadConsultores();
});

const intervalo = setInterval(loadConsultores, 2000);
onUnmounted(() => clearInterval(intervalo));
</script>


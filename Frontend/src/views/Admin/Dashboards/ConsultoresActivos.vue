<template>
  <div class="activity-page">
    <header class="activity-header">
      <div class="activity-header-text">
        <span class="sichat-brand-pill">
          <v-icon size="14">mdi-account-clock-outline</v-icon>
          Actividad de consultores
        </span>
        <h1>Estado de actividad</h1>
        <p class="activity-subtitle">Vista en tiempo real de la última actividad de cada consultor.</p>
      </div>
      <div class="activity-live">
        <span class="activity-live-dot" />
        <span>En vivo</span>
      </div>
    </header>

    <div v-if="consultores.length" class="activity-grid">
      <button
        v-for="consultor in consultores"
        :key="consultor.id ?? consultor.nombre"
        type="button"
        class="activity-card"
        :class="{
          'is-inactive': consultor.estado === 'inactivo',
          'is-eligible': consultor.proximo_handoff,
        }"
        @click="goToChat(consultor)"
      >
        <span v-if="consultor.proximo_handoff" class="activity-eligible-pill">
          <v-icon size="12">mdi-account-arrow-right</v-icon>
          Recibe el siguiente handoff
        </span>

        <div class="activity-card-head">
          <div class="activity-avatar" :style="avatarStyle(consultor.nombre)">
            <span>{{ initialOf(consultor.nombre) }}</span>
            <span class="activity-avatar-status" :class="`is-${consultor.estado}`" />
          </div>
          <div class="activity-card-id">
            <div class="activity-name">{{ consultor.nombre }}</div>
            <span class="activity-status-chip" :class="`is-${consultor.estado}`">
              <span class="activity-status-dot" />
              {{ estadoLabel(consultor.estado) }}
            </span>
          </div>
        </div>

        <div class="activity-card-body">
          <div class="activity-row">
            <span class="activity-row-label">
              <v-icon size="14">mdi-clock-outline</v-icon>
              Última conexión
            </span>
            <span class="activity-row-value">
              {{ formatRelative(consultor.segundos_desde_conexion, consultor.ultima_conexion) }}
            </span>
          </div>
          <div class="activity-row">
            <span class="activity-row-label">
              <v-icon size="14">mdi-chat-outline</v-icon>
              Conversaciones abiertas
            </span>
            <span class="activity-load-badge" :class="{ 'is-zero': !consultor.conversaciones_activas }">
              {{ consultor.conversaciones_activas ?? 0 }}
            </span>
          </div>
          <div class="activity-row">
            <span class="activity-row-label">
              <v-icon size="14">mdi-message-outline</v-icon>
              Último mensaje
            </span>
            <span class="activity-row-value activity-row-value--ellipsis" :title="consultor.ultimo_mensaje || '—'">
              {{ consultor.ultimo_mensaje || '—' }}
            </span>
          </div>
        </div>

        <div class="activity-card-footer">
          <span>Ver conversación</span>
          <v-icon size="16">mdi-arrow-right</v-icon>
        </div>
      </button>
    </div>

    <div v-else class="activity-empty">
      <v-icon size="40" color="surface-variant">mdi-account-off-outline</v-icon>
      <p>Aún no hay consultores con actividad registrada.</p>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import DashboardService from '@/services/DashboardService';

const router = useRouter();
const consultores = ref([]);

const loadConsultores = async () => {
  try {
    const response = await DashboardService.getConsultoresActivos();
    consultores.value = response.data.dataset;
  } catch (error) {
    console.error('Error al obtener los consultores', error);
  }
};

// Tiempo relativo: usa los segundos ya calculados por el backend; cae a la
// fecha absoluta cuando ya pasó más de un día.
const formatRelative = (segs, fecha) => {
  if (segs === null || segs === undefined) return 'Sin registro';
  if (segs < 60) return `hace ${segs}s`;
  if (segs < 3600) return `hace ${Math.floor(segs / 60)} min`;
  if (segs < 86400) return `hace ${Math.floor(segs / 3600)} h`;
  if (!fecha) return 'hace mucho';
  const date = new Date(fecha);
  return date.toLocaleString('es-MX', {
    day: '2-digit', month: 'short', year: 'numeric',
    hour: '2-digit', minute: '2-digit',
  });
};

const estadoLabel = (estado) => ({
  online: 'Online ahora',
  activo: 'Activo',
  inactivo: 'Inactivo',
}[estado] || 'Inactivo');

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

// Polling cada 5s (antes 2s — innecesariamente agresivo para "última actividad").
const intervalo = setInterval(loadConsultores, 5000);
onUnmounted(() => clearInterval(intervalo));

const goToChat = (consultor) => {
  router.push({
    name: 'Chat',
    query: {
      uc: consultor.ultimo_mensaje_contact_id,
      um: consultor.ultimo_mensaje_id,
    },
  });
};
</script>

<style scoped>
/* Tricolor: online (verde) / activo (azul, trabajando recientemente) / inactivo (gris). */
.activity-status-chip.is-online {
  background: rgba(34, 197, 94, 0.12);
  color: #15803d;
}
.activity-status-chip.is-activo {
  background: rgba(59, 130, 246, 0.12);
  color: #1d4ed8;
}
.activity-status-chip.is-inactivo {
  background: var(--sichat-surface-sunken, #f1f5f9);
  color: var(--sichat-muted, #64748b);
}

.activity-avatar-status.is-online { background: #22c55e; }
.activity-avatar-status.is-activo { background: #3b82f6; }
.activity-avatar-status.is-inactivo { background: #cbd5e1; }

/* Resalta al consultor que recibirá el siguiente handoff automático. */
.activity-card.is-eligible {
  outline: 2px solid #16a34a;
  outline-offset: -2px;
  box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.08);
}
.activity-eligible-pill {
  align-items: center;
  background: rgba(34, 197, 94, 0.15);
  border-radius: var(--radius-pill, 9999px);
  color: #15803d;
  display: inline-flex;
  font-size: 11px;
  font-weight: 700;
  gap: 4px;
  margin-bottom: 8px;
  padding: 3px 8px;
  width: fit-content;
}

/* Badge numérico con la carga (conversaciones abiertas). */
.activity-load-badge {
  background: rgba(59, 130, 246, 0.12);
  border-radius: var(--radius-pill, 9999px);
  color: #1d4ed8;
  font-weight: 700;
  min-width: 28px;
  padding: 2px 10px;
  text-align: center;
}
.activity-load-badge.is-zero {
  background: var(--sichat-surface-sunken, #f1f5f9);
  color: var(--sichat-muted, #94a3b8);
}
</style>

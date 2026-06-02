<template>
  <div class="dashboard-page">
    <section class="dashboard-header">
      <div class="dashboard-header-text">
        <span class="sichat-brand-pill">
          <v-icon size="14">mdi-view-dashboard-outline</v-icon>
          Panel general
        </span>
        <h1>Bienvenido, {{ userStore.user.user }}</h1>
        <p class="dashboard-subtitle">Resumen operativo de campañas, contactos y conversaciones.</p>
      </div>

      <div class="dashboard-header-actions">
        <v-btn variant="tonal" color="sibot" rounded="lg" size="large" @click="goToRoute('/chat')">
          <v-icon start>mdi-message-text-outline</v-icon>
          Abrir chats
        </v-btn>
        <v-btn class="sichat-primary-action" rounded="lg" size="large" elevation="0" @click="goToRoute('/campaigns')">
          <v-icon start>mdi-bullhorn-outline</v-icon>
          Campañas
        </v-btn>
      </div>
    </section>

    <div class="dashboard-kpis">
      <button
        v-for="metric in metrics"
        :key="metric.title"
        type="button"
        class="dashboard-kpi-card"
        @click="goToRoute(metric.route)"
      >
        <div class="dashboard-kpi-top">
          <span class="dashboard-kpi-title">{{ metric.title }}</span>
          <div class="dashboard-kpi-icon" :class="metric.accentClass">
            <v-icon size="20">{{ metric.icon }}</v-icon>
          </div>
        </div>
        <div class="dashboard-kpi-value">{{ metric.value }}</div>
        <div class="dashboard-kpi-detail">{{ metric.detail }}</div>
      </button>
    </div>

    <div class="dashboard-charts">
      <article class="dashboard-chart-card">
        <header class="dashboard-chart-header">
          <p class="dashboard-chart-label">Actividad</p>
          <h2>Conversaciones en el mes</h2>
        </header>
        <div class="dashboard-chart-body">
          <canvas id="conversacionesMes"></canvas>
          <div v-if="!countConversations.length" class="dashboard-empty-state">
            <v-icon size="32" color="surface-variant">mdi-chart-bar</v-icon>
            <span>Sin datos para mostrar</span>
          </div>
        </div>
      </article>

      <article class="dashboard-chart-card">
        <header class="dashboard-chart-header">
          <p class="dashboard-chart-label">Rendimiento</p>
          <h2>Duración promedio de conversaciones</h2>
        </header>
        <div class="dashboard-chart-body">
          <canvas id="duracionConversaciones"></canvas>
          <div v-if="!promConversations.length" class="dashboard-empty-state">
            <v-icon size="32" color="surface-variant">mdi-timer-sand</v-icon>
            <span>Sin datos para mostrar</span>
          </div>
        </div>
      </article>
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Chart, registerables } from 'chart.js';
import DashboardService from '@/services/DashboardService';
import UserStore from '@/stores/UserStore';
import { useRouter } from 'vue-router';

Chart.register(...registerables);

const router = useRouter();
const userStore = UserStore();

const readCssVar = (name, fallback) => {
  if (typeof window === 'undefined') return fallback;
  const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  return v || fallback;
};

const campaignsData = ref({});
const lastCampaignData = ref({});
const contactsData = ref({});
const countConversations = ref([]);
const promConversations = ref([]);
let conversationsChart = null;
let durationChart = null;

const metrics = computed(() => [
  {
    title: 'Campanas',
    value: campaignsData.value.total_campaigns ?? 0,
    detail: `${campaignsData.value.average_read_rate ?? 0}% tasa de lecturas`,
    icon: 'mdi-bullhorn-outline',
    route: '/campaigns',
    accentClass: 'accent-orange',
  },
  {
    title: 'Ultima campana',
    value: lastCampaignData.value.total_messages ?? 0,
    detail: `${lastCampaignData.value.read_rate ?? 0}% leidos`,
    icon: 'mdi-send-outline',
    route: '/campaigns',
    accentClass: 'accent-teal',
  },
  {
    title: 'Contactos',
    value: contactsData.value.total_contacts ?? 0,
    detail: `${contactsData.value.new_contacts_this_month ?? 0} nuevos este mes`,
    icon: 'mdi-account-multiple-outline',
    route: '/contactos',
    accentClass: 'accent-blue',
  },
  {
    title: 'Chats abiertos',
    value: contactsData.value.chat_abiertos ?? 0,
    detail: `${contactsData.value.total_conversaciones_resueltas ?? 0} conversaciones resueltas`,
    icon: 'mdi-chat-outline',
    route: '/chat',
    accentClass: 'accent-green',
  },
]);

const loadDashboardData = async () => {
  try {
    const [campaignsRes, lastCampaignRes, contactsRes, conversationsRes, promConversationsRes] = await Promise.all([
      DashboardService.getCampaignData(),
      DashboardService.getCampaignLast(),
      DashboardService.getContactsData(),
      DashboardService.getCountConversations(),
      DashboardService.getPromConversations(),
    ]);

    campaignsData.value = campaignsRes?.data.dataset || {};
    lastCampaignData.value = lastCampaignRes?.data.dataset || {};
    contactsData.value = contactsRes?.data || {};
    countConversations.value = conversationsRes?.data.consultores || [];
    promConversations.value = promConversationsRes?.data || [];

    await nextTick();
    renderCharts();
  } catch (error) {
    console.error('Error al cargar los datos del dashboard:', error);
  }
};

const getChartOptions = () => {
  const tickColor = readCssVar('--sichat-muted', '#64736f');
  const tooltipBg = readCssVar('--sichat-ink', '#172421');
  const tooltipText = readCssVar('--sichat-surface', '#ffffff');
  const gridColor = userStore.modo
    ? 'rgba(100, 115, 111, 0.14)'
    : 'rgba(255, 255, 255, 0.08)';

  return {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: tooltipBg,
        titleColor: tooltipText,
        bodyColor: tooltipText,
        padding: 12,
        cornerRadius: 8,
        displayColors: false,
      },
    },
    scales: {
      x: {
        grid: { display: false },
        ticks: { color: tickColor, font: { weight: 600 } },
      },
      y: {
        beginAtZero: true,
        grid: { color: gridColor, drawBorder: false },
        ticks: { color: tickColor, precision: 0 },
      },
    },
  };
};

const renderCharts = () => {
  conversationsChart?.destroy();
  durationChart?.destroy();

  if (countConversations.value.length) {
    const ctx1 = document.getElementById('conversacionesMes')?.getContext('2d');
    if (ctx1) {
      conversationsChart = new Chart(ctx1, {
        type: 'bar',
        data: {
          labels: countConversations.value.map(item => item.consultor),
          datasets: [
            {
              label: 'Conversaciones',
              data: countConversations.value.map(item => item.cantidad_conversaciones),
              backgroundColor: '#128b7e',
              borderRadius: 8,
              maxBarThickness: 48,
            },
          ],
        },
        options: getChartOptions(),
      });
    }
  }

  if (promConversations.value.length) {
    const ctx2 = document.getElementById('duracionConversaciones')?.getContext('2d');
    if (ctx2) {
      durationChart = new Chart(ctx2, {
        type: 'bar',
        data: {
          labels: promConversations.value.map(item => item.consultor),
          datasets: [
            {
              label: 'Duracion promedio (minutos)',
              data: promConversations.value.map(item => item.duracion_promedio),
              backgroundColor: '#ff7f22',
              borderRadius: 8,
              maxBarThickness: 48,
            },
          ],
        },
        options: getChartOptions(),
      });
    }
  }
};

watch(() => userStore.modo, async () => {
  await nextTick();
  renderCharts();
});

onMounted(() => {
  loadDashboardData();
});

onBeforeUnmount(() => {
  conversationsChart?.destroy();
  durationChart?.destroy();
});

const goToRoute = (path) => {
  router.push(path);
};
</script>

<style scoped>
.dashboard-page {
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
}

.dashboard-header {
  align-items: flex-end;
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-5);
  justify-content: space-between;
  padding: var(--space-6) var(--space-6);
  position: relative;
  overflow: hidden;
}

.dashboard-header::before {
  background: radial-gradient(circle at 0% 0%, rgba(18, 139, 126, 0.10), transparent 60%);
  content: '';
  inset: 0;
  pointer-events: none;
  position: absolute;
}

.dashboard-header-text {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  min-width: 0;
  position: relative;
  z-index: 1;
}

.dashboard-header h1 {
  color: var(--sichat-ink);
  font-size: clamp(1.5rem, 2.4vw, 2.1rem);
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: var(--leading-tight);
  margin: var(--space-1) 0 0;
}

.dashboard-subtitle {
  color: var(--sichat-muted);
  font-size: var(--font-size-base);
  margin: 0;
}

.dashboard-header-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  position: relative;
  z-index: 1;
}

/* KPIs */
.dashboard-kpis {
  display: grid;
  gap: var(--space-4);
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
}

.dashboard-kpi-card {
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  cursor: pointer;
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: var(--space-5);
  position: relative;
  text-align: left;
  transition: border-color var(--duration-base) var(--ease-out),
              box-shadow var(--duration-base) var(--ease-out),
              transform var(--duration-base) var(--ease-out);
}

.dashboard-kpi-card:hover {
  border-color: var(--sichat-border-strong);
  box-shadow: var(--shadow-md);
  transform: translateY(-2px);
}

.dashboard-kpi-card:focus-visible {
  box-shadow: var(--shadow-focus);
  outline: none;
}

.dashboard-kpi-top {
  align-items: flex-start;
  display: flex;
  gap: var(--space-3);
  justify-content: space-between;
}

.dashboard-kpi-title {
  color: var(--sichat-muted);
  font-size: var(--font-size-xs);
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.dashboard-kpi-icon {
  align-items: center;
  border-radius: var(--radius-md);
  color: #ffffff;
  display: inline-flex;
  height: 40px;
  justify-content: center;
  width: 40px;
}

.accent-orange { background: linear-gradient(135deg, #ff9a4d, var(--sichat-orange-dark)); }
.accent-teal   { background: linear-gradient(135deg, var(--sichat-teal), var(--sichat-teal-dark)); }
.accent-blue   { background: linear-gradient(135deg, #3b9eea, #1576b8); }
.accent-green  { background: linear-gradient(135deg, #4ade80, #16a34a); }

.dashboard-kpi-value {
  color: var(--sichat-ink);
  font-size: 2rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: 1;
}

.dashboard-kpi-detail {
  color: var(--sichat-muted);
  font-size: var(--font-size-sm);
  margin-top: auto;
}

/* Charts */
.dashboard-charts {
  display: grid;
  gap: var(--space-4);
  grid-template-columns: 1fr;
}

@media (min-width: 1024px) {
  .dashboard-charts {
    grid-template-columns: 1fr 1fr;
  }
}

.dashboard-chart-card {
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  display: flex;
  flex-direction: column;
  min-height: 360px;
  padding: var(--space-5);
}

.dashboard-chart-header {
  margin-bottom: var(--space-4);
}

.dashboard-chart-label {
  color: var(--sichat-teal);
  font-size: var(--font-size-xs);
  font-weight: 800;
  letter-spacing: 0.08em;
  margin: 0 0 var(--space-1);
  text-transform: uppercase;
}

.dashboard-chart-header h2 {
  color: var(--sichat-ink);
  font-size: var(--font-size-lg);
  font-weight: 800;
  letter-spacing: -0.01em;
  margin: 0;
}

.dashboard-chart-body {
  flex: 1;
  min-height: 270px;
  position: relative;
}

.dashboard-empty-state {
  align-items: center;
  background: var(--sichat-surface-sunken);
  border: 1px dashed var(--sichat-border-strong);
  border-radius: var(--radius-md);
  color: var(--sichat-muted);
  display: flex;
  flex-direction: column;
  font-weight: 600;
  gap: var(--space-2);
  inset: 0;
  justify-content: center;
  position: absolute;
}

@media (max-width: 900px) {
  .dashboard-header {
    align-items: flex-start;
    flex-direction: column;
    padding: var(--space-5);
  }

  .dashboard-header-actions {
    width: 100%;
  }

  .dashboard-header-actions .v-btn {
    flex: 1;
  }
}
</style>

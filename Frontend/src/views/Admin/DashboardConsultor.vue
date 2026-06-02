<template>
  <div class="consultor-page">
    <section class="consultor-header">
      <div class="consultor-header-text">
        <span class="sichat-brand-pill">
          <v-icon size="14">mdi-account-tie-outline</v-icon>
          Panel del consultor
        </span>
        <h1>¡Hola, {{ userStore.user.user }}!</h1>
        <p class="consultor-subtitle">Aquí puedes ver tu actividad de conversaciones y tiempos promedio.</p>
      </div>
    </section>

    <div class="consultor-charts">
      <article class="consultor-chart-card">
        <header class="consultor-chart-header">
          <p class="consultor-chart-label">Actividad</p>
          <h2>Conversaciones en el mes</h2>
        </header>
        <div class="consultor-chart-body">
          <canvas id="conversacionesMes"></canvas>
          <div v-if="!hasConversationsData" class="consultor-empty-state">
            <v-icon size="32" color="surface-variant">mdi-chart-bar</v-icon>
            <span>Sin datos para mostrar</span>
          </div>
        </div>
      </article>

      <article class="consultor-chart-card">
        <header class="consultor-chart-header">
          <p class="consultor-chart-label">Rendimiento</p>
          <h2>Duración promedio de conversaciones</h2>
        </header>
        <div class="consultor-chart-body">
          <canvas id="duracionConversaciones"></canvas>
          <div v-if="!hasDurationData" class="consultor-empty-state">
            <v-icon size="32" color="surface-variant">mdi-timer-sand</v-icon>
            <span>Sin datos para mostrar</span>
          </div>
        </div>
      </article>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue';
import { Chart, registerables } from 'chart.js';
import DashboardService from '@/services/DashboardService';
import UserStore from '@/stores/UserStore';
import { showErrorDialogTemprary } from '@/Utils/Dialogs';

const userStore = UserStore();
Chart.register(...registerables);

const datos = ref({});
let conversationsChart = null;
let durationChart = null;

const hasConversationsData = computed(() => !!datos.value?.conversaciones_mes?.length);
const hasDurationData = computed(() => !!datos.value?.duracion_promedio_conversaciones?.length);

const readCssVar = (name, fallback) => {
  if (typeof window === 'undefined') return fallback;
  const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  return v || fallback;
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

const loadDashboardData = async () => {
  try {
    const response = await DashboardService.getConsultorData(userStore.user.id);
    datos.value = response.data.dataset;
    await nextTick();
    renderCharts();
  } catch (error) {
    showErrorDialogTemprary(error);
    console.error('Error al cargar los datos del dashboard:', error);
  }
};

const renderCharts = () => {
  conversationsChart?.destroy();
  durationChart?.destroy();

  if (hasConversationsData.value) {
    const ctx1 = document.getElementById('conversacionesMes')?.getContext('2d');
    if (ctx1) {
      conversationsChart = new Chart(ctx1, {
        type: 'bar',
        data: {
          labels: datos.value.conversaciones_mes.map(item => item.mes),
          datasets: [
            {
              label: 'Conversaciones',
              data: datos.value.conversaciones_mes.map(item => item.cantidad_conversaciones),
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

  if (hasDurationData.value) {
    const ctx2 = document.getElementById('duracionConversaciones')?.getContext('2d');
    if (ctx2) {
      durationChart = new Chart(ctx2, {
        type: 'bar',
        data: {
          labels: datos.value.duracion_promedio_conversaciones.map(item => item.name),
          datasets: [
            {
              label: 'Duración promedio (min)',
              data: datos.value.duracion_promedio_conversaciones.map(item => item.duracion_promedio),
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
</script>

<style scoped>
.consultor-page {
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
}

.consultor-header {
  align-items: flex-end;
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-5);
  justify-content: space-between;
  padding: var(--space-6);
  position: relative;
  overflow: hidden;
}

.consultor-header::before {
  background: radial-gradient(circle at 0% 0%, rgba(255, 127, 34, 0.10), transparent 60%);
  content: '';
  inset: 0;
  pointer-events: none;
  position: absolute;
}

.consultor-header-text {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  min-width: 0;
  position: relative;
  z-index: 1;
}

.consultor-header h1 {
  color: var(--sichat-ink);
  font-size: clamp(1.5rem, 2.4vw, 2.1rem);
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: var(--leading-tight);
  margin: var(--space-1) 0 0;
}

.consultor-subtitle {
  color: var(--sichat-muted);
  font-size: var(--font-size-base);
  margin: 0;
}

.consultor-charts {
  display: grid;
  gap: var(--space-4);
  grid-template-columns: 1fr;
}

@media (min-width: 1024px) {
  .consultor-charts {
    grid-template-columns: 1fr 1fr;
  }
}

.consultor-chart-card {
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  display: flex;
  flex-direction: column;
  min-height: 360px;
  padding: var(--space-5);
}

.consultor-chart-header {
  margin-bottom: var(--space-4);
}

.consultor-chart-label {
  color: var(--sichat-teal);
  font-size: var(--font-size-xs);
  font-weight: 800;
  letter-spacing: 0.08em;
  margin: 0 0 var(--space-1);
  text-transform: uppercase;
}

.consultor-chart-header h2 {
  color: var(--sichat-ink);
  font-size: var(--font-size-lg);
  font-weight: 800;
  letter-spacing: -0.01em;
  margin: 0;
}

.consultor-chart-body {
  flex: 1;
  min-height: 270px;
  position: relative;
}

.consultor-empty-state {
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
  .consultor-header {
    align-items: flex-start;
    flex-direction: column;
    padding: var(--space-5);
  }
}
</style>

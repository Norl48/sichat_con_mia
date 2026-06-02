<template>
    <article class="chart-card">
        <header class="chart-card__header">
            <p class="chart-card__label">Actividad</p>
            <h2>Respuestas por día</h2>
        </header>
        <div class="chart-card__body">
            <canvas ref="canvasRef"></canvas>
            <div v-if="!hasData" class="chart-empty">
                <v-icon size="32" color="grey-lighten-1">mdi-chart-line</v-icon>
                <span>Sin respuestas en el período</span>
            </div>
        </div>
    </article>
</template>

<script setup>
import { ref, onMounted, watch, onBeforeUnmount, nextTick, computed } from 'vue'
import { Chart, registerables } from 'chart.js'

Chart.register(...registerables)

const props = defineProps({
    trend:        { type: Array,  default: () => [] },
    compareTrend: { type: Array,  default: () => null },
})

const canvasRef = ref(null)
let chart = null

const hasData = computed(() => props.trend.some((p) => p.count > 0))

function render() {
    if (chart) {
        chart.destroy()
        chart = null
    }
    if (!canvasRef.value || !props.trend.length) return

    const ctx = canvasRef.value.getContext('2d')

    const labels = props.trend.map((p) => {
        const d = new Date(p.date + 'T00:00:00')
        return d.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })
    })

    const datasets = [{
        label: 'Período actual',
        data: props.trend.map((p) => p.count),
        borderColor: '#128b7e',
        backgroundColor: 'rgba(18,139,126,.12)',
        fill: true,
        tension: 0.3,
        pointRadius: 3,
        pointBackgroundColor: '#128b7e',
    }]

    if (props.compareTrend && props.compareTrend.length) {
        const len = Math.min(props.trend.length, props.compareTrend.length)
        datasets.push({
            label: 'Período comparativo',
            data: props.compareTrend.slice(0, len).map((p) => p.count),
            borderColor: '#9ca3af',
            backgroundColor: 'transparent',
            fill: false,
            tension: 0.3,
            borderDash: [6, 4],
            pointRadius: 2,
            pointBackgroundColor: '#9ca3af',
            _compareDates: props.compareTrend.slice(0, len).map((p) => p.date),
        })
    }

    chart = new Chart(ctx, {
        type: 'line',
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: !!(props.compareTrend && props.compareTrend.length),
                    position: 'top',
                    align: 'end',
                    labels: { boxWidth: 12, font: { size: 11 } },
                },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    callbacks: {
                        title: (items) => {
                            if (items.length === 0) return ''
                            let title = items[0].label
                            const compareItem = items.find((it) => it.datasetIndex === 1)
                            if (compareItem) {
                                const compareDate = datasets[1]._compareDates?.[compareItem.dataIndex]
                                if (compareDate) {
                                    const d = new Date(compareDate + 'T00:00:00')
                                    title += `  ·  comp: ${d.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })}`
                                }
                            }
                            return title
                        },
                    },
                },
            },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } },
                x: { ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
            },
        },
    })
}

watch(() => [props.trend, props.compareTrend], async () => { await nextTick(); render() }, { deep: true })
onMounted(() => { nextTick(render) })
onBeforeUnmount(() => chart?.destroy())
</script>

<style scoped>
.chart-card {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 20px;
}
.chart-card__header { margin-bottom: 16px; }
.chart-card__label {
    font-size: 11px;
    font-weight: 600;
    color: #128b7e;
    text-transform: uppercase;
    letter-spacing: .08em;
    margin: 0 0 4px;
}
.chart-card__header h2 {
    font-size: 17px;
    font-weight: 600;
    margin: 0;
}
.chart-card__body {
    position: relative;
    height: 280px;
}
.chart-empty {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 8px;
    color: #9ca3af;
    background: white;
}
</style>

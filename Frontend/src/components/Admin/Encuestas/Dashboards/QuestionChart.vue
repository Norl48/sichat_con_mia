<template>
    <article class="qchart-card">
        <header class="qchart-card__header">
            <div>
                <span class="qchart-card__type">{{ typeLabel(question.type) }}</span>
                <h3 class="qchart-card__title">{{ question.text }}</h3>
            </div>
            <v-chip size="x-small" variant="tonal" color="primary">{{ question.total }} respuestas</v-chip>
        </header>

        <div v-if="isChartable" class="qchart-card__body">
            <canvas ref="canvasRef" :style="{ height: chartHeight + 'px' }"></canvas>
        </div>

        <div v-else-if="question.samples?.length" class="qchart-samples">
            <div v-if="question.stats" class="qchart-stats">
                <div><span>Promedio</span><strong>{{ question.stats.avg }}</strong></div>
                <div><span>Mínimo</span><strong>{{ question.stats.min }}</strong></div>
                <div><span>Máximo</span><strong>{{ question.stats.max }}</strong></div>
            </div>
            <p class="qchart-samples__label">Muestras recientes:</p>
            <ul class="qchart-samples__list">
                <li v-for="(s, i) in question.samples" :key="i">{{ s }}</li>
            </ul>
        </div>

        <div v-else class="qchart-empty">
            <v-icon size="24" color="grey-lighten-1">mdi-database-off-outline</v-icon>
            <span>Sin respuestas para esta pregunta</span>
        </div>
    </article>
</template>

<script setup>
import { ref, onMounted, watch, onBeforeUnmount, nextTick, computed } from 'vue'
import { Chart, registerables } from 'chart.js'

Chart.register(...registerables)

const props = defineProps({
    question:        { type: Object, required: true },
    compareQuestion: { type: Object, default: () => null },
})
const emit = defineEmits(['drilldown'])

const canvasRef = ref(null)
let chart = null

const isChartable = computed(() =>
    ['radio', 'check', 'rating'].includes(props.question.type)
    && props.question.breakdown
    && Object.keys(props.question.breakdown).length > 0
)

const chartHeight = computed(() => {
    const n = Object.keys(props.question.breakdown ?? {}).length
    return Math.max(140, Math.min(480, 60 + n * 36))
})

function typeLabel(t) {
    return { radio: 'Selección única', check: 'Selección múltiple', rating: 'Calificación', text: 'Texto libre', number: 'Número' }[t] || t
}

function render() {
    if (chart) {
        chart.destroy()
        chart = null
    }
    if (!isChartable.value || !canvasRef.value) return

    const labels    = Object.keys(props.question.breakdown)
    const dataMain  = Object.values(props.question.breakdown)
    const totalMain = dataMain.reduce((a, b) => a + b, 0)

    const datasets = [{
        label: 'Período actual',
        data: dataMain,
        backgroundColor: '#128b7e',
        borderRadius: 6,
        maxBarThickness: 28,
        _total: totalMain,
    }]

    if (props.compareQuestion?.breakdown) {
        const compareBreakdown = props.compareQuestion.breakdown
        const dataCompare  = labels.map((label) => compareBreakdown[label] ?? 0)
        const totalCompare = dataCompare.reduce((a, b) => a + b, 0)
        datasets.push({
            label: 'Período comparativo',
            data: dataCompare,
            backgroundColor: '#9ca3af',
            borderRadius: 6,
            maxBarThickness: 28,
            _total: totalCompare,
        })
    }

    const ctx = canvasRef.value.getContext('2d')
    chart = new Chart(ctx, {
        type: 'bar',
        data: { labels, datasets },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            onClick: (event, activeElements, chart) => {
                if (!activeElements || activeElements.length === 0) return
                const el           = activeElements[0]
                const datasetIndex = el.datasetIndex
                const index        = el.index
                const label        = chart.data.labels[index]
                const value        = chart.data.datasets[datasetIndex].data[index]
                if (!value || value === 0) return
                emit('drilldown', {
                    answerValue: String(label),
                    period: datasetIndex === 1 ? 'compare' : 'main',
                })
            },
            onHover: (event, activeElements) => {
                event.native.target.style.cursor = activeElements.length > 0 ? 'pointer' : 'default'
            },
            plugins: {
                legend: {
                    display: !!props.compareQuestion,
                    position: 'top',
                    align: 'end',
                    labels: { boxWidth: 12, font: { size: 11 } },
                },
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            const ds    = ctx.dataset
                            const total = ds._total || ds.data.reduce((a, b) => a + b, 0)
                            const pct   = total > 0 ? Math.round((ctx.parsed.x / total) * 100) : 0
                            const prefix = props.compareQuestion ? `${ds.label}: ` : ''
                            return `${prefix}${ctx.parsed.x} respuestas (${pct}%)`
                        },
                    },
                },
            },
            scales: {
                x: { beginAtZero: true, ticks: { precision: 0 } },
                y: { ticks: { autoSkip: false } },
            },
        },
    })
}

watch(() => [props.question, props.compareQuestion], async () => { await nextTick(); render() }, { deep: true })
onMounted(() => { nextTick(render) })
onBeforeUnmount(() => chart?.destroy())
</script>

<style scoped>
.qchart-card {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 20px;
}
.qchart-card__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 16px;
}
.qchart-card__type {
    font-size: 11px;
    font-weight: 600;
    color: #128b7e;
    text-transform: uppercase;
    letter-spacing: .08em;
}
.qchart-card__title {
    font-size: 16px;
    font-weight: 600;
    margin: 4px 0 0;
    color: #111827;
}
.qchart-card__body { position: relative; }
.qchart-samples__label {
    font-size: 12px;
    color: #6b7280;
    margin: 8px 0;
    text-transform: uppercase;
    letter-spacing: .05em;
    font-weight: 600;
}
.qchart-samples__list {
    list-style: none;
    padding: 0;
    margin: 0;
}
.qchart-samples__list li {
    padding: 8px 12px;
    background: #f9fafb;
    border-radius: 6px;
    margin-bottom: 6px;
    font-size: 14px;
}
.qchart-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin-bottom: 12px;
}
.qchart-stats > div {
    background: #f9fafb;
    padding: 12px;
    border-radius: 8px;
    text-align: center;
}
.qchart-stats > div span {
    display: block;
    font-size: 11px;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: .05em;
    margin-bottom: 4px;
}
.qchart-stats > div strong {
    font-size: 18px;
    color: #111827;
}
.qchart-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 24px;
    color: #9ca3af;
}
</style>

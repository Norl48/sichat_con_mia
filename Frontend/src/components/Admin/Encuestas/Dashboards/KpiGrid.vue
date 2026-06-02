<template>
    <div class="kpi-grid">
        <article class="kpi-card kpi-card--primary">
            <div class="kpi-card__top">
                <span class="kpi-card__title">Enviadas</span>
                <div class="kpi-card__icon kpi-card__icon--sent">
                    <v-icon size="20">mdi-send-outline</v-icon>
                </div>
            </div>
            <div class="kpi-card__value">{{ kpis.sent ?? 0 }}</div>
            <div class="kpi-card__detail">en el período seleccionado</div>
            <div v-if="compare" class="kpi-card__delta" :class="`is-${delta(kpis.sent, compare.kpis?.sent)?.direction}`">
                <v-icon size="14">{{ deltaIcon(delta(kpis.sent, compare.kpis?.sent)?.direction) }}</v-icon>
                <span>{{ delta(kpis.sent, compare.kpis?.sent)?.label }}</span>
                <span class="kpi-card__delta-prev">vs {{ compare.kpis?.sent ?? 0 }}</span>
            </div>
        </article>

        <article class="kpi-card">
            <div class="kpi-card__top">
                <span class="kpi-card__title">Contestadas</span>
                <div class="kpi-card__icon kpi-card__icon--completed">
                    <v-icon size="20">mdi-check-circle-outline</v-icon>
                </div>
            </div>
            <div class="kpi-card__value">{{ kpis.completed ?? 0 }}</div>
            <div class="kpi-card__detail">{{ kpis.pending ?? 0 }} aún pendientes</div>
            <div v-if="compare" class="kpi-card__delta" :class="`is-${delta(kpis.completed, compare.kpis?.completed)?.direction}`">
                <v-icon size="14">{{ deltaIcon(delta(kpis.completed, compare.kpis?.completed)?.direction) }}</v-icon>
                <span>{{ delta(kpis.completed, compare.kpis?.completed)?.label }}</span>
                <span class="kpi-card__delta-prev">vs {{ compare.kpis?.completed ?? 0 }}</span>
            </div>
        </article>

        <article class="kpi-card">
            <div class="kpi-card__top">
                <span class="kpi-card__title">Tasa de respuesta</span>
                <div class="kpi-card__icon kpi-card__icon--rate">
                    <v-icon size="20">mdi-percent-outline</v-icon>
                </div>
            </div>
            <div class="kpi-card__value">{{ kpis.completion_rate ?? 0 }}%</div>
            <div class="kpi-card__detail">contestadas / enviadas</div>
            <div v-if="compare" class="kpi-card__delta" :class="`is-${delta(kpis.completion_rate, compare.kpis?.completion_rate)?.direction}`">
                <v-icon size="14">{{ deltaIcon(delta(kpis.completion_rate, compare.kpis?.completion_rate)?.direction) }}</v-icon>
                <span>{{ delta(kpis.completion_rate, compare.kpis?.completion_rate)?.label }}</span>
                <span class="kpi-card__delta-prev">vs {{ compare.kpis?.completion_rate ?? 0 }}%</span>
            </div>
        </article>

        <article class="kpi-card">
            <div class="kpi-card__top">
                <span class="kpi-card__title">Período</span>
                <div class="kpi-card__icon kpi-card__icon--period">
                    <v-icon size="20">mdi-calendar-range</v-icon>
                </div>
            </div>
            <div class="kpi-card__value">{{ period?.days ?? 0 }} días</div>
            <div class="kpi-card__detail">{{ formatRange(period) }}</div>
        </article>
    </div>
</template>

<script setup>
defineProps({
    kpis:    { type: Object, default: () => ({}) },
    period:  { type: Object, default: () => ({}) },
    compare: { type: Object, default: () => null },
})

function formatRange(p) {
    if (!p?.from || !p?.to) return ''
    const from = new Date(p.from).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })
    const to   = new Date(p.to).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })
    return `${from} → ${to}`
}

function delta(current, previous) {
    if (previous === undefined || previous === null) return null
    if (previous === 0 && current === 0) return { pct: 0, direction: 'flat', label: '0%' }
    if (previous === 0) return { pct: null, direction: 'up', label: 'Nuevo' }
    const change = ((current - previous) / previous) * 100
    const direction = change > 0.5 ? 'up' : (change < -0.5 ? 'down' : 'flat')
    const sign = change > 0 ? '+' : ''
    return { pct: Math.round(change), direction, label: `${sign}${Math.round(change)}%` }
}

function deltaIcon(direction) {
    return { up: 'mdi-arrow-up', down: 'mdi-arrow-down', flat: 'mdi-minus' }[direction] || 'mdi-minus'
}
</script>

<style scoped>
.kpi-grid {
    display: grid;
    gap: 16px;
    grid-template-columns: repeat(4, 1fr);
    margin-bottom: 24px;
}
@media (max-width: 1100px) {
    .kpi-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 600px) {
    .kpi-grid { grid-template-columns: 1fr; }
}

.kpi-card {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 8px;
    transition: box-shadow .15s ease;
}
.kpi-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,.04); }
.kpi-card--primary {
    background: linear-gradient(135deg, #128b7e 0%, #0a6e63 100%);
    border: none;
    color: white;
}
.kpi-card--primary .kpi-card__title,
.kpi-card--primary .kpi-card__detail { color: rgba(255,255,255,.85); }
.kpi-card--primary .kpi-card__icon { background: rgba(255,255,255,.18); color: white; }

.kpi-card__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.kpi-card__title {
    font-size: 13px;
    font-weight: 500;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: .03em;
}
.kpi-card__icon {
    width: 36px;
    height: 36px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f3f4f6;
    color: #6b7280;
}
.kpi-card__icon--sent      { background: rgba(255,255,255,.18); }
.kpi-card__icon--completed { background: #d1fae5; color: #065f46; }
.kpi-card__icon--rate      { background: #fef3c7; color: #92400e; }
.kpi-card__icon--period    { background: #e0e7ff; color: #3730a3; }
.kpi-card__value {
    font-size: 32px;
    font-weight: 700;
    line-height: 1;
}
.kpi-card__detail {
    font-size: 13px;
    color: #6b7280;
}
.kpi-card__delta {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    font-weight: 600;
    margin-top: 8px;
    padding-top: 8px;
    border-top: 1px dashed #e5e7eb;
}
.kpi-card__delta.is-up   { color: #059669; }
.kpi-card__delta.is-down { color: #dc2626; }
.kpi-card__delta.is-flat { color: #6b7280; }
.kpi-card__delta-prev {
    margin-left: auto;
    font-size: 11px;
    font-weight: 500;
    color: #9ca3af;
}
.kpi-card--primary .kpi-card__delta           { border-top-color: rgba(255,255,255,.2); }
.kpi-card--primary .kpi-card__delta.is-up     { color: #6ee7b7; }
.kpi-card--primary .kpi-card__delta.is-down   { color: #fca5a5; }
.kpi-card--primary .kpi-card__delta-prev      { color: rgba(255,255,255,.7); }
</style>

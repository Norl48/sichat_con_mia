<template>
    <article v-if="nps?.enabled" class="nps-card">
        <div class="nps-card__left">
            <div class="nps-card__top">
                <span class="nps-card__label">NPS · Net Promoter Score</span>
                <v-tooltip location="top">
                    <template #activator="{ props }">
                        <v-icon v-bind="props" size="18" color="grey">mdi-information-outline</v-icon>
                    </template>
                    <span>{{ nps.question_text }}</span>
                </v-tooltip>
            </div>
            <div class="nps-card__score" :class="scoreClass">
                {{ nps.score > 0 ? '+' + nps.score : nps.score }}
            </div>
            <div class="nps-card__detail">
                Sobre {{ nps.total }} {{ nps.total === 1 ? 'respuesta' : 'respuestas' }} válidas
            </div>
            <div v-if="npsDelta" class="nps-card__compare" :class="`is-${npsDelta.direction}`">
                <v-icon size="14">{{ npsDelta.direction === 'up' ? 'mdi-arrow-up' : (npsDelta.direction === 'down' ? 'mdi-arrow-down' : 'mdi-minus') }}</v-icon>
                <span>{{ npsDelta.label }} puntos vs {{ npsDelta.prev > 0 ? '+' : '' }}{{ npsDelta.prev }}</span>
            </div>
        </div>

        <div class="nps-card__right">
            <div v-if="nps.total > 0" class="nps-bar">
                <div class="nps-bar__seg nps-bar__seg--prom" :style="{ width: pct(nps.promoters) + '%' }" :title="`Promotores: ${nps.promoters}`" />
                <div class="nps-bar__seg nps-bar__seg--pass" :style="{ width: pct(nps.passives) + '%' }" :title="`Pasivos: ${nps.passives}`" />
                <div class="nps-bar__seg nps-bar__seg--det"  :style="{ width: pct(nps.detractors) + '%' }" :title="`Detractores: ${nps.detractors}`" />
            </div>
            <div v-else class="nps-empty">Sin respuestas válidas todavía</div>

            <div class="nps-legend">
                <div class="nps-legend__item">
                    <span class="nps-legend__dot nps-legend__dot--prom"></span>
                    <div>
                        <div class="nps-legend__title">Promotores</div>
                        <div class="nps-legend__value">{{ nps.promoters }} <small>({{ pct(nps.promoters) }}%)</small></div>
                    </div>
                </div>
                <div class="nps-legend__item">
                    <span class="nps-legend__dot nps-legend__dot--pass"></span>
                    <div>
                        <div class="nps-legend__title">Pasivos</div>
                        <div class="nps-legend__value">{{ nps.passives }} <small>({{ pct(nps.passives) }}%)</small></div>
                    </div>
                </div>
                <div class="nps-legend__item">
                    <span class="nps-legend__dot nps-legend__dot--det"></span>
                    <div>
                        <div class="nps-legend__title">Detractores</div>
                        <div class="nps-legend__value">{{ nps.detractors }} <small>({{ pct(nps.detractors) }}%)</small></div>
                    </div>
                </div>
            </div>
        </div>
    </article>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    nps:        { type: Object, default: () => null },
    comparenps: { type: Object, default: () => null },
})

const npsDelta = computed(() => {
    if (!props.comparenps?.enabled) return null
    if (props.comparenps.total === 0) return null
    const diff = props.nps.score - props.comparenps.score
    return {
        value:     diff,
        label:     (diff >= 0 ? '+' : '') + diff,
        direction: diff > 0 ? 'up' : (diff < 0 ? 'down' : 'flat'),
        prev:      props.comparenps.score,
    }
})

function pct(n) {
    if (!props.nps?.total) return 0
    return Math.round((n / props.nps.total) * 100)
}

const scoreClass = computed(() => {
    const s = props.nps?.score ?? 0
    if (s >= 30) return 'is-excellent'
    if (s >= 0)  return 'is-good'
    return 'is-bad'
})
</script>

<style scoped>
.nps-card {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 24px;
    display: grid;
    grid-template-columns: 240px 1fr;
    gap: 32px;
    margin-bottom: 16px;
}
@media (max-width: 800px) {
    .nps-card { grid-template-columns: 1fr; gap: 16px; }
}

.nps-card__top {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 8px;
}
.nps-card__label {
    font-size: 11px;
    font-weight: 600;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: .08em;
}
.nps-card__score {
    font-size: 56px;
    font-weight: 700;
    line-height: 1;
    letter-spacing: -.02em;
}
.nps-card__score.is-excellent { color: #059669; }
.nps-card__score.is-good      { color: #128b7e; }
.nps-card__score.is-bad       { color: #dc2626; }
.nps-card__detail {
    font-size: 13px;
    color: #6b7280;
    margin-top: 8px;
}

.nps-card__right {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 16px;
}
.nps-bar {
    display: flex;
    height: 14px;
    border-radius: 7px;
    overflow: hidden;
    background: #f3f4f6;
}
.nps-bar__seg {
    height: 100%;
    transition: width .25s ease;
}
.nps-bar__seg--prom { background: #10b981; }
.nps-bar__seg--pass { background: #9ca3af; }
.nps-bar__seg--det  { background: #ef4444; }

.nps-empty {
    padding: 12px;
    text-align: center;
    color: #9ca3af;
    font-size: 13px;
    background: #f9fafb;
    border-radius: 8px;
}

.nps-legend {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}
.nps-legend__item {
    display: flex;
    align-items: center;
    gap: 10px;
}
.nps-legend__dot {
    width: 12px;
    height: 12px;
    border-radius: 3px;
    flex-shrink: 0;
}
.nps-legend__dot--prom { background: #10b981; }
.nps-legend__dot--pass { background: #9ca3af; }
.nps-legend__dot--det  { background: #ef4444; }
.nps-legend__title {
    font-size: 12px;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: .05em;
}
.nps-legend__value {
    font-size: 16px;
    font-weight: 600;
    color: #111827;
}
.nps-card__compare {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    font-weight: 600;
    margin-top: 8px;
    padding: 4px 10px;
    border-radius: 12px;
    background: #f3f4f6;
}
.nps-card__compare.is-up   { background: #d1fae5; color: #065f46; }
.nps-card__compare.is-down { background: #fee2e2; color: #991b1b; }
.nps-card__compare.is-flat { background: #f3f4f6; color: #6b7280; }

.nps-legend__value small {
    font-size: 12px;
    font-weight: 500;
    color: #6b7280;
}
</style>

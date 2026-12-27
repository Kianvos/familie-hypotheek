<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { type Loan, loans, today, euro, month, displayDate } from './portal'

type Point = {
    period: string
    balance: number
    extra?: number
    draw?: number
    current?: boolean
    forecast?: boolean
}
const props = defineProps<{ loan?: Loan }>()
const horizon = ref(0),
    idx = ref<number | null>(null)

function loanSeries(loan: Loan): Point[] {
    const history: Point[] = loan.balance_history.map((point, index) => ({
        ...point,
        current: index === loan.balance_history.length - 1,
    }))
    if (!history.length) history.push({ period: loan.start, balance: loan.balance, forecast: true })
    const future = loan.schedule
        .filter((row) => !row.paid && row.date > today.value)
        .map((row) => ({ period: row.date, balance: row.balance, forecast: true }))
    const points = [...history, ...future]
    if (!horizon.value) return points

    const months = horizon.value * 12
    const start = Math.max(0, Math.min(history.length - 1 - months / 2, points.length - months - 1))
    return points.slice(start, start + months + 1)
}

const series = computed<Point[]>(() => {
    if (props.loan) return loanSeries(props.loan)
    const now = today.value.slice(0, 7)
    const periods = [
        ...new Set(
            loans.value.flatMap((l) => l.schedule.map((r) => r.date.slice(0, 7))).filter((p) => p > now),
        ),
    ].sort()
    const dates = [now, ...(horizon.value ? periods.slice(0, horizon.value * 12) : periods)]
    const lookup = loans.value.map((l) => ({
        balance: l.balance,
        rows: new Map(l.schedule.filter((r) => !r.paid).map((r) => [r.date.slice(0, 7), r])),
    }))
    return dates.map((period) => {
        for (const l of lookup) {
            const row = l.rows.get(period)
            if (row && period > now) l.balance = row.balance
        }
        return { period, current: period === now, balance: lookup.reduce((sum, l) => sum + l.balance, 0) }
    })
})
watch(series, () => (idx.value = null))
const current = computed(() => series.value.findIndex((point) => point.current))
const max = computed(() => Math.max(...series.value.map((n) => n.balance), 1))
const min = computed(() => {
    if (!props.loan) return 0
    const lowest = Math.min(...series.value.map((n) => n.balance))
    return lowest === max.value ? 0 : lowest
})
const x = (i: number) => (i / Math.max(1, series.value.length - 1)) * 1000
const y = (n: number) => 165 - ((n - min.value) / (max.value - min.value)) * 155
const position = (i: number) => ({ left: x(i) / 10 + '%', top: y(series.value[i].balance) / 1.7 + '%' })
const points = computed(() => series.value.map((p, i) => x(i) + ' ' + y(p.balance)))
const line = (coords: string[]) => 'M' + coords.join(' L')
const markers = computed(() =>
    series.value.map((point, i) => ({ point, i })).filter(({ point }) => point.extra || point.draw),
)
const label = (point: Point) =>
    point.current ? 'Vandaag' : point.period.length === 10 ? displayDate(point.period) : month(point.period)
const active = computed(() => (idx.value === null ? null : series.value[idx.value]))
const selected = computed(() => active.value || series.value[Math.max(current.value, 0)])
function move(event: PointerEvent) {
    const bounds = (event.currentTarget as HTMLElement).getBoundingClientRect()
    idx.value = Math.min(
        series.value.length - 1,
        Math.max(0, Math.round(((event.clientX - bounds.left) / bounds.width) * (series.value.length - 1))),
    )
}
function step(amount: number) {
    idx.value = Math.min(
        series.value.length - 1,
        Math.max(0, (idx.value ?? Math.max(current.value, 0)) + amount),
    )
}
</script>
<template>
    <section class="panel block chart" v-if="series.length > 1 || loan">
        <div class="section-title">
            <h2>Verloop restschuld</h2>
            <select v-if="series.length > 1" aria-label="Periode" v-model="horizon">
                <option :value="0">Hele looptijd</option>
                <option :value="1">1 jaar</option>
                <option :value="5">5 jaar</option>
                <option :value="10">10 jaar</option>
            </select>
        </div>
        <div class="legend row wrap" v-if="loan">
            <small v-if="current >= 0"><i />Geregistreerd</small>
            <small v-if="series.at(-1)?.forecast"><i class="dashed" />Prognose</small>
            <small v-if="markers.some(({ point }) => point.extra)"
                ><i class="dot extra" />Extra aflossing</small
            >
            <small v-if="markers.some(({ point }) => point.draw)"><i class="dot draw" />Depotopname</small>
        </div>
        <div
            class="graph"
            v-if="series.length > 1"
            tabindex="0"
            role="slider"
            :aria-label="loan ? 'Restschuld ' + loan.name : 'Prognose van de totale restschuld'"
            :aria-valuemin="0"
            :aria-valuemax="series.length - 1"
            :aria-valuenow="idx ?? Math.max(current, 0)"
            :aria-valuetext="label(selected) + ' · ' + euro(selected.balance)"
            @keydown.left.prevent="step(-1)"
            @keydown.right.prevent="step(1)"
            @keydown.home.prevent="idx = 0"
            @keydown.end.prevent="idx = series.length - 1"
            @keydown.esc="idx = null"
            @blur="idx = null"
            @pointerdown="move"
            @pointermove="move"
            @pointerleave="$event.pointerType !== 'touch' && (idx = null)"
        >
            <svg viewBox="0 0 1000 170" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <linearGradient id="wash" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0" stop-color="#b2deca" stop-opacity="0.72" />
                        <stop offset="1" stop-color="#edf6ef" stop-opacity=".25" />
                    </linearGradient>
                </defs>
                <path
                    v-for="i in [10, 62, 114, 165]"
                    :key="i"
                    :d="'M0 ' + i + 'H1000'"
                    stroke="#dbe4e0"
                    stroke-dasharray="4 4"
                />
                <path :d="line(points) + ' L1000 165 L0 165 Z'" fill="url(#wash)" />
                <path
                    v-if="!loan || current > 0"
                    :d="line(loan ? points.slice(0, current + 1) : points)"
                    stroke="#23785e"
                    stroke-width="3"
                    vector-effect="non-scaling-stroke"
                    fill="none"
                />
                <path
                    v-if="loan && series.at(-1)?.forecast"
                    :d="line(points.slice(Math.max(current, 0)))"
                    stroke="#288268"
                    stroke-width="2.5"
                    stroke-dasharray="6 5"
                    vector-effect="non-scaling-stroke"
                    fill="none"
                />
                <path
                    v-if="loan && current >= 0"
                    :d="'M' + x(current) + ' 0 V165'"
                    stroke="#638d81"
                    vector-effect="non-scaling-stroke"
                    stroke-width="1"
                />
                <path
                    v-if="idx !== null"
                    :d="'M' + x(idx) + ' 0 V165'"
                    stroke="#286653"
                    stroke-dasharray="5 5"
                />
            </svg>
            <span v-if="loan && current >= 0" class="marker now" :style="position(current)">
                <b :class="{ right: x(current) > 800, below: y(series[current].balance) < 70 }">Vandaag</b>
            </span>
            <span v-for="{ point, i } in markers" :key="i" class="marker" :style="position(i)">
                <i v-if="point.extra" class="dot extra" /><i v-if="point.draw" class="dot draw" />
            </span>
            <span
                class="tooltip"
                v-if="active && idx !== null"
                :style="{ left: x(idx) / 10 + '%', transform: 'translateX(-' + x(idx) / 10 + '%)' }"
            >
                {{ label(active) }} · {{ euro(active.balance) }}
                <span v-if="active.extra">Extra afgelost · {{ euro(active.extra) }}</span>
                <span v-if="active.draw">Depotopname · {{ euro(active.draw) }}</span>
            </span>
        </div>
        <div class="spread">
            <small>{{ label(series[0]) }} · {{ euro(series[0].balance, true) }}</small>
            <small v-if="series.length > 1"
                >{{ label(series.at(-1)!) }} · {{ euro(series.at(-1)!.balance, true) }}</small
            >
        </div>
        <small class="note" v-if="loan?.entries.some((entry) => !entry.confirmed)">
            De geregistreerde restschuld bevat ook betalingen die je nog moet controleren.
        </small>
    </section>
</template>
<style scoped>
.graph {
    touch-action: pan-y;
}
.legend {
    margin-bottom: 18px;
}
.legend small,
.marker {
    display: flex;
    align-items: center;
    gap: 6px;
}
.legend i:not(.dot) {
    width: 20px;
    border-top: 3px solid #23785e;
}
.legend i.dashed {
    border-top-style: dashed;
}
.marker {
    position: absolute;
    transform: translate(-50%, -50%);
    pointer-events: none;
    gap: 0;
}
.dot,
.now {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    box-shadow: 0 0 0 1.5px #fff;
}
.now {
    background: var(--green);
}
.now b {
    position: absolute;
    white-space: nowrap;
    color: var(--green);
    font-size: 0.78rem;
    bottom: 12px;
    left: 10px;
}
.now b.below {
    top: 12px;
    bottom: auto;
}
.now b.right {
    right: 10px;
    left: auto;
}
.extra {
    background: #d97136;
}
.draw {
    background: #4077ac;
}
.tooltip {
    width: max-content;
    max-width: 100%;
    white-space: normal;
    font-variant-numeric: tabular-nums;
}
.tooltip span {
    display: block;
}
.spread small:last-child {
    text-align: right;
}
.note {
    margin-top: 12px;
}
</style>

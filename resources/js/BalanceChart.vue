<script setup lang="ts">
import { computed, ref } from 'vue'
import { loans, today, euro, month } from './portal'
const horizon = ref(0),
    idx = ref<number | null>(null)
const series = computed(() => {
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
        return { period, balance: lookup.reduce((sum, l) => sum + l.balance, 0) }
    })
})
const max = computed(() => Math.max(...series.value.map((n) => n.balance), 1))
const x = (i: number) => (i / Math.max(1, series.value.length - 1)) * 1000
const y = (n: number) => 165 - (n / max.value) * 155
const path = computed(() => series.value.map((p, i) => (i ? 'L' : 'M') + x(i) + ' ' + y(p.balance)).join(' '))
function move(event: PointerEvent) {
    const bounds = (event.currentTarget as HTMLElement).getBoundingClientRect()
    idx.value = Math.min(
        series.value.length - 1,
        Math.max(0, Math.round(((event.clientX - bounds.left) / bounds.width) * (series.value.length - 1))),
    )
}
</script>
<template>
    <section class="panel block chart" v-if="series.length > 1">
        <div class="section-title">
            <h2>Verloop restschuld</h2>
            <select aria-label="Periode" v-model="horizon" @change="idx = null">
                <option :value="0">Hele looptijd</option>
                <option :value="5">5 jaar</option>
                <option :value="10">10 jaar</option>
            </select>
        </div>
        <div class="graph" @pointermove="move" @pointerleave="idx = null">
            <svg
                viewBox="0 0 1000 170"
                preserveAspectRatio="none"
                role="img"
                aria-label="Prognose van de totale restschuld"
            >
                <defs>
                    <linearGradient id="wash" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0" stop-color="#b2deca" stop-opacity="0.72" />
                        <stop offset="1" stop-color="#edf6ef" stop-opacity=".25" />
                    </linearGradient>
                </defs>
                <path
                    v-for="i in [10, 62, 114, 165]"
                    :d="'M0 ' + i + 'H1000'"
                    stroke="#dbe4e0"
                    stroke-dasharray="4 4"
                />
                <path :d="path + ' L1000 165 L0 165 Z'" fill="url(#wash)" />
                <path
                    :d="path"
                    stroke="#288268"
                    stroke-width="3"
                    vector-effect="non-scaling-stroke"
                    fill="none"
                />
                <path
                    v-if="idx !== null"
                    :d="'M' + x(idx) + ' 0 V165'"
                    stroke="#286653"
                    stroke-dasharray="5 5"
                />
            </svg>
            <span
                class="tooltip"
                v-if="idx !== null && series[idx]"
                :style="{ left: Math.min(76, Math.max(0, x(idx) / 10 - 10)) + '%' }"
                >{{ month(series[idx].period) }} · {{ euro(series[idx].balance) }}</span
            >
        </div>
        <div class="spread">
            <small>Nu · {{ euro(series[0].balance, true) }}</small
            ><small>{{ month(series.at(-1)!.period) }} · {{ euro(series.at(-1)!.balance, true) }}</small>
        </div>
    </section>
</template>

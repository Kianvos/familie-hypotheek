<script setup lang="ts">
import { computed, ref } from 'vue'
import { loans, today, euro, loanLabel, cents, currentRate, displayDate } from './portal'
import { later, delaySaving } from './calculations'
const depots = computed(() => loans.value.filter((l) => l.depot_available > 0))
const id = ref(depots.value[0]?.id || 0)
const loan = computed(() => depots.value.find((l) => l.id === id.value))
const amount = ref<number>(),
    date = ref(today.value),
    days = ref(1),
    customRate = ref(3.5),
    customBasis = ref(false)
const rate = computed(() =>
    loan.value
        ? loan.value.depot_mode === 'full'
            ? loan.value.depot_rate
            : currentRate(loan.value)
        : cents(customRate.value),
)
const bank = computed(() => loan.value?.combine_first_payment ?? customBasis.value)
const result = computed(() => {
    const l = loan.value
    if (
        !amount.value ||
        amount.value <= 0 ||
        !Number.isInteger(days.value) ||
        days.value < 1 ||
        days.value > 365 ||
        !date.value ||
        date.value < '1900-01-01' ||
        date.value > '2200-01-01' ||
        rate.value < 0 ||
        rate.value > 3000 ||
        (!l && !Number.isFinite(customRate.value))
    )
        return null
    const end = later(date.value, days.value)
    if (
        l &&
        (cents(amount.value) > l.depot_available ||
            date.value < l.start ||
            end.slice(0, 7) > (l.schedule.at(-1)?.period ?? ''))
    )
        return null
    const saving = (to: string) =>
        delaySaving(cents(amount.value!), date.value, to, rate.value, bank.value, l)
    return { end, total: saving(end), day: saving(later(date.value, 1)) }
})
</script>
<template>
    <div class="duo calc">
        <section class="panel block formstack">
            <h2>Factuur later betalen</h2>
            <label
                >Bouwdepot<select v-model="id">
                    <option v-for="l in depots" :value="l.id">{{ loanLabel(l) }}</option>
                    <option :value="0">Zelf invullen</option>
                </select></label
            >
            <small v-if="loan"
                >{{ euro(loan.depot_available) }} beschikbaar · {{ rate / 100 }}%
                {{ loan.depot_mode === 'full' ? 'depotvergoeding' : 'leningrente' }} ·
                {{ bank ? '30/360' : 'kalenderdagen' }}</small
            >
            <template v-else
                ><label
                    >Jaarlijkse rente (%)<input
                        type="number"
                        step=".01"
                        min="0"
                        max="30"
                        v-model="customRate"
                /></label>
                <label class="check"
                    ><input type="checkbox" v-model="customBasis" />Rekenen met 30 dagen per maand
                    (30/360)</label
                ></template
            >
            <label
                >Factuurbedrag (€)<input
                    type="number"
                    min=".01"
                    step=".01"
                    inputmode="decimal"
                    v-model="amount"
            /></label>
            <label>Oorspronkelijke betaaldatum<input type="date" v-model="date" /></label>
            <label>Aantal dagen later<input type="number" min="1" max="365" v-model="days" /></label>
        </section>
        <section class="panel block formstack" aria-live="polite">
            <h2>Bruto rentevoordeel</h2>
            <template v-if="result">
                <h1 class="positive">{{ euro(result.total) }}</h1>
                <small
                    >Bij betaling op {{ displayDate(result.end, true) }} in plaats van
                    {{ displayDate(date, true) }}.</small
                >
                <div class="spread">
                    Eén dag later <b>{{ euro(result.day) }}</b>
                </div>
            </template>
            <p v-else class="muted">
                Vul een geldig bedrag en 1 tot 365 dagen in. Blijf binnen het beschikbare depot en de
                looptijd.
            </p>
            <p class="notice">
                De boekingsdatum van de bank telt. Je ontvangt langer depotvergoeding of betaalt korter rente
                over je opname. Indicatie zonder rente op rente of belasting. Houd rekening met de
                betaaltermijn van je factuur.
            </p>
        </section>
    </div>
</template>

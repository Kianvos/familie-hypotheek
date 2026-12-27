<script setup lang="ts">
import { computed, ref } from 'vue'
import { euro, today, percent } from './portal'
import { maximum, normYear, salary } from './calculations'

const year = ref(normYear(today.value))
const together = ref(false),
    single = ref(true),
    short = ref(false)
const rate = ref(4),
    costs = ref(0),
    value = ref<number>(),
    label = ref(0)
const people = ref([1, 2].map(() => ({ pay: null as number | null, periods: 12, holiday: 8, bonus: 0 })))
const annual = (person: (typeof people.value)[number]) =>
    person.periods === 1
        ? Number(person.pay)
        : salary(Number(person.pay), person.periods, Number(person.holiday), Number(person.bonus))
const active = computed(() => people.value.slice(0, together.value ? 2 : 1))
const income = computed(() => active.value.reduce((sum, p) => sum + annual(p), 0))
const result = computed(() => {
    if (
        !active.value.every(
            (p) =>
                p.pay != null &&
                Number.isFinite(p.pay) &&
                p.pay >= 0 &&
                (p.periods === 1 || (p.holiday >= 0 && p.holiday <= 100 && p.bonus >= 0)),
        ) ||
        !(income.value > 0) ||
        !Number.isFinite(rate.value) ||
        rate.value < 0 ||
        rate.value > 30 ||
        costs.value < 0 ||
        Number(value.value) < 0
    )
        return null
    return maximum(
        year.value,
        income.value,
        rate.value,
        short.value,
        Number(costs.value),
        !together.value && single.value,
        label.value,
        Number(value.value),
    )
})
const money = (n: number) => euro(Math.round(n * 100), true)
</script>
<template>
    <div class="duo calc">
        <section class="panel block formstack">
            <h2>Maximale hypotheek</h2>
            <div class="segments wide">
                <button :class="{ chosen: !together }" @click="together = false">Eén persoon</button>
                <button :class="{ chosen: together }" @click="together = true">Twee personen</button>
            </div>
            <div v-for="(p, i) in active" :key="i" class="formstack">
                <b>{{ together ? 'Persoon ' + (i + 1) : 'Bruto jaarloon berekenen' }}</b>
                <div class="formgrid">
                    <label
                        >Brutoloon (€)<input
                            type="number"
                            inputmode="decimal"
                            min="0"
                            step=".01"
                            placeholder="Bedrag"
                            v-model="p.pay"
                    /></label>
                    <label
                        >Periode<select v-model="p.periods">
                            <option :value="12">Per maand</option>
                            <option :value="13">Per 4 weken</option>
                            <option :value="1">Per jaar (totaal)</option>
                        </select></label
                    >
                </div>
                <template v-if="p.periods !== 1">
                    <div class="formgrid">
                        <label
                            >Vakantiegeld (%)<input
                                type="number"
                                min="0"
                                max="100"
                                step=".01"
                                v-model="p.holiday"
                        /></label>
                        <label
                            >Vaste extra’s (€ per jaar)<input
                                type="number"
                                min="0"
                                step=".01"
                                v-model="p.bonus"
                        /></label>
                    </div>
                    <small>Bijvoorbeeld je vaste dertiende maand. Tel vakantiegeld maar één keer mee.</small>
                </template>
                <div class="spread">
                    Bruto per jaar <b>{{ money(annual(p)) }}</b>
                </div>
            </div>
            <label v-if="!together" class="check"
                ><input type="checkbox" v-model="single" />Extra leenruimte voor alleenstaanden</label
            >
            <div class="formgrid">
                <label
                    >Hypotheekrente (%)<input type="number" min="0" max="30" step=".001" v-model="rate"
                /></label>
                <label
                    >Leennormen<select v-model="year">
                        <option :value="2026">2026</option>
                        <option :value="2027">2027</option>
                    </select></label
                >
            </div>
            <label class="check"
                ><input type="checkbox" v-model="short" />Rente korter dan 10 jaar vast</label
            >
            <label
                >Andere verplichtingen (€ per maand)<input type="number" min="0" step=".01" v-model="costs"
            /></label>
            <small>Gebruik de toetslast van bijvoorbeeld een studieschuld, lease of krediet.</small>
            <div class="formgrid">
                <label
                    >Woningwaarde (€)<input type="number" min="1" v-model="value" placeholder="Optioneel"
                /></label>
                <label
                    >Energielabel<select v-model="label">
                        <option :value="0">Onbekend / E–G</option>
                        <option :value="5000">C of D</option>
                        <option :value="10000">A of B</option>
                        <option :value="20000">A+ of A++</option>
                        <option :value="25000">A+++</option>
                        <option :value="30000">A++++</option>
                        <option :value="40000">A++++ met 10 jaar prestatiegarantie</option>
                    </select></label
                >
            </div>
        </section>
        <section class="panel block formstack" aria-live="polite">
            <h2>Indicatie maximale hypotheek</h2>
            <template v-if="result">
                <h1 class="positive">{{ money(result.amount) }}</h1>
                <small>{{
                    value
                        ? result.amount < result.limit
                            ? 'Begrensd op de woningwaarde.'
                            : 'Op basis van inkomen en woningwaarde.'
                        : 'Op basis van inkomen. Vul de woningwaarde in om ook die grens mee te nemen.'
                }}</small>
                <div class="facts">
                    <div>
                        <small>Bruto jaarinkomen</small><b>{{ money(income) }}</b>
                    </div>
                    <div>
                        <small>Maximum op inkomen</small><b>{{ money(result.limit) }}</b>
                    </div>
                    <div>
                        <small>Toetsrente</small><b>{{ result.testRate.toLocaleString('nl-NL') }}%</b>
                    </div>
                    <div>
                        <small>Woonquote</small><b>{{ percent(result.share) }}</b>
                    </div>
                    <div v-if="result.allowance && result.budget">
                        <small>Incl. alleenstaandenruimte</small><b>{{ money(result.allowance) }}</b>
                    </div>
                    <div v-if="label && result.budget">
                        <small>Incl. energielabel</small><b>{{ money(label) }}</b>
                    </div>
                </div>
                <div class="spread wrap">
                    Bruto per maand <b>{{ euro(Math.round(result.payment * 100)) }}</b>
                </div>
            </template>
            <p v-else class="muted">Vul het brutoloon per persoon in en controleer de bedragen.</p>
            <p class="notice">
                Schatting voor 30 jaar annuïtair met aftrekbare rente, vóór de AOW-leeftijd. Beide inkomens
                tellen volledig mee. De geldverstrekker toetst je inkomen, schulden en eventuele extra
                leenruimte.
            </p>
            <small
                >Bij kort vast rekenen we met minimaal 5% (Q4 2026 en Q1 2027). Controleer de actuele
                <a class="link" href="https://www.afm.nl/toetsrente" target="_blank" rel="noopener"
                    >toetsrente</a
                >
                en
                <a
                    class="link"
                    :href="
                        'https://zoek.officielebekendmakingen.nl/stcrt-' +
                        (year === 2026 ? '2025-36471' : '2026-38415') +
                        '.html'
                    "
                    target="_blank"
                    rel="noopener"
                    >leennormen {{ year }}</a
                >.
            </small>
        </section>
    </div>
</template>

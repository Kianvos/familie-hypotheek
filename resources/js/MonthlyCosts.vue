<script setup lang="ts">
import { computed, ref } from 'vue'
import { loans, loanLabel, euro, month, today, role, go } from './portal'
import { monthlyPart, taxBenefit, tax, normYear } from './calculations'
const period = today.value.slice(0, 7)
const year = normYear(today.value)
const woz = ref<number>(),
    bracket = ref(tax[year].low),
    gifts = ref(true)
const excluded = ref<number[]>([])
const parts = computed(() =>
    loans.value.filter(
        (l) =>
            l.role === 'borrower' &&
            l.start <= today.value &&
            l.schedule.some((r) => r.date.startsWith(period)) &&
            (l.balance || l.depot_available || l.schedule.some((r) => r.date.startsWith(period) && r.amount)),
    ),
)
const hasDepot = computed(() =>
    parts.value.some(
        (l) => l.depot_total && (l.depot_available || l.depot_held || monthlyPart(l, period, false).credit),
    ),
)
const hasGifts = computed(() =>
    parts.value.some((l) => l.gift_mode !== 'none' || monthlyPart(l, period, false).gift),
)
function scenario(after: boolean) {
    let gross = 0,
        credit = 0,
        gift = 0,
        interest = 0
    const rows = parts.value.map((l) => {
        const p = monthlyPart(l, period, after)
        gross += p.gross
        credit += p.credit
        if (gifts.value) gift += p.gift
        if (!excluded.value.includes(l.id)) interest += Math.max(0, p.interest - p.credit)
        return { name: loanLabel(l), payment: p.payment }
    })
    const benefit = taxBenefit(year, interest, Math.max(0, Number(woz.value) || 0), bracket.value)
    return { after, rows, gross, credit, gift, benefit, net: gross - credit - gift - benefit }
}
const totals = computed(() => (hasDepot.value ? [scenario(false), scenario(true)] : [scenario(false)]))
const difference = computed(() => totals.value[1]?.net - totals.value[0].net)
</script>
<template>
    <div v-if="parts.length" class="stack">
        <section class="panel block formstack">
            <h2>Netto maandlasten</h2>
            <div class="formgrid">
                <label
                    >Belastingtarief {{ year
                    }}<select v-model="bracket">
                        <option v-for="r in [tax[year].low, tax[year].high, 49.5]" :value="r">
                            {{ r.toLocaleString('nl-NL') }}%
                        </option>
                        <option :value="0">Zonder belastingeffect</option>
                    </select></label
                >
                <label v-if="bracket"
                    >WOZ-waarde (€)<input type="number" min="0" v-model="woz" placeholder="Optioneel"
                /></label>
            </div>
            <small v-if="bracket"
                >Vul de WOZ-waarde in om het eigenwoningforfait mee te nemen. Laat leeg als dit nog niet
                geldt.</small
            >
            <details v-if="bracket">
                <summary>Welke rente is aftrekbaar?</summary>
                <div class="formstack section-gap">
                    <label class="check" v-for="l in parts"
                        ><input
                            type="checkbox"
                            :checked="!excluded.includes(l.id)"
                            @change="
                                excluded = excluded.includes(l.id)
                                    ? excluded.filter((i) => i !== l.id)
                                    : [...excluded, l.id]
                            "
                        />{{ loanLabel(l) }}</label
                    >
                </div>
            </details>
            <label v-if="hasGifts" class="check"
                ><input type="checkbox" v-model="gifts" />Afgesproken terugschenkingen meetellen</label
            >
        </section>
        <div :class="{ 'duo calc': hasDepot }" aria-live="polite">
            <section class="panel block formstack" v-for="t in totals" :key="Number(t.after)">
                <h2>{{ t.after ? 'Na het bouwdepot' : 'Nu · ' + month(period) }}</h2>
                <h1 class="positive">{{ euro(t.net) }}</h1>
                <small v-if="t.after"
                    >{{ euro(Math.abs(difference)) }} {{ difference < 0 ? 'minder' : 'meer' }} per
                    maand</small
                >
                <small v-else>Netto per maand voor alle leningdelen</small>
                <div class="spread">
                    Brutotermijnen <b>{{ euro(t.gross) }}</b>
                </div>
                <div class="spread" v-if="hasDepot">
                    Depotvergoeding <b>{{ euro(-t.credit) }}</b>
                </div>
                <div class="spread">
                    Maandbetalingen <b>{{ euro(t.gross - t.credit) }}</b>
                </div>
                <div class="spread" v-if="bracket">
                    Belastingeffect <b>{{ euro(-t.benefit) }}</b>
                </div>
                <div class="spread" v-if="hasGifts && gifts">
                    Terugschenkingen <b>{{ euro(-t.gift) }}</b>
                </div>
                <details>
                    <summary>Betalingen per leningdeel</summary>
                    <div class="spread wrap section-gap" v-for="row in t.rows">
                        {{ row.name }} <b>{{ euro(row.payment) }}</b>
                    </div>
                </details>
            </section>
        </div>
        <p class="notice">
            Indicatie op basis van de geplande betaaldata in {{ month(period) }}.
            <template v-if="hasDepot"
                >Voor straks rekenen we met volledige opname, dezelfde rente en resterende looptijd, zonder
                depotvergoeding.
            </template>
            <template v-if="bracket"
                >De schatting gebruikt één tarief voor alle aftrekbare rente na vergoeding, met maximaal
                {{ tax[year].high.toLocaleString('nl-NL') }}% renteaftrek. Exclusief heffingskortingen,
                schijfwisselingen en bijzondere depotregels. Zie de
                <a
                    class="link"
                    href="https://www.belastingdienst.nl/wps/wcm/connect/nl/koopwoning/content/hoe-werkt-eigenwoningforfait"
                    target="_blank"
                    rel="noopener"
                    >Belastingdienst</a
                >.</template
            >
        </p>
    </div>
    <section v-else class="panel block formstack">
        <h2>Netto maandlasten</h2>
        <p>
            {{
                role === 'lender'
                    ? 'Kies de rol van leningnemer om je eigen maandlasten te bekijken.'
                    : 'Je hebt deze maand geen actieve leningdelen met een termijn.'
            }}
        </p>
        <button class="link" @click="go(role === 'lender' ? 'instellingen' : 'hypotheken')">
            {{ role === 'lender' ? 'Instellingen' : 'Hypotheken bekijken' }}
        </button>
    </section>
</template>

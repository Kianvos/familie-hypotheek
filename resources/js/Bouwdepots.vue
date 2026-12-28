<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
    Hammer,
    ChevronRight,
    Settings2,
    Plus,
    LockKeyhole,
    House,
    Landmark,
    ArrowLeft,
    Download,
} from 'lucide-vue-next'
import {
    apiUrl,
    loans,
    loanFilter,
    loanLabel,
    role,
    openModal,
    go,
    otherParty,
    today,
    euro,
    displayDate,
    month,
    rate,
    type Loan,
} from './portal'
import YearControl from './YearControl.vue'
const depots = computed(() => loans.value.filter((l) => l.depot_total))
const available = computed(() => loans.value.filter((l) => l.owner && !l.depot_total))
const loan = computed(() => depots.value.find((l) => l.id === loanFilter.value))
const draws = computed(() => loan.value?.entries.filter((e) => e.kind === 'draw') || [])
const remaining = computed(() => {
    let balance = loan.value?.depot_available || 0
    return draws.value.map((e) => {
        const left = balance
        balance += e.amount
        return { e, left }
    })
})
const progressWidth = (l: Loan) => ({ width: (l.depot_used * 100) / l.depot_total + '%' })
const year = ref('')
const years = computed(() =>
    [
        ...new Set([
            ...(loan.value?.schedule || []).map((r) => r.period.slice(0, 4)),
            ...(loan.value?.entries || []).filter((e) => e.kind === 'payment').map((e) => e.date.slice(0, 4)),
        ]),
    ].sort(),
)
watch(
    [() => loan.value?.id, years],
    ([id, options], [oldId]) => {
        if (oldId === id && options.includes(year.value)) return
        year.value = options.find((y) => y >= today.value.slice(0, 4)) || options.at(-1) || ''
    },
    { immediate: true },
)
const payments = computed(() => loan.value?.entries.filter((e) => e.kind === 'payment') || [])
const confirmed = computed(() => payments.value.filter((e) => e.confirmed && e.date.startsWith(year.value)))
const paid = computed(() => confirmed.value.reduce((sum, e) => sum + e.interest, 0))
const credit = computed(() => confirmed.value.reduce((sum, e) => sum + e.depot_credit, 0))
const months = computed(() => {
    const map = new Map(payments.value.map((e) => [e.period, e]))
    return (
        loan.value?.schedule
            .filter((r) => r.period.startsWith(year.value))
            .map((r) => ({ r, p: map.get(r.period) })) || []
    )
})
const full = computed(() => loan.value?.depot_mode === 'full')
</script>
<template>
    <div class="stack" v-if="!loan">
        <div class="spread wrap">
            <h2>Per leningdeel</h2>
            <button class="primary" @click="openModal('new')"><Plus />Leningdeel toevoegen</button>
        </div>
        <div v-if="!depots.length" class="panel empty">
            <Hammer />
            <h2>Je eerste bouwdepot</h2>
            <p>
                Kies een bestaand leningdeel of voeg een nieuw
                {{ role === 'lender' ? 'familiedeel' : 'bank- of familiedeel' }} toe. Je kunt voor elk deel
                apart opnames en rente bijhouden.
            </p>
        </div>
        <div
            v-for="kind in ['family', 'bank'].filter((k) => depots.some((d) => d.kind === k))"
            class="stack group"
        >
            <div class="spread wrap">
                <h3>{{ kind === 'family' ? 'Familiehypotheken' : 'Bankhypotheken' }}</h3>
                <small class="row" v-if="kind === 'bank'"
                    ><LockKeyhole :size="15" />Alleen jij en je partner</small
                >
            </div>
            <div class="cards">
                <section class="panel block" v-for="d in depots.filter((d) => d.kind === kind)" :key="d.id">
                    <button class="row heading" @click="go('bouwdepots', d.id)">
                        <span class="icon-box" :class="kind === 'family' ? 'green' : 'blue'"
                            ><House v-if="kind === 'family'" /><Landmark v-else
                        /></span>
                        <span class="grow"
                            ><b>{{ loanLabel(d) }}</b
                            ><small>{{ otherParty(d) }}</small></span
                        ><ChevronRight class="chev" :size="18" />
                    </button>
                    <small>Depotsaldo</small>
                    <h2 class="money">{{ euro(d.depot_remaining) }}</h2>
                    <small v-if="d.depot_held"
                        >Inclusief {{ euro(d.depot_held) }} nog te verrekenen rente</small
                    >
                    <div class="progress"><div :style="progressWidth(d)"></div></div>
                    <small class="progress-text"
                        >{{ euro(d.depot_used) }} van {{ euro(d.depot_total) }} opgenomen</small
                    >
                    <div class="spread wrap">
                        <button class="link" @click="go('bouwdepots', d.id)">Opnames en rente</button>
                        <button
                            class="secondary"
                            v-if="d.depot_available && d.start <= today"
                            @click="openModal('draw', d.id)"
                        >
                            <Plus />Opname
                        </button>
                    </div>
                </section>
            </div>
        </div>
        <section class="panel block" v-if="available.length">
            <h2>Bouwdepot instellen</h2>
            <p>Kies voor welk leningdeel je een bouwdepot wilt bijhouden.</p>
            <button v-for="l in available" class="listrow row heading" @click="openModal('depot', l.id)">
                <span class="icon-box small" :class="l.kind === 'bank' ? 'blue' : 'green'"
                    ><Landmark v-if="l.kind === 'bank'" /><House v-else
                /></span>
                <span class="grow"
                    ><b>{{ loanLabel(l) }}</b
                    ><small>{{ otherParty(l) }}</small></span
                >
                <span class="link"><Plus :size="16" />Instellen</span>
            </button>
        </section>
    </div>
    <div class="stack" v-else>
        <div class="spread wrap">
            <button class="link" @click="go('bouwdepots')"><ArrowLeft :size="17" />Alle bouwdepots</button>
            <div class="actions wrap">
                <button class="secondary" v-if="loan.owner" @click="openModal('depot', loan.id)">
                    <Settings2 />Instellingen
                </button>
                <button
                    class="primary"
                    v-if="loan.depot_available && loan.start <= today"
                    @click="openModal('draw', loan.id)"
                >
                    <Plus />Opname toevoegen
                </button>
            </div>
        </div>
        <section class="panel block">
            <div class="spread wrap">
                <div class="row grow">
                    <span class="icon-box" :class="loan.kind === 'bank' ? 'blue' : 'green'"
                        ><Landmark v-if="loan.kind === 'bank'" /><House v-else
                    /></span>
                    <div class="grow">
                        <h2>{{ loanLabel(loan) }}</h2>
                        <small
                            >{{ loan.kind === 'bank' ? 'Bankhypotheek' : 'Familiehypotheek' }} ·
                            {{ otherParty(loan) }}</small
                        >
                    </div>
                </div>
                <button class="link" @click="go('hypotheken', loan.id)">
                    Lening bekijken <ChevronRight :size="16" />
                </button>
            </div>
            <div class="facts three">
                <div>
                    <small>Beginsaldo depot</small>
                    <h2>{{ euro(loan.depot_total) }}</h2>
                </div>
                <div>
                    <small>Opgenomen</small>
                    <h2>{{ euro(loan.depot_used) }}</h2>
                </div>
                <div>
                    <small>Depotsaldo</small>
                    <h2 class="positive">{{ euro(loan.depot_remaining) }}</h2>
                </div>
            </div>
            <div class="progress"><div :style="progressWidth(loan)"></div></div>
            <p v-if="loan.depot_settlement === 'next'" class="notice">
                Het saldo bestaat uit {{ euro(loan.depot_available) }} voor opnames en
                <b>{{ euro(loan.depot_held) }} bijgeschreven rente</b>. Deze rente telt mee tot de betaling
                waarmee ze wordt verrekend.
            </p>
            <p class="foot muted">
                {{
                    full
                        ? 'Rente over de hele lening · ' +
                          rate(loan.depot_rate) +
                          ' vergoeding per jaar over het resterende depot.'
                        : 'Rente over het opgenomen bedrag vanaf de opnamedatum.'
                }}
            </p>
        </section>
        <section class="panel block">
            <h2>Opnames</h2>
            <p class="muted foot" v-if="!remaining.length">
                Er zijn nog geen opnames. Voeg een betaling uit dit depot toe met de datum en het
                factuurnummer.
            </p>
            <button
                class="row listrow line"
                v-for="{ e, left } in remaining"
                :key="e.id"
                @click="openModal('entry', loan.id, e.id)"
            >
                <span class="icon-box small peach"><Hammer /></span>
                <div class="grow">
                    <b>{{ e.note || 'Opname bouwdepot' }}</b
                    ><small>{{ displayDate(e.date, true) }}</small>
                </div>
                <div class="right">
                    <strong>− {{ euro(e.amount) }}</strong
                    ><small>Voor opnames {{ euro(left) }}</small>
                </div>
                <ChevronRight :size="16" class="chev" />
            </button>
        </section>
        <section class="panel block">
            <div class="spread wrap">
                <h2>Rente per maand</h2>
                <YearControl v-if="years.length" v-model="year" :years="years" />
            </div>
            <div class="facts three">
                <div>
                    <small>{{ role === 'lender' ? 'Ontvangen' : 'Betaalde' }} rente in {{ year }}</small>
                    <h2>{{ euro(paid) }}</h2>
                </div>
                <div v-if="full">
                    <small>Verrekend in {{ year }}</small>
                    <h2>{{ euro(credit) }}</h2>
                </div>
                <div v-if="full">
                    <small>Rente na vergoeding</small>
                    <h2>{{ euro(paid - credit) }}</h2>
                </div>
            </div>
            <p class="muted foot">
                De jaartotalen volgen de betaaldatum van bevestigde betalingen. De regels hieronder volgen de
                termijnmaand. Een betaling in januari voor december telt dus mee in het nieuwe jaar.
            </p>
            <div class="table-wrap interest-table">
                <table>
                    <thead>
                        <tr>
                            <th>Termijn</th>
                            <th>Eindsaldo depot</th>
                            <th>Berekende rente</th>
                            <th v-if="loan.depot_settlement === 'next'">Bijschrijving</th>
                            <th v-if="full">Te verrekenen</th>
                            <th>{{ role === 'lender' ? 'Ontvangen' : 'Betaalde' }} rente</th>
                            <th v-if="full">Verrekend</th>
                            <th v-if="full">Maandbedrag</th>
                            <th>Betaald op</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="{ r, p } in months" :key="r.period">
                            <td>{{ month(r.period).split(' ')[0] }}</td>
                            <td data-label="Eindsaldo depot">{{ euro(r.depot_balance) }}</td>
                            <td data-label="Berekende rente">{{ euro(r.calculated_interest) }}</td>
                            <td v-if="loan.depot_settlement === 'next'" data-label="Bijschrijving">
                                {{ euro(r.depot_earned) }}
                            </td>
                            <td data-label="Te verrekenen" v-if="full">
                                {{ euro(r.calculated_credit) }}
                            </td>
                            <td :data-label="role === 'lender' ? 'Ontvangen rente' : 'Betaalde rente'">
                                {{ p?.confirmed ? euro(p.interest) : '—' }}
                            </td>
                            <td data-label="Verrekend" v-if="full">
                                {{ p?.confirmed ? euro(p.depot_credit) : '—' }}
                            </td>
                            <td data-label="Maandbedrag" v-if="full">
                                <b>{{ euro(r.net_amount) }}</b>
                            </td>
                            <td data-label="Betaald op">
                                <button v-if="p" class="link" @click="openModal('entry', loan.id, p.id)">
                                    {{ p.confirmed ? displayDate(p.date) : 'Controleren' }}
                                </button>
                                <button
                                    v-else-if="r.amount && r.period <= today.slice(0, 7)"
                                    class="link"
                                    @click="openModal('payment', loan.id, 0, r.period)"
                                >
                                    Invoeren
                                </button>
                                <span v-else>{{ r.amount ? 'Gepland' : '—' }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="muted foot">
                <template v-if="loan.combine_first_payment">
                    De rente over de startmaand telt mee bij de eerste volledige termijn. Voor de startmaand
                    tellen de werkelijke dagen, daarna rekenen we met 30 dagen per maand en 360 dagen per
                    jaar.
                </template>
                <template v-else>
                    De schatting gebruikt de jaarrente gedeeld door twaalf en weegt het saldo per kalenderdag.
                </template>
                <template v-if="full"
                    >Het maandbedrag is de aflossing plus rente, verminderd met de depotvergoeding.</template
                >
                Controleer het bedrag en de eventuele vergoeding met je afschrift.
            </p>
            <div class="spread wrap section-gap">
                <button class="link" @click="go('betalingen', loan.id)">
                    Naar maandbetalingen <ChevronRight :size="16" />
                </button>
                <a
                    v-if="year && year <= today.slice(0, 4)"
                    class="link"
                    :href="apiUrl('loans/' + loan.id + '/documents/depot?year=' + year)"
                    download
                    ><Download :size="16" />Bouwdepotoverzicht {{ year }}</a
                >
            </div>
        </section>
    </div>
</template>
<style scoped>
.group {
    gap: 14px;
}
h3 {
    margin: 0;
    font-size: 1.04rem;
    letter-spacing: -0.02em;
    color: #51665e;
}
.cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(345px, 100%), 1fr));
    gap: var(--gap);
}
.cards .heading {
    margin-bottom: 25px;
    font-size: 1.08rem;
}
.heading,
.line {
    width: 100%;
}
.heading:hover b,
.line:hover b {
    color: var(--accent);
}
.money {
    font-size: 1.8rem;
    letter-spacing: -0.04em;
    margin: 4px 0 14px;
}
.progress-text {
    margin: 10px 0 25px;
}
.right {
    text-align: right;
}
.line {
    padding-block: 15px;
}
.table-wrap {
    margin-top: 20px;
}
td:first-child:first-letter {
    text-transform: uppercase;
}
td .link {
    font-size: 0.87rem;
}
@media (max-width: 720px) {
    .interest-table table,
    .interest-table tbody,
    .interest-table tr {
        display: block;
    }
    .interest-table thead {
        display: none;
    }
    .interest-table tr {
        border-top: 1px solid var(--line);
        padding: 10px 0;
    }
    .interest-table td {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 4px 0;
        border: none;
        font-size: 0.88rem;
    }
    .interest-table td:first-child {
        font-size: 1rem;
        font-weight: 650;
        color: var(--ink);
        margin-bottom: 3px;
    }
    .interest-table td[data-label]::before {
        content: attr(data-label);
        color: var(--muted);
    }
}
@media (max-width: 550px) {
    .line {
        gap: 8px;
        font-size: 0.92rem;
    }
    .line small {
        font-size: 0.78rem;
    }
    .line .icon-box {
        display: none;
    }
    .spread > .grow {
        flex-basis: 100%;
    }
}
</style>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { House, Landmark, Link2, ChevronRight, LockKeyhole, Settings2, Users, Plus } from 'lucide-vue-next'
import {
    detail as loan,
    loans,
    loanLabel,
    role,
    methods,
    currentRate,
    rate,
    otherParty,
    euro,
    displayDate,
    month,
    today,
    go,
    openModal,
    names,
    next,
    giftModes,
} from './portal'
import MonthStatus from './MonthStatus.vue'
import BalanceChart from './BalanceChart.vue'
const years = computed(() => [...new Set(loan.value?.schedule.map((r) => r.period.slice(0, 4)))])
const year = ref(years.value.includes(today.value.slice(0, 4)) ? today.value.slice(0, 4) : years.value[0])
</script>
<template>
    <div v-if="!loan" class="stack">
        <div class="spread wrap">
            <h2>{{ role === 'borrower' ? 'Mijn leningen' : 'Uitgeleend aan familie' }}</h2>
            <button class="link" @click="openModal('join')"><Link2 :size="17" />Uitnodiging invoeren</button>
        </div>
        <template v-for="kind in ['family', 'bank']">
            <section v-if="loans.some((l) => l.kind === kind)" class="panel block">
                <div class="section-title">
                    <h2>{{ kind === 'family' ? 'Familiehypotheken' : 'Bankhypotheken' }}</h2>
                    <small v-if="kind === 'bank'" class="row"
                        ><LockKeyhole :size="15" />Alleen leningnemers</small
                    >
                </div>
                <button
                    v-for="l in loans.filter((x) => x.kind === kind)"
                    class="loanline listrow"
                    @click="go('hypotheken', l.id)"
                >
                    <div class="row">
                        <span class="icon-box" :class="kind === 'family' ? 'green' : 'blue'"
                            ><House v-if="kind === 'family'" /><Landmark v-else
                        /></span>
                        <div class="grow">
                            <b>{{ loanLabel(l) }}</b
                            ><small>{{ otherParty(l) }}</small>
                        </div>
                        <span class="desktop-only">{{ methods[l.method] }} · {{ rate(currentRate(l)) }}</span>
                        <strong>{{ euro(l.balance) }}</strong
                        ><ChevronRight :size="18" class="chev" />
                    </div>
                </button>
            </section>
        </template>
        <BalanceChart />
    </div>
    <div v-else class="stack">
        <div class="spread wrap">
            <button class="link" @click="go('hypotheken')">Alle hypotheken</button>
            <div class="actions wrap">
                <button class="secondary" v-if="loan.owner" @click="openModal('share', loan.id)">
                    <Users />Toegang
                </button>
                <button class="secondary" v-if="loan.owner" @click="openModal('edit', loan.id)">
                    <Settings2 />Afspraken bewerken
                </button>
            </div>
        </div>
        <section class="panel block">
            <div class="section-title">
                <h2>{{ loan.kind === 'bank' ? 'Bankhypotheek' : 'Familiehypotheek' }}</h2>
                <span class="status">{{
                    loan.automatic ? 'Automatische registratie' : 'Handmatige registratie'
                }}</span>
            </div>
            <div v-if="loan.kind === 'bank'" class="notice row">
                <LockKeyhole :size="17" />Alleen de leningnemer en de gekoppelde partner zien dit bankdeel.
            </div>
            <div class="facts three">
                <div>
                    <small>Restschuld</small>
                    <h2>{{ euro(loan.balance) }}</h2>
                </div>
                <div>
                    <small>Hoofdsom</small>
                    <h2>{{ euro(loan.principal) }}</h2>
                </div>
                <div>
                    <small>Volgende termijn</small>
                    <h2>{{ euro(next(loan)?.net_amount || 0) }}</h2>
                </div>
                <div><small>Leningnemers</small>{{ names(loan, 'borrower') }}</div>
                <div><small>Geldverstrekker</small>{{ names(loan, 'lender') }}</div>
                <div>
                    <small>Aflosvorm en rente</small>{{ methods[loan.method] }} ·
                    {{ rate(currentRate(loan)) }}
                </div>
                <div><small>Startdatum</small>{{ displayDate(loan.start) }}</div>
                <div>
                    <small>Laatste termijn</small
                    >{{ loan.schedule.length ? displayDate(loan.schedule.at(-1)!.date) : 'Geen termijn' }}
                </div>
                <div>
                    <small>Betaaldag</small>Dag {{ loan.day }} ·
                    {{ loan.arrears ? 'vorige maand' : 'dezelfde maand' }}
                </div>
                <div v-if="loan.kind === 'family'">
                    <small>Terugschenken</small>{{ giftModes[loan.gift_mode] }}
                </div>
                <div v-if="loan.address"><small>Woning</small>{{ loan.address }}</div>
                <div v-if="loan.reference"><small>Leningnummer</small>{{ loan.reference }}</div>
                <div v-if="loan.depot_total">
                    <small>Saldo bouwdepot</small>{{ euro(loan.depot_remaining) }}
                </div>
            </div>
            <p v-if="loan.terms" class="notice">{{ loan.terms }}</p>
            <div class="actions wrap section-gap">
                <button class="link" @click="openModal('extra', loan.id)">
                    <Plus :size="17" />Extra aflossing
                </button>
                <button class="link" v-if="loan.depot_total" @click="go('bouwdepots', loan.id)">
                    Bouwdepot beheren
                </button>
                <button class="link" v-else-if="loan.owner" @click="openModal('depot', loan.id)">
                    Bouwdepot instellen
                </button>
                <button class="link" @click="openModal('changes', loan.id)">
                    Rente of looptijd wijzigen
                </button>
                <button class="link" @click="go('betalingen', loan.id)">Betalingen</button>
                <button class="link" @click="go('documenten', loan.id)">Documenten</button>
            </div>
        </section>
        <BalanceChart :loan="loan" />
        <section class="panel block">
            <div class="section-title">
                <h2>Aflossingsschema</h2>
                <select v-model="year" aria-label="Jaar">
                    <option v-for="y in years">{{ y }}</option>
                </select>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Termijn</th>
                            <th>Vervaldag</th>
                            <th>Rente</th>
                            <th>Aflossing</th>
                            <th v-if="loan.depot_mode === 'full'">Depotvergoeding</th>
                            <th>Maandbedrag</th>
                            <th>Restschuld</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in loan.schedule.filter((r) => r.period.startsWith(year))">
                            <td>{{ month(r.period) }}</td>
                            <td>{{ r.carried_interest === null ? displayDate(r.date) : '—' }}</td>
                            <td>{{ euro(r.interest) }}</td>
                            <td>{{ euro(r.amount - r.interest) }}</td>
                            <td v-if="loan.depot_mode === 'full'">{{ euro(r.depot_credit) }}</td>
                            <td>{{ euro(r.net_amount) }}</td>
                            <td>{{ euro(r.balance) }}</td>
                            <td><MonthStatus :row="r" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="muted foot">
                <template v-if="loan.combine_first_payment">
                    De rente over de startmaand valt onder de eerste volledige termijn. Daarna rekenen we met
                    30 dagen per maand en 360 dagen per jaar.
                </template>
                <template v-if="loan.depot_total"
                    >Opnames en extra aflossingen tellen mee vanaf de boekingsdatum.
                    <template v-if="loan.depot_mode === 'full'"
                        >De depotvergoeding is al van het maandbedrag afgetrokken.</template
                    ></template
                >
                <template v-else
                    ><template v-if="!loan.combine_first_payment"
                        >De prognose rekent met volledige maanden. </template
                    >Extra aflossingen werken door vanaf de volgende rentemaand.</template
                >
                Geregistreerde termijnen tonen de ingevoerde bedragen.
            </p>
        </section>
        <button class="link red" v-if="loan.owner" @click="openModal('delete', loan.id)">
            Hypotheek verwijderen
        </button>
    </div>
</template>

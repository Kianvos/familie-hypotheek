<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ChevronDown, Plus, Settings2, Landmark, House, ArrowUpRight } from 'lucide-vue-next'
import {
    loans,
    loanFilter,
    loanLabel,
    today,
    month,
    displayDate,
    euro,
    openModal,
    go,
    pendingCount,
    otherParty,
} from './portal'
import MonthStatus from './MonthStatus.vue'
import YearControl from './YearControl.vue'
const loan = computed(() => loans.value.find((l) => l.id === loanFilter.value) || loans.value[0])
const year = ref(''),
    expanded = ref('')
const years = computed(() => [...new Set(loan.value?.schedule.map((r) => r.period.slice(0, 4)))])
const family = computed(() => loan.value?.kind === 'family')
const rows = computed(() => loan.value?.schedule.filter((r) => r.period.startsWith(year.value)))
const entries = computed(() => new Map(loan.value?.entries.map((e) => [e.id, e])))
const activeYear = today.value.slice(0, 4)
watch(
    [() => loan.value?.id, years],
    ([id, options], [oldId]) => {
        if (oldId === id && options.includes(year.value)) return
        year.value = options.find((y) => y >= activeYear) || options.at(-1) || ''
        expanded.value = ''
    },
    { immediate: true },
)
watch(year, () => (expanded.value = ''))
</script>
<template>
    <section class="panel block" v-if="loan">
        <div class="spread wrap">
            <div class="row grow">
                <span class="icon-box" :class="family ? 'green' : 'blue'"
                    ><House v-if="family" /><Landmark v-else
                /></span>
                <div class="grow">
                    <select
                        aria-label="Leningdeel"
                        class="loan-name"
                        v-if="loans.length > 1"
                        :value="loan.id"
                        @change="go('betalingen', Number(($event.target as HTMLSelectElement).value))"
                    >
                        <option v-for="l in loans" :value="l.id">{{ loanLabel(l) }}</option>
                    </select>
                    <h2 v-else>{{ loan.name }}</h2>
                    <small
                        >{{ otherParty(loan) }} ·
                        {{ loan.automatic ? 'Automatische registratie' : 'Handmatige registratie' }}</small
                    >
                </div>
            </div>
            <YearControl v-if="years.length" v-model="year" :years="years" />
        </div>
        <p class="notice spread wrap" v-if="pendingCount(loan)">
            <span
                >{{ pendingCount(loan) }} automatische
                {{ pendingCount(loan) === 1 ? 'betaling' : 'betalingen' }} te controleren</span
            >
            <button class="link" @click="openModal('confirm', loan.id)">Controleren</button>
        </p>
        <div class="ledger" :class="{ bank: !family }">
            <div class="line heading">
                <span>Maand</span><span>Vervaldag</span><span>Termijn</span
                ><span v-if="family">Geschonken</span><span>Status</span>
            </div>
            <div
                class="period"
                v-for="r in rows"
                :key="r.period"
                :class="{ expanded: expanded === r.period }"
            >
                <button
                    class="line"
                    :aria-expanded="expanded === r.period"
                    @click="expanded = expanded === r.period ? '' : r.period"
                >
                    <b class="month">{{ month(r.period).split(' ')[0] }}</b>
                    <span v-if="r.carried_interest !== null" class="due">Geen vervaldag</span>
                    <span v-else class="due"><span>Vervalt op </span>{{ displayDate(r.date) }}</span>
                    <strong class="amount">{{ euro(r.net_amount) }}</strong>
                    <span v-if="family" class="given">{{ r.gifted ? euro(r.gifted) : '—' }}</span>
                    <MonthStatus :row="r" />
                    <ChevronDown class="toggle" :size="17" />
                </button>
                <div v-if="expanded === r.period" class="expanded-row">
                    <p v-if="r.carried_interest !== null" class="muted">
                        De rente van {{ euro(r.carried_interest) }} over de startmaand valt onder de eerste
                        volledige termijn.
                    </p>
                    <p v-else-if="loan.combine_first_payment && r === loan.schedule[1]" class="muted">
                        De berekende rente is inclusief {{ euro(loan.schedule[0].carried_interest!) }} over
                        {{ month(loan.start) }}.
                    </p>
                    <div class="facts three">
                        <div><small>Rente</small>{{ euro(r.interest) }}</div>
                        <div><small>Aflossing</small>{{ euro(r.amount - r.interest) }}</div>
                        <div v-if="r.payment_id">
                            <small>{{
                                r.payment_status === 'paid' ? 'Betaald op' : 'Geregistreerd op'
                            }}</small
                            >{{ displayDate(entries.get(r.payment_id)!.date, true) }}
                        </div>
                        <div v-else-if="r.carried_interest === null">
                            <small>Vervaldag</small>{{ displayDate(r.date, true) }}
                        </div>
                        <div v-if="family">
                            <small>Geschonken</small>{{ euro(r.gifted)
                            }}<template v-if="r.gift_target"> van {{ euro(r.gift_target) }}</template>
                        </div>
                        <div v-if="r.extra_target">
                            <small>Waarvan voor extra aflossing</small>{{ euro(r.extra_target) }}
                        </div>
                        <div v-if="r.gift_target > r.gifted">
                            <small>Nog te schenken</small>{{ euro(r.gift_target - r.gifted) }}
                        </div>
                        <template v-if="loan.depot_mode === 'full'">
                            <div><small>Brutotermijn</small>{{ euro(r.amount) }}</div>
                            <div v-if="loan.depot_settlement === 'next'">
                                <small>Bijschrijving einde maand</small>{{ euro(r.depot_earned) }}
                                <small v-if="r.depot_earned && r.settles_at">
                                    Verrekening op {{ displayDate(r.settles_at) }}
                                </small>
                            </div>
                            <div><small>Verrekende rente</small>{{ euro(0 - r.depot_credit) }}</div>
                            <div>
                                <small>Na depotvergoeding</small><b>{{ euro(r.net_amount) }}</b>
                            </div>
                        </template>
                    </div>
                    <button v-for="g in r.gifts" class="link gift" @click="openModal('entry', loan.id, g.id)">
                        Schenking op {{ displayDate(entries.get(g.id)!.date) }} · {{ euro(g.amount) }} voor
                        deze maand <ArrowUpRight :size="15" />
                    </button>
                    <div class="actions wrap">
                        <button
                            v-if="r.payment_id"
                            class="secondary"
                            @click="openModal('entry', loan.id, r.payment_id)"
                        >
                            {{ r.payment_status === 'paid' ? 'Betaling bekijken' : 'Betaling controleren' }}
                        </button>
                        <button
                            v-else-if="r.amount && r.period <= today.slice(0, 7)"
                            class="primary"
                            @click="openModal('payment', loan.id, 0, r.period)"
                        >
                            <Plus />Betaling toevoegen
                        </button>
                        <button
                            v-if="family && r.amount && today >= loan.start"
                            class="secondary"
                            @click="openModal('gift', loan.id, 0, r.period)"
                        >
                            <Plus />Schenking toevoegen
                        </button>
                        <button v-if="loan.depot_total" class="link" @click="go('bouwdepots', loan.id)">
                            Bouwdepot bekijken
                        </button>
                    </div>
                </div>
            </div>
            <p v-if="!rows.length">Deze lening heeft nog geen termijnen.</p>
        </div>
        <div class="spread wrap section-gap">
            <button class="link" @click="openModal('extra', loan.id)">
                <Plus :size="17" />Extra aflossing
            </button>
            <button class="link" v-if="loan.owner" @click="openModal('edit', loan.id)">
                <Settings2 :size="16" />Betaalinstellingen
            </button>
        </div>
    </section>
</template>
<style scoped>
.loan-name {
    width: auto;
    padding: 0 28px 0 0;
    background-color: transparent;
    border: 0;
    min-height: 0;
    font-size: 1.21rem;
    line-height: 1.4;
    font-weight: 670;
    letter-spacing: -0.025em;
    max-width: 100%;
    text-overflow: ellipsis;
    border-radius: 0;
}
.ledger {
    margin-top: 22px;
    container-type: inline-size;
}
.line {
    display: grid;
    align-items: center;
    grid-template-columns: 1fr 1.15fr 1fr 1fr 2fr 20px;
    gap: 10px;
    width: 100%;
    padding: 13px 10px;
    font-size: 0.92rem;
    min-height: 56px;
}
.bank .line {
    grid-template-columns: 1fr 1.15fr 1fr 2fr 20px;
}
.heading {
    padding-block: 9px;
    min-height: 0;
    color: #5d716b;
    font-size: 0.8rem;
    font-weight: 570;
    background: #f6f8f6;
    border-radius: 9px;
}
.period {
    border-bottom: 1px solid var(--line);
}
.month:first-letter {
    text-transform: uppercase;
}
.period:hover,
.expanded {
    background-color: #f7faf8;
}
.toggle,
.due,
.given {
    color: #5d716b;
}
.expanded .toggle {
    transform: rotate(180deg);
}
.due span {
    display: none;
}
.expanded-row {
    padding: 0 12px 19px;
}
.expanded-row .facts {
    margin: 4px 0 17px;
    font-size: 0.94rem;
    gap: 14px;
}
.gift {
    margin-bottom: 13px;
    display: flex;
}
@container (max-width:730px) {
    .line,
    .bank .line {
        grid-template-columns: 1fr 1fr 2fr 18px;
        gap: 6px;
        padding: 12px 3px;
    }
    .heading,
    .given {
        display: none;
    }
    .month {
        grid-column: 1;
        grid-row: 1;
    }
    .due {
        grid-column: 1/3;
        grid-row: 2;
        font-size: 0.78rem;
    }
    .due span {
        display: inline;
    }
    .amount {
        grid-column: 2;
        grid-row: 1;
    }
    .toggle {
        grid-column: 4;
        grid-row: 1/3;
    }
    .line :deep(.badge) {
        grid-row: 1/3;
        grid-column: 3;
    }
}
@container (max-width:470px) {
    .line,
    .bank .line {
        grid-template-columns: 1fr 1fr 17px;
    }
    .amount {
        text-align: right;
    }
    .toggle {
        grid-column: 3;
        grid-row: 1;
    }
    .line :deep(.badge) {
        grid-row: 3;
        grid-column: 1/4;
    }
    .expanded-row {
        padding: 4px 3px 14px;
    }
}
@media (max-width: 620px) {
    .spread > .grow {
        flex-basis: 100%;
    }
    .loan-name {
        font-size: 1.1rem;
    }
}
</style>

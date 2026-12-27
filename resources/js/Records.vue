<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { Plus, CalendarDays, Settings2, List } from 'lucide-vue-next'
import {
    loans,
    loanLabel,
    go,
    transactions,
    role,
    family,
    loanFilter,
    activity,
    openModal,
    page,
    euro,
    displayDate,
    month,
    next,
    pendingCount,
    openCount,
    giftModes,
} from './portal'
import MonthlyOverview from './MonthlyOverview.vue'
import ActivityRow from './ActivityRow.vue'
const gifts = page.value === 'schenkingen'
const year = ref(''),
    filter = ref(''),
    limit = ref(12)
const list = computed(() => (gifts ? family.value : loans.value))
const selected = computed(() => list.value.filter((l) => !loanFilter.value || l.id === loanFilter.value))
const visible = computed(() =>
    activity.value.filter((a) => selected.value.includes(a.loan) && (!gifts || a.item.kind === 'gift')),
)
const years = computed(() => Array.from(new Set(visible.value.map((a) => a.item.date.slice(0, 4)))))
const results = computed(() =>
    visible.value.filter(
        ({ item }) =>
            item.date.startsWith(year.value) &&
            (!filter.value || (filter.value === 'pending' ? !item.confirmed : item.kind === filter.value)),
    ),
)
watch([year, filter, loanFilter], () => (limit.value = 12))
watch(loanFilter, () => (year.value = ''))
</script>
<template>
    <div class="stack">
        <div v-if="!gifts" class="segments">
            <button :class="{ chosen: !transactions }" @click="go('betalingen', loanFilter)">
                <CalendarDays />Maandoverzicht
            </button>
            <button :class="{ chosen: transactions }" @click="go('transacties', loanFilter)">
                <List />Transacties
            </button>
        </div>
        <MonthlyOverview v-if="!gifts && !transactions" />
        <template v-else>
            <div class="spread wrap">
                <h2>{{ gifts ? 'Afspraken per lening' : 'Geplande betalingen' }}</h2>
                <select aria-label="Hypotheek" v-model="loanFilter" v-if="list.length > 1">
                    <option :value="0">Alle hypotheken</option>
                    <option v-for="l in list" :value="l.id">{{ loanLabel(l) }}</option>
                </select>
            </div>
            <p v-if="!list.length" class="notice">
                Voeg een familiehypotheek toe om schenkingen bij te houden.
            </p>
            <template v-for="loan in selected">
                <section v-if="gifts" class="panel block">
                    <div class="section-title">
                        <h2>{{ loan.name }}</h2>
                        <button class="link" v-if="loan.owner" @click="openModal('edit', loan.id)">
                            <Settings2 :size="17" />Afspraak wijzigen
                        </button>
                    </div>
                    <p>{{ giftModes[loan.gift_mode] }}</p>
                    <div class="facts three">
                        <div>
                            <small>Volgens afspraak</small>
                            <h2>{{ euro(loan.agreed) }}</h2>
                        </div>
                        <div>
                            <small>Teruggeschonken</small>
                            <h2>{{ euro(loan.given) }}</h2>
                        </div>
                        <div>
                            <small>{{
                                loan.agreed < loan.given
                                    ? 'Meer geschonken'
                                    : role === 'lender'
                                      ? 'Nog te schenken'
                                      : 'Nog te ontvangen'
                            }}</small>
                            <h2 class="positive">{{ euro(Math.abs(loan.agreed - loan.given)) }}</h2>
                        </div>
                    </div>
                    <div class="progress slim" v-if="loan.agreed">
                        <div :style="{ width: Math.min(100, (loan.given * 100) / loan.agreed) + '%' }"></div>
                    </div>
                    <p class="muted foot">
                        Op basis van alle geregistreerde betalingen{{
                            loan.entries.some((x) => !x.confirmed)
                                ? ', inclusief nog te controleren termijnen'
                                : ''
                        }}. Schenkingen tellen apart mee en verlagen de schuld niet.
                    </p>
                    <button class="link" @click="openModal('gift', loan.id)">
                        <Plus :size="18" />Schenking toevoegen
                    </button>
                </section>
                <section class="panel block" v-else>
                    <div class="row schedule-row">
                        <span class="icon-box" :class="loan.kind === 'bank' ? 'blue' : 'green'"
                            ><CalendarDays
                        /></span>
                        <div class="grow">
                            <b>{{ loan.name }}</b>
                            <small v-if="next(loan)"
                                >{{ displayDate(next(loan)!.date) }} · voor
                                {{ month(next(loan)!.period) }}</small
                            >
                            <small v-else>Geen toekomstige termijnen</small>
                        </div>
                        <button :disabled="!loan.owner" class="link" @click="openModal('edit', loan.id)">
                            <Settings2 v-if="loan.owner" :size="16" />{{
                                loan.automatic ? 'Automatisch' : 'Handmatig'
                            }}
                        </button>
                        <strong>{{ euro(next(loan)?.net_amount || 0) }}</strong>
                    </div>
                    <div v-if="openCount(loan)" class="notice spread wrap">
                        <span
                            >{{ openCount(loan) }} openstaande
                            {{ openCount(loan) === 1 ? 'termijn' : 'termijnen' }}</span
                        >
                        <button class="link" @click="openModal('payment', loan.id)">Betaling invoeren</button>
                    </div>
                    <div v-if="pendingCount(loan)" class="notice spread wrap">
                        <span
                            >{{ pendingCount(loan) }} automatische
                            {{ pendingCount(loan) === 1 ? 'boeking' : 'boekingen' }} te controleren</span
                        >
                        <button class="link" @click="openModal('confirm', loan.id)">Controleren</button>
                    </div>
                    <button class="link section-gap" @click="openModal('extra', loan.id)">
                        <Plus :size="17" />Extra aflossing
                    </button>
                </section>
            </template>
            <section class="panel block">
                <div class="section-title wrap">
                    <h2>{{ gifts ? 'Schenkingen' : 'Alle transacties' }}</h2>
                    <div class="actions">
                        <select aria-label="Soort" v-model="filter" v-if="!gifts">
                            <option value="">Alle soorten</option>
                            <option value="payment">Maandbetalingen</option>
                            <option value="extra">Extra aflossingen</option>
                            <option value="gift">Schenkingen</option>
                            <option value="draw">Opnames</option>
                            <option value="pending">Te controleren</option>
                        </select>
                        <select aria-label="Jaar" v-model="year">
                            <option value="">Alle jaren</option>
                            <option v-for="y in years">{{ y }}</option>
                        </select>
                    </div>
                </div>
                <ActivityRow
                    v-for="a in results.slice(0, limit)"
                    :key="a.item.id"
                    :loan="a.loan"
                    :item="a.item"
                />
                <p v-if="!results.length" class="muted">Geen registraties gevonden.</p>
                <button class="link section-gap" v-if="results.length > limit" @click="limit += 24">
                    Meer tonen ({{ results.length - limit }})
                </button>
            </section>
        </template>
    </div>
</template>

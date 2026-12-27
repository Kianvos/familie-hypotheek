<script setup lang="ts">
import { computed } from 'vue'
import { Eye, EyeOff, Gift, CalendarDays, Wallet, ChevronRight, House, Landmark, Plus } from 'lucide-vue-next'
import {
    role,
    loans,
    loanLabel,
    family,
    hidden,
    euro,
    go,
    openModal,
    sum,
    next,
    outstanding,
    percent,
    methods,
    currentRate,
    rate,
    displayDate,
    activity,
    otherParty,
} from './portal'
import ActivityRow from './ActivityRow.vue'
import BalanceChart from './BalanceChart.vue'
const total = computed(() => sum(loans.value, (l) => l.balance))
const original = computed(() => sum(loans.value, (l) => l.drawn))
const repaid = computed(() => original.value - total.value)
const progress = computed(() => (original.value ? (repaid.value * 100) / original.value : 0))
const nextDay = computed(
    () =>
        loans.value
            .map((l) => next(l)?.date)
            .filter(Boolean)
            .sort()[0],
)
const stats = computed(() => [
    {
        label: role.value === 'borrower' ? 'Maandlast' : 'Maandontvangst',
        value: euro(sum(loans.value, (l) => next(l)?.net_amount || 0)),
        icon: Wallet,
        color: 'green',
        route: 'betalingen',
    },
    {
        label: 'Volgende betaling',
        value: nextDay.value ? displayDate(nextDay.value, true) : 'Geen gepland',
        icon: CalendarDays,
        color: 'blue',
        route: 'betalingen',
    },
    {
        label: role.value === 'borrower' ? 'Nog te ontvangen' : 'Nog te schenken',
        value: euro(sum(family.value, outstanding)),
        icon: Gift,
        color: 'peach',
        route: 'schenkingen',
    },
])
</script>
<template>
    <div class="overview stack">
        <section class="hero">
            <div class="scene"></div>
            <div class="hero-text">
                <div class="row hint">
                    {{ role === 'borrower' ? 'Totale hypotheekschuld' : 'Totaal uitgeleend' }}
                    <button
                        class="plain"
                        :aria-label="hidden ? 'Bedragen tonen' : 'Bedragen verbergen'"
                        @click="hidden = !hidden"
                    >
                        <EyeOff v-if="hidden" :size="19" /><Eye v-else :size="19" />
                    </button>
                </div>
                <div class="balance">{{ euro(total) }}</div>
                <div class="progress-label">
                    <span
                        ><strong>{{ euro(repaid, true) }}</strong> afgelost</span
                    ><strong>{{ percent(progress) }}</strong>
                </div>
                <div class="progress"><div :style="{ width: progress + '%' }"></div></div>
            </div>
        </section>
        <div class="metrics">
            <button v-for="s in stats" :key="s.label" class="panel metric" @click="go(s.route)">
                <span class="icon-box" :class="s.color"><component :is="s.icon" :size="24" /></span>
                <span class="grow"
                    ><span class="muted">{{ s.label }}</span
                    ><strong>{{ s.value }}</strong></span
                >
                <ChevronRight class="chev" :size="17" />
            </button>
        </div>
        <div class="duo">
            <section class="panel loanpane">
                <div class="section-title">
                    <h2>Mijn hypotheken</h2>
                    <button class="link" @click="go('hypotheken')">Alles bekijken</button>
                </div>
                <button
                    v-for="l in loans.slice(0, 3)"
                    :key="l.id"
                    class="loanline"
                    @click="go('hypotheken', l.id)"
                >
                    <div class="row">
                        <span class="icon-box" :class="l.kind === 'family' ? 'green' : 'blue'">
                            <House v-if="l.kind === 'family'" /><Landmark v-else />
                        </span>
                        <div class="grow">
                            <b>{{
                                loans.filter((x) => x.name === l.name).length > 1 ? loanLabel(l) : l.name
                            }}</b
                            ><small
                                >{{ l.kind === 'bank' ? otherParty(l) : methods[l.method] }} ·
                                {{ rate(currentRate(l)) }} rente</small
                            >
                        </div>
                        <strong>{{ euro(l.balance) }}</strong>
                        <ChevronRight class="chev" :size="18" />
                    </div>
                    <div class="progress slim" :class="{ bank: l.kind === 'bank' }">
                        <div
                            :style="{ width: (l.drawn ? 100 - (l.balance * 100) / l.drawn : 0) + '%' }"
                        ></div>
                    </div>
                </button>
                <button class="link addlink" @click="openModal('new')">
                    <Plus :size="17" />Hypotheek toevoegen
                </button>
            </section>
            <section class="panel activitypane">
                <div class="section-title">
                    <h2>Recente activiteit</h2>
                    <button class="link" @click="go('transacties')">Alles bekijken</button>
                </div>
                <ActivityRow
                    v-for="a in activity.slice(0, 4)"
                    :key="a.item.id"
                    :item="a.item"
                    :loan="a.loan"
                    compact
                />
                <p v-if="!activity.length" class="muted">Hier verschijnen je betalingen en schenkingen.</p>
            </section>
        </div>
        <BalanceChart />
    </div>
</template>

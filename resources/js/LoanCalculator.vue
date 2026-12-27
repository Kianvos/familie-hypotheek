<script setup lang="ts">
import { computed, ref } from 'vue'
import { loans, methods, euro, percent, openModal, currentRate, loanLabel, type Method } from './portal'
const id = ref(loans.value[0]?.id || 0)
const loan = computed(() => loans.value.find((l) => l.id === id.value))
const credit = computed(() => loan.value?.schedule.find((r) => !r.paid && r.amount > 0)?.depot_credit ?? 0)
const amount = ref(100000),
    apr = ref(3.5),
    months = ref(360),
    method = ref<Method>('annuity'),
    extra = ref(0),
    property = ref<number | null>(null)
function fill() {
    amount.value = (loan.value?.balance ?? 10000000) / 100
    apr.value = loan.value ? currentRate(loan.value) / 100 : 3.5
    months.value = Math.max(
        1,
        loan.value?.schedule.filter((r) => !r.paid && r.carried_interest === null).length ?? 360,
    )
    method.value = loan.value?.method || 'annuity'
    extra.value = 0
}
fill()
function project(sum: number) {
    const balance = Math.round(sum * 100)
    const r = apr.value / 1200
    const interest = Math.round(balance * r)
    const part = Math.round(balance / months.value)
    const annuity = r ? Math.round((balance * r) / (1 - (1 + r) ** -months.value)) : part
    const payment =
        months.value === 1
            ? balance + interest
            : method.value === 'annuity'
              ? annuity
              : method.value === 'interest'
                ? interest
                : part + interest
    const total =
        method.value === 'annuity'
            ? annuity * months.value - balance
            : method.value === 'interest'
              ? interest * months.value
              : (interest * (months.value + 1)) / 2
    return { payment, total: Math.max(total, 0) }
}
const valid = computed(
    () =>
        amount.value > 0 &&
        months.value >= 1 &&
        months.value <= 600 &&
        apr.value >= 0 &&
        apr.value <= 30 &&
        extra.value >= 0 &&
        extra.value <= amount.value,
)
const before = computed(() => project(amount.value)),
    after = computed(() => project(amount.value - extra.value))
</script>
<template>
    <div class="duo calc">
        <section class="panel block formstack">
            <h2>Maandlasten per leningdeel</h2>
            <label
                >Uitgangspunt<select v-model="id" @change="fill">
                    <option :value="0">Nieuwe berekening</option>
                    <option v-for="l in loans" :value="l.id">{{ loanLabel(l) }}</option>
                </select></label
            >
            <label>Openstaande schuld (€)<input type="number" step=".01" min="0" v-model="amount" /></label>
            <div class="formgrid">
                <label>Rente (%)<input type="number" min="0" max="30" step=".01" v-model="apr" /></label
                ><label>Maanden resterend<input type="number" min="1" max="600" v-model="months" /></label>
            </div>
            <label
                >Aflosvorm<select v-model="method">
                    <option v-for="(label, k) in methods" :value="k">{{ label }}</option>
                </select></label
            >
            <label
                >Extra aflossing (€)<input type="number" min="0" :max="amount" step=".01" v-model="extra"
            /></label>
            <label
                >Woningwaarde (€) · optioneel<input
                    type="number"
                    min="1"
                    v-model="property"
                    placeholder="Voor de verhouding tot de schuld"
            /></label>
        </section>
        <section class="panel block">
            <h2>Indicatie</h2>
            <div v-if="valid">
                <p class="muted">Eerste maandbedrag{{ credit ? ' na depotvergoeding' : '' }}</p>
                <h1>{{ euro(after.payment - credit) }}</h1>
                <small v-if="credit"
                    >{{ euro(after.payment) }} bruto − {{ euro(credit) }} verwachte depotvergoeding</small
                >
                <p class="positive" v-if="extra">
                    {{ euro(before.payment - after.payment) }} lager door extra aflossen
                </p>
                <div class="facts">
                    <div>
                        <small>Nieuwe schuld</small><b>{{ euro((amount - extra) * 100) }}</b>
                    </div>
                    <div>
                        <small>Totale {{ credit ? 'bruto ' : '' }}rente</small><b>{{ euro(after.total) }}</b>
                    </div>
                    <div>
                        <small>Rentebesparing</small><b>{{ euro(before.total - after.total) }}</b>
                    </div>
                    <div v-if="property && property > 0">
                        <small>Schuld / woningwaarde</small
                        ><b>{{ percent(((amount - extra) * 100) / property) }}</b>
                    </div>
                </div>
                <p class="notice">
                    Indicatie voor dit leningdeel bij gelijkblijvende rente, zonder kosten of belastingen. De
                    invoer verandert je administratie niet.
                </p>
                <button class="link section-gap" v-if="loan" @click="openModal('changes', loan.id)">
                    Afspraken doorrekenen en wijzigen
                </button>
            </div>
            <p v-else class="notice">Controleer de looptijd, rente en bedragen.</p>
        </section>
    </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
    modal,
    focusId,
    focusPeriod,
    entry,
    loans,
    loanLabel,
    save,
    busy,
    family,
    today,
    month,
    euro,
    cents,
    outstanding,
    type EntryKind,
} from './portal'
import GiftPeriod from './GiftPeriod.vue'
const original = modal.value === 'amend' ? entry.value : null
const kind = ref((original?.kind || modal.value) as EntryKind)
const options = computed(() =>
    kind.value === 'gift'
        ? family.value
        : kind.value === 'draw'
          ? loans.value.filter((l) => l.depot_available > 0 || l.id === focusId.value)
          : loans.value,
)
const id = ref(options.value.find((l) => l.id === focusId.value)?.id || options.value[0]?.id)
const loan = computed(() => options.value.find((l) => l.id === id.value)!)
const date = ref(today.value),
    period = ref(''),
    amount = ref(''),
    interest = ref(''),
    credit = ref(''),
    note = ref(''),
    giftPeriod = ref('')
const unpaid = computed(
    () =>
        loan.value?.schedule.filter((r) =>
            original
                ? r.period === original.period
                : !r.paid && r.amount && r.period <= today.value.slice(0, 7),
        ) || [],
)
const selectedRow = computed(() => unpaid.value.find((r) => r.period === period.value))
const available = computed(
    () => loan.value.depot_available + (original?.kind === 'draw' ? original.amount : 0),
)
const decimal = (n: number) => (n / 100).toFixed(2)
const withCredit = computed(() => kind.value === 'payment' && loan.value.depot_mode === 'full')
// Keep the contractual amount stable when only the credit changes. A bank statement
// gives the amount after the credit, so convert the edited payment back to gross once.
const bankAmount = computed({
    get: () =>
        withCredit.value && amount.value !== ''
            ? decimal(cents(amount.value) - cents(credit.value))
            : amount.value,
    set: (value: string | number) => {
        amount.value =
            withCredit.value && value !== '' ? decimal(cents(value) + cents(credit.value)) : String(value)
    },
})
function fill() {
    const row = selectedRow.value
    if (!row) return
    amount.value = decimal(row.amount)
    interest.value = decimal(row.interest)
    credit.value = decimal(row.depot_credit)
    date.value = row.date > today.value ? today.value : row.date
}
function fillGift() {
    const row = loan.value.schedule.find((r) => r.period === giftPeriod.value)
    const value = row ? Math.max(0, row.gift_target - row.gifted) : outstanding(loan.value)
    amount.value = value ? decimal(value) : ''
}
watch(
    [id, kind],
    () => {
        const initial = id.value === focusId.value ? focusPeriod.value : ''
        period.value = unpaid.value.find((r) => r.period === initial)?.period || unpaid.value[0]?.period || ''
        amount.value = interest.value = credit.value = ''
        date.value = today.value
        if (original) {
            date.value = original.date
            amount.value = decimal(original.amount)
            interest.value = decimal(original.interest)
            credit.value = decimal(original.depot_credit)
            note.value = original.note || ''
        } else if (kind.value === 'payment') fill()
        else if (kind.value === 'gift') {
            giftPeriod.value = initial
            fillGift()
        }
    },
    { immediate: true },
)
function submit() {
    save(
        'loans/' + id.value + '/entries' + (original ? '/' + original.id : ''),
        {
            kind: kind.value,
            date: date.value,
            period: kind.value === 'payment' ? period.value : null,
            gift_period: kind.value === 'gift' ? giftPeriod.value || null : null,
            amount: cents(amount.value),
            interest: kind.value === 'payment' ? cents(interest.value) : 0,
            depot_credit: withCredit.value ? cents(credit.value) : 0,
            note: note.value,
        },
        original
            ? 'Registratie bijgewerkt'
            : { payment: 'Maandbetaling', extra: 'Extra aflossing', gift: 'Schenking', draw: 'Opname' }[
                  kind.value
              ] + ' geregistreerd',
        undefined,
        original ? 'PATCH' : 'POST',
    )
}
</script>
<template>
    <form class="formstack" @submit.prevent="submit" v-if="loan">
        <div v-if="!original && (kind === 'payment' || kind === 'extra')" class="segments wide">
            <button type="button" :class="{ chosen: kind === 'payment' }" @click="kind = 'payment'">
                Maandbetaling
            </button>
            <button type="button" :class="{ chosen: kind === 'extra' }" @click="kind = 'extra'">
                Extra aflossing
            </button>
        </div>
        <label
            >Leningdeel<select required v-model="id" :disabled="!!original">
                <option v-for="l in options" :value="l.id">{{ loanLabel(l) }}</option>
            </select></label
        >
        <p class="notice" v-if="kind === 'gift'">
            Nog te schenken volgens afspraak <strong>{{ euro(outstanding(loan)) }}</strong
            >. Een schenking verandert de restschuld niet.
        </p>
        <p class="notice" v-else-if="kind === 'extra'">
            Restschuld <strong>{{ euro(loan.balance) }}</strong
            >. Het maandbedrag wordt opnieuw berekend met de resterende looptijd.
        </p>
        <p class="notice" v-else-if="kind === 'draw'">
            Beschikbaar voor deze opname <strong>{{ euro(available) }}</strong
            >. Vanaf de opnamedag
            {{
                loan.depot_mode === 'full'
                    ? 'daalt de grondslag voor de depotvergoeding'
                    : 'telt het bedrag mee voor de rente'
            }}. Bevestigde betalingen blijven behouden.
        </p>
        <template v-if="kind !== 'payment' || unpaid.length">
            <label v-if="kind === 'payment'"
                >Betaling voor<select v-model="period" required @change="fill" :disabled="!!original">
                    <option v-for="p in unpaid" :value="p.period">
                        {{ month(p.period) }} · {{ euro(p.net_amount) }}
                    </option>
                </select></label
            >
            <GiftPeriod
                v-if="kind === 'gift'"
                :loan="loan"
                v-model="giftPeriod"
                @update:model-value="fillGift"
            />
            <p class="notice" v-if="kind === 'payment' && loan.depot_total && selectedRow">
                Berekende rente {{ euro(selectedRow.calculated_interest)
                }}<template v-if="loan.depot_mode === 'full'">
                    · depotvergoeding {{ euro(selectedRow.calculated_credit) }}</template
                >. Neem de werkelijke bedragen over van je afschrift.
            </p>
            <label
                >{{ kind === 'draw' ? 'Opnamedatum' : 'Betaaldatum'
                }}<input type="date" v-model="date" required :min="loan.start" :max="today"
            /></label>
            <label v-if="withCredit">
                Verrekende depotvergoeding (€)
                <input
                    type="number"
                    v-model="credit"
                    min="0"
                    max="100000000"
                    step=".01"
                    inputmode="decimal"
                    required
                />
                <small>De vergoeding wordt automatisch van de termijn afgetrokken.</small>
            </label>
            <label
                >{{
                    kind === 'payment'
                        ? withCredit
                            ? 'Betaling na depotvergoeding'
                            : 'Totaal betaald'
                        : 'Bedrag'
                }}
                (€)
                <input
                    type="number"
                    v-model="bankAmount"
                    step=".01"
                    inputmode="decimal"
                    :min="withCredit ? (1 - cents(credit)) / 100 : 0.01"
                    :max="
                        kind === 'extra'
                            ? loan.balance / 100
                            : kind === 'draw'
                              ? available / 100
                              : withCredit
                                ? (10000000000 - cents(credit)) / 100
                                : 100000000
                    "
                    required
                    placeholder="0,00"
                />
                <small v-if="kind === 'draw' && amount"
                    >Resterend na opname {{ euro(available - cents(amount)) }}</small
                >
                <small v-if="withCredit"
                    >Brutotermijn {{ euro(cents(amount)) }} − {{ euro(cents(credit)) }} vergoeding</small
                >
            </label>
            <template v-if="kind === 'payment'">
                <label
                    >{{ withCredit ? 'Rente vóór depotvergoeding' : 'Waarvan rente' }} (€)<input
                        type="number"
                        v-model="interest"
                        min="0"
                        :max="amount"
                        step=".01"
                        inputmode="decimal"
                        required
                    />
                    <small
                        >Aflossing {{ euro(cents(amount) - cents(interest)) }}
                        <template v-if="withCredit">
                            · Rente na vergoeding {{ euro(cents(interest) - cents(credit)) }}</template
                        >
                    </small></label
                >
            </template>
            <label
                >{{ kind === 'draw' ? 'Omschrijving of factuurnummer' : 'Notitie' }} (optioneel)<input
                    v-model.trim="note"
                    maxlength="250"
                    :placeholder="kind === 'draw' ? 'Bijvoorbeeld aannemer · factuur 103' : undefined"
            /></label>
            <button class="primary" :disabled="busy">
                {{
                    original
                        ? original.confirmed
                            ? 'Wijzigingen opslaan'
                            : 'Aanpassen en bevestigen'
                        : {
                              gift: 'Schenking',
                              draw: 'Opname',
                              extra: 'Extra aflossing',
                              payment: 'Betaling',
                          }[kind] + ' opslaan'
                }}
            </button>
        </template>
        <p class="notice" v-else>
            Alle beschikbare maandtermijnen zijn al geregistreerd. Je kunt nog wel een extra aflossing
            toevoegen.
        </p>
    </form>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { busy, save, euro, cents, go, type Loan } from './portal'
import DepotFields from './DepotFields.vue'
const { loan } = defineProps<{ loan: Loan }>()
const enabled = ref(true)
const total = ref<string | number>(loan.depot_total ? loan.depot_total / 100 : '')
const mode = ref<string>(loan.depot_total ? loan.depot_mode : loan.kind === 'bank' ? 'full' : 'drawn')
const settlement = ref(loan.depot_total ? loan.depot_settlement : loan.kind === 'bank' ? 'next' : 'direct')
const rate = ref<string | number>((loan.depot_total ? loan.depot_rate : loan.rate) / 100)
function submit() {
    save(
        'loans/' + loan.id + '/depot',
        {
            total: enabled.value ? cents(total.value) : 0,
            depot_mode: mode.value,
            depot_settlement: settlement.value,
            depot_rate: cents(rate.value),
        },
        'Bouwdepot bijgewerkt',
        () => go('bouwdepots', enabled.value ? loan.id : 0),
        'PATCH',
    )
}
</script>
<template>
    <form class="formstack" @submit.prevent="submit">
        <div>
            <b>{{ loan.name }}</b
            ><small>Hoofdsom {{ euro(loan.principal) }} · Opnames {{ euro(loan.depot_used) }}</small>
        </div>
        <label v-if="loan.depot_total" class="check"
            ><input
                type="checkbox"
                v-model="enabled"
                :disabled="!!loan.depot_used || loan.entries.some((e) => e.confirmed && e.depot_credit > 0)"
            />Dit leningdeel heeft een bouwdepot</label
        >
        <DepotFields
            v-if="enabled"
            v-model:total="total"
            v-model:mode="mode"
            v-model:settlement="settlement"
            v-model:rate="rate"
            :principal="loan.principal / 100"
            :used="loan.depot_used"
        />
        <p class="notice">
            De berekening geldt vanaf de start van het leningdeel. De restschuld en open termijnen kunnen
            veranderen. Bevestigde betalingen behouden hun bedragen.
        </p>
        <button class="primary" :disabled="busy">
            {{ enabled ? 'Bouwdepot opslaan' : 'Bouwdepot uitschakelen' }}
        </button>
    </form>
</template>

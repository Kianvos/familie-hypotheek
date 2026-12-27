<script setup lang="ts">
import { cents, euro } from './portal'
defineProps<{ principal: string | number; used?: number }>()
const total = defineModel<string | number>('total', { required: true })
const mode = defineModel<string>('mode', { required: true })
const settlement = defineModel<string>('settlement', { required: true })
const rate = defineModel<string | number>('rate', { required: true })
</script>
<template>
    <label
        >Bedrag in bouwdepot bij aanvang (€)
        <input
            required
            type="number"
            step=".01"
            :min="used ? used / 100 : 0.01"
            :max="principal"
            v-model="total"
            placeholder="25000"
            inputmode="decimal"
        />
        <small v-if="total && principal"
            >Direct uitbetaald bij aanvang {{ euro(cents(principal) - cents(total)) }}</small
        >
    </label>
    <label
        >Rente berekenen over
        <select v-model="mode">
            <option value="drawn">Alleen het opgenomen bedrag</option>
            <option value="full">De hele lening met verrekening van depotvergoeding</option>
        </select>
    </label>
    <label v-if="mode === 'full'"
        >Jaarlijkse vergoeding op het depot (%)<input
            type="number"
            step=".01"
            min="0"
            max="30"
            inputmode="decimal"
            v-model="rate"
            required
        />
        <small
            >Vul 0 in als je geen vergoeding krijgt. De hele hoofdsom telt vanaf de start als schuld. Elke
            opname verlaagt het bedrag waarover je een vergoeding krijgt. De vergoeding gaat van de
            maandbetaling af.</small
        >
    </label>
    <label v-if="mode === 'full'"
        >Depotvergoeding verrekenen
        <select v-model="settlement">
            <option value="next">Bij de betaling in de volgende maand</option>
            <option value="direct">Direct met dezelfde termijn</option>
        </select>
        <small v-if="settlement === 'next'"
            >De rente komt aan het eind van de maand in het depot. Ze levert rente op tot de volgende betaling
            en verlaagt die betaling.</small
        >
    </label>
    <small v-else
        >De schuld neemt toe op de dag van elke opname. Vanaf die dag telt het bedrag mee voor de
        rente.</small
    >
</template>

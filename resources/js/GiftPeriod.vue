<script setup lang="ts">
import { computed } from 'vue'
import { month, type Loan } from './portal'
const period = defineModel<string>({ required: true })
const props = defineProps<{ loan: Loan }>()
const options = computed(() => props.loan.schedule.filter((r) => r.amount > 0))
</script>
<template>
    <label
        >Maand in het overzicht
        <select v-model="period">
            <option value="">Automatisch verdelen</option>
            <option v-for="r in options" :value="r.period">{{ month(r.period) }}</option>
        </select>
        <small
            >{{
                period
                    ? 'Alleen voor jullie eigen administratie.'
                    : 'Eerst de oudste geregistreerde termijnen, daarna de volgende openstaande termijnen, ook in latere jaren.'
            }}
            Schenkingen staan los van de jaaropgave.</small
        >
    </label>
</template>

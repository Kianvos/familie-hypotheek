<script setup lang="ts">
import { computed } from 'vue'
import { Clock3, CircleCheck, CircleDashed, Gift, CircleAlert } from 'lucide-vue-next'
import type { Row } from './portal'
const props = defineProps<{ row: Row }>()
const status = computed(() => {
    const r = props.row
    const gift = r.gifted > 0
    const partial = gift && r.gifted < r.gift_target
    const word = partial ? 'Deels geschonken' : 'Geschonken'
    if (r.payment_status === 'none') return { label: 'Geen termijn', icon: CircleDashed, tone: 'neutral' }
    if (r.payment_status === 'review')
        return {
            label: gift ? word + ' · te controleren' : 'Te controleren',
            icon: CircleAlert,
            tone: 'review',
        }
    if (r.payment_status === 'paid')
        return gift
            ? {
                  label: partial ? 'Betaald · deels geschonken' : 'Betaald en geschonken',
                  icon: Gift,
                  tone: partial ? 'partial' : 'complete',
              }
            : { label: 'Betaald', icon: CircleCheck, tone: 'paid' }
    if (gift) {
        const payment = r.payment_status === 'scheduled' ? 'betaling gepland' : 'betaling open'
        return { label: word + ' · ' + payment, icon: Gift, tone: 'partial' }
    }
    if (r.payment_status === 'open') return { label: 'Openstaand', icon: CircleAlert, tone: 'open' }
    return { label: 'Gepland', icon: Clock3, tone: 'neutral' }
})
</script>
<template>
    <span class="badge" :class="status.tone"
        ><component :is="status.icon" :size="15" />{{ status.label }}</span
    >
</template>
<style scoped>
.badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 20px;
    padding: 5px 10px;
    font-size: 0.81rem;
    line-height: 1.28;
    font-weight: 595;
    letter-spacing: -0.006em;
    text-align: left;
    width: fit-content;
}
.paid,
.complete {
    background: #e5f4ea;
    color: #14614e;
}
.neutral {
    background: #f0f3f5;
    color: #53656c;
}
.review {
    background: #e5effb;
    color: #305c94;
}
.open {
    background: #ffefdf;
    color: #974311;
}
.partial {
    background: #f2ecfa;
    color: #694293;
}
@media (max-width: 600px) {
    .badge {
        font-size: 0.77rem;
        padding: 4px 8px;
    }
}
</style>

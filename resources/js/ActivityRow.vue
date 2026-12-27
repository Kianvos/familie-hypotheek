<script setup lang="ts">
import { Gift, HandCoins, Landmark, House, Hammer, ChevronRight } from 'lucide-vue-next'
import { type Loan, type Entry, openModal, displayDate, month, euro, description, isIncome } from './portal'
defineProps<{ item: Entry; loan: Loan; compact?: boolean }>()
</script>
<template>
    <button class="entryline row" @click="openModal('entry', loan.id, item.id)">
        <span
            class="icon-box small"
            :class="
                item.kind === 'gift'
                    ? 'peach'
                    : item.kind === 'extra'
                      ? 'purple'
                      : loan.kind === 'bank'
                        ? 'blue'
                        : 'green'
            "
        >
            <Gift v-if="item.kind === 'gift'" /><HandCoins v-else-if="item.kind === 'extra'" /><Hammer
                v-else-if="item.kind === 'draw'"
            /><Landmark v-else-if="loan.kind === 'bank'" /><House v-else />
        </span>
        <div class="grow">
            <b>{{ item.kind === 'payment' && compact ? loan.name : description(item) }}</b>
            <small
                >{{ displayDate(item.date)
                }}<template v-if="!compact">
                    · {{ loan.name
                    }}<template v-if="item.period || item.gift_period">
                        · {{ month((item.period || item.gift_period)!) }}</template
                    ></template
                ></small
            >
        </div>
        <span v-if="!compact" class="status" :class="{ amber: !item.confirmed }">{{
            !item.confirmed ? 'Te controleren' : item.automatic ? 'Automatisch' : 'Handmatig'
        }}</span>
        <strong :class="{ positive: isIncome(item) }"
            >{{ item.net_amount === 0 ? '' : isIncome(item) ? '+' : '−' }}
            {{ euro(Math.abs(item.net_amount)) }}</strong
        >
        <ChevronRight v-if="!compact" class="chev" :size="18" />
    </button>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { ArrowLeft, ChevronRight, House, ReceiptText, Wallet, Calculator } from 'lucide-vue-next'
import { detailId, go, role } from './portal'
import LoanCalculator from './LoanCalculator.vue'
import MaximumMortgage from './MaximumMortgage.vue'
import InvoiceCalculator from './InvoiceCalculator.vue'
import MonthlyCosts from './MonthlyCosts.vue'

const tools = [
    {
        name: 'Maximale hypotheek',
        text: 'Bereken je bruto jaarloon en wat je alleen of samen kunt lenen.',
        icon: House,
        color: 'green',
        view: MaximumMortgage,
    },
    {
        name: 'Netto maandlasten',
        text: 'Schat je maandlasten op basis van je inkomen, met en zonder bouwdepot.',
        icon: Wallet,
        color: 'blue',
        view: MonthlyCosts,
    },
    {
        name: 'Factuur later betalen',
        text: 'Zie hoeveel rente je bespaart als je een factuur later uit het depot betaalt.',
        icon: ReceiptText,
        color: 'peach',
        view: InvoiceCalculator,
    },
    {
        name: 'Extra aflossen',
        text: 'Vergelijk de maandlasten en totale rente per leningdeel.',
        icon: Calculator,
        color: 'purple',
        view: LoanCalculator,
    },
]
const selected = computed(() => tools[detailId.value - 1])
</script>

<template>
    <div class="stack">
        <button v-if="selected" class="link" @click="go('rekentool')">
            <ArrowLeft :size="17" />Alle rekentools
        </button>
        <div v-else class="tool-list">
            <button
                v-for="(tool, i) in tools"
                :key="tool.name"
                class="panel block tool"
                @click="go('rekentool', i + 1)"
            >
                <span class="icon-box" :class="tool.color"><component :is="tool.icon" /></span>
                <span
                    ><b>{{ tool.name }}</b
                    ><small>{{ tool.text }}</small></span
                >
                <ChevronRight class="chev" :size="19" />
            </button>
        </div>
        <KeepAlive>
            <component v-if="selected" :is="selected.view" :key="role + detailId" />
        </KeepAlive>
        <small v-if="!selected"
            >Je kunt vrij rekenen. De invoer blijft op dit apparaat en verandert je administratie niet.</small
        >
    </div>
</template>

<style scoped>
.tool-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 350px), 1fr));
    gap: var(--gap);
}
.tool {
    display: grid;
    grid-template-columns: auto 1fr auto;
    gap: 16px;
    align-items: center;
}
.tool:hover {
    border-color: #86bca9;
}
.tool b {
    font-size: 1.1rem;
}
.tool small {
    margin-top: 5px;
    line-height: 1.5;
}
@media (max-width: 500px) {
    .tool {
        gap: 11px;
        padding: 18px 14px;
    }
    .tool .icon-box {
        width: 40px;
        height: 40px;
    }
}
</style>

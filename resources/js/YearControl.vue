<script setup lang="ts">
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
const year = defineModel<string>({ required: true })
const props = defineProps<{ years: string[] }>()
const index = computed(() => props.years.indexOf(year.value))
</script>
<template>
    <div class="row dates">
        <button class="plain" aria-label="Vorig jaar" :disabled="index <= 0" @click="year = years[index - 1]">
            <ChevronLeft :size="18" />
        </button>
        <select v-model="year" aria-label="Jaar">
            <option v-for="y in years" :key="y">{{ y }}</option>
        </select>
        <button
            class="plain"
            aria-label="Volgend jaar"
            :disabled="index === years.length - 1"
            @click="year = years[index + 1]"
        >
            <ChevronRight :size="18" />
        </button>
    </div>
</template>
<style scoped>
.dates {
    gap: 4px;
}
.dates select {
    width: auto;
}
button {
    width: 26px;
    height: 40px;
}
button:disabled {
    opacity: 0.3;
}
</style>

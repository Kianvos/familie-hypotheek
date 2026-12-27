<script setup lang="ts">
import { ref, computed } from 'vue'
import { Download, FileText, ExternalLink } from 'lucide-vue-next'
import { loans, loanLabel, loanFilter, today, openModal } from './portal'
const selected = ref(loans.value.find((l) => l.id === loanFilter.value)?.id || loans.value[0].id)
const loan = computed(() => loans.value.find((l) => l.id === selected.value) || loans.value[0])
const year = ref(Number(today.value.slice(0, 4)))
const years = computed(() =>
    Array.from(
        { length: Math.max(1, Number(today.value.slice(0, 4)) - Number(loan.value.start.slice(0, 4)) + 1) },
        (_, i) => Number(today.value.slice(0, 4)) - i,
    ),
)
const docs = computed(() => [
    ['jaar', 'Jaaroverzicht', 'Begin- en eindschuld, aflossingen en betaalde rente.'],
    [
        'betalingen',
        'Betalingsoverzicht',
        'Bevestigde termijnen, extra aflossingen en opnames op betaaldatum.',
    ],
    ...(loan.value.depot_total
        ? [['depot', 'Bouwdepotoverzicht', 'Opnames, factuurnummers, resterend saldo en bevestigde rente.']]
        : []),
    ['aangifte', 'Checklist belastingaangifte', 'Gegevens en bewijsstukken voor de aangifte.'],
    ['schema', 'Aflossingsschema', 'Alle maandtermijnen over de hele looptijd.'],
    ...(loan.value.kind === 'family'
        ? [
              ['lening', 'Leningsovereenkomst', 'Concept met de partijen en de leenafspraken.'],
              [
                  'schenkingen',
                  'Schenkingsoverzicht',
                  'Afzonderlijke administratie van schenkingen per kalenderjaar.',
              ],
              ['schenking', 'Schenkingsovereenkomst', 'Concept met apart geregistreerde schenkingen.'],
              ['rente', 'Rentebrief', 'Concept voor de onderbouwing van de rente.'],
          ]
        : []),
    ...(loan.value.participants.filter((p) => p.role === 'borrower').length === 2
        ? [['verdeling', 'Draagplichtovereenkomst', 'Concept voor de onderlinge verdeling tussen partners.']]
        : []),
])
</script>
<template>
    <div class="stack">
        <div class="formgrid">
            <label
                >Hypotheek<select v-model="selected" @change="year = years[0]">
                    <option v-for="l in loans" :value="l.id">{{ loanLabel(l) }}</option>
                </select></label
            >
            <label
                >Belastingjaar<select v-model="year">
                    <option v-for="y in years" :value="y">{{ y }}</option>
                </select></label
            >
        </div>
        <div
            v-if="loan.entries.some((e) => !e.confirmed && Number(e.date.slice(0, 4)) <= year)"
            class="notice spread wrap"
        >
            <span>Onbevestigde betalingen ontbreken in de jaarcijfers.</span>
            <button class="link" @click="openModal('confirm', loan.id)">Controleren</button>
        </div>
        <div class="panel block">
            <div class="section-title">
                <h2>{{ loan.name }}</h2>
                <span class="muted">PDF</span>
            </div>
            <a
                v-for="doc in docs"
                class="row docrow"
                :href="'/api/loans/' + loan.id + '/documents/' + doc[0] + '?year=' + year"
                download
            >
                <span class="icon-box green small"><FileText /></span>
                <div class="grow">
                    <b
                        >{{ doc[1] }}
                        {{
                            ['jaar', 'betalingen', 'depot', 'aangifte', 'schenking', 'schenkingen'].includes(
                                doc[0],
                            )
                                ? year
                                : ''
                        }}</b
                    ><small>{{ doc[2] }}</small>
                </div>
                <Download :size="19" />
            </a>
        </div>
        <div class="panel block">
            <h2>Voor je aangifte</h2>
            <p>
                Controleer de betaaldatums en bedragen met je bankafschriften. De aftrekbare rente kan
                afwijken van de betaalde rente. Houd de ondertekende afspraken en gegevens van de
                geldverstrekker bij de hand. Laat modelovereenkomsten controleren voordat je tekent.
            </p>
            <a
                class="link"
                href="https://www.belastingdienst.nl/wps/wcm/connect/nl/koopwoning/content/renteaftrek-hypotheek-lening-eigen-woning-familie-bv-buitenlandse-bank"
                target="_blank"
                rel="noopener noreferrer"
                >Voorwaarden van de Belastingdienst <ExternalLink :size="15"
            /></a>
        </div>
    </div>
</template>

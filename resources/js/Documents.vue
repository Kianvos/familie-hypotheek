<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { Download, Files, FileText, ExternalLink } from 'lucide-vue-next'
import { apiUrl, loans, loanLabel, loanFilter, role, today, openModal } from './portal'
const selected = ref(loans.value.find((l) => l.id === loanFilter.value)?.id || loans.value[0].id)
const year = ref(Number(today.value.slice(0, 4)))
const firstYear = computed(() => Math.min(...loans.value.map((l) => Number(l.start.slice(0, 4)))))
const years = computed(() =>
    Array.from(
        { length: Math.max(1, Number(today.value.slice(0, 4)) - firstYear.value + 1) },
        (_, i) => Number(today.value.slice(0, 4)) - i,
    ),
)
const until = computed(() => (year.value === years.value[0] ? today.value : year.value + '-12-31'))
const parts = computed(() => loans.value.filter((l) => l.start <= until.value))
const pendingParts = computed(() =>
    parts.value.filter((l) => l.entries.some((e) => !e.confirmed && e.date <= until.value)),
)
const available = computed(() => (year.value === years.value[0] ? loans.value : parts.value))
const loan = computed(() => available.value.find((l) => l.id === selected.value) || available.value[0])
watch(years, (options) => {
    if (!options.includes(year.value)) year.value = options[0]
})
watch(available, (options) => {
    if (!options.some((l) => l.id === selected.value) && options.length) selected.value = options[0].id
})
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
                >Belastingjaar<select v-model="year">
                    <option v-for="y in years" :value="y">{{ y }}</option>
                </select></label
            >
            <label
                >Leningdeel voor losse documenten<select v-model="selected">
                    <option v-for="l in available" :key="l.id" :value="l.id">{{ loanLabel(l) }}</option>
                </select></label
            >
        </div>
        <div v-if="parts.length" class="panel block">
            <a class="row docrow" :href="apiUrl('documents/jaar?year=' + year + '&role=' + role)" download>
                <span class="icon-box green small"><Files /></span>
                <div class="grow">
                    <b>Gecombineerd jaaroverzicht {{ year }}</b>
                    <small
                        >{{ role === 'borrower' ? 'Geleend' : 'Uitgeleend' }} · {{ parts.length }}
                        {{ parts.length === 1 ? 'leningdeel' : 'leningdelen' }} · Totalen en bedragen per
                        leningdeel in één pdf.</small
                    >
                </div>
                <Download :size="19" />
            </a>
            <div v-if="pendingParts.length" class="notice">
                Onbevestigde betalingen ontbreken in de jaarcijfers.
                <div v-for="part in pendingParts" :key="part.id" class="spread wrap">
                    <span>{{ loanLabel(part) }}</span>
                    <button class="link" @click="openModal('confirm', part.id, 0, until.slice(0, 7))">
                        Controleren
                    </button>
                </div>
            </div>
        </div>
        <div class="panel block">
            <div class="section-title">
                <h2>{{ loan.name }}</h2>
                <span class="muted">PDF</span>
            </div>
            <a
                v-for="doc in docs"
                class="row docrow"
                :href="apiUrl('loans/' + loan.id + '/documents/' + doc[0] + '?year=' + year)"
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

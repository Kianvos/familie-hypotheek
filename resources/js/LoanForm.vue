<script setup lang="ts">
import { computed, ref, reactive } from 'vue'
import DepotFields from './DepotFields.vue'
import { House, Landmark, Plus, LockKeyhole, X } from 'lucide-vue-next'
import {
    user,
    role,
    selected,
    modal,
    page,
    methods,
    giftModes,
    today,
    save,
    readHash,
    cents,
    busy,
    openModal,
    type Role,
    type Method,
    type GiftMode,
} from './portal'
const loan = modal.value === 'edit' ? selected.value : null
const members = (r: Role) =>
    loan
        ? loan.participants.filter((p) => p.role === r).map((p) => p.name)
        : r === role.value
          ? [user.value!.name, ...(user.value!.partner ? [user.value!.partner] : [])]
          : ['']
const step = ref(loan ? 2 : 1)
const f = reactive({
    kind: loan?.kind || 'family',
    role: loan?.role || role.value,
    name: loan?.name || 'Familiehypotheek',
    borrowers: members('borrower'),
    lenders: members('lender'),
    address: loan?.address || '',
    reference: loan?.reference || '',
    purpose: loan?.purpose || 'Aankoop eigen woning',
    principal: loan ? String(loan.principal / 100) : '',
    depotTotal: '' as string | number,
    depotMode: 'drawn',
    settlement: 'direct',
    depotRate: '' as string | number,
    depot: page.value === 'bouwdepots',
    method: (loan?.method || 'annuity') as Method,
    rate: loan ? String(loan.rate / 100) : '',
    months: loan?.months || 360,
    start: loan?.start || today.value.slice(0, 7) + '-01',
    day: loan?.day || 1,
    arrears: loan?.arrears ?? true,
    combine_first_payment: loan?.combine_first_payment ?? false,
    automatic: loan?.automatic ?? false,
    gift_mode: (loan?.gift_mode || 'none') as GiftMode,
    terms: loan?.terms || '',
    share: loan?.share ?? 50,
    catch_up: false,
    retroactive: false,
})
const years = ref(!(f.months % 12))
const duration = computed({
    get: () => (years.value ? f.months / 12 : f.months),
    set: (n: number) => {
        f.months = n * (years.value ? 12 : 1)
    },
})
const bank = computed(() => f.kind === 'bank')
const partialMonth = computed(() => f.start && !f.start.endsWith('-01'))
const combined = computed(() => Boolean(partialMonth.value && f.combine_first_payment))
const recalculate = computed(() => loan && combined.value !== loan.combine_first_payment)
const deferredCredit = computed(() =>
    loan ? loan.depot_settlement === 'next' : f.depot && f.depotMode === 'full' && f.settlement === 'next',
)
const roleList = ['borrower', 'lender'] as const
const people = (r: Role) => (r === 'borrower' ? f.borrowers : f.lenders)
const locked = (r: Role, i: number) => {
    const p = loan?.participants.filter((m) => m.role === r)[i]
    return p?.linked && !p.self
}
function setKind(k: 'bank' | 'family') {
    if (k === f.kind) return
    f.kind = k
    f.name = bank.value ? 'Bankhypotheek' : 'Familiehypotheek'
    f.lenders = ['']
    f.gift_mode = 'none'
    f.depotMode = bank.value ? 'full' : 'drawn'
    f.settlement = bank.value ? 'next' : 'direct'
}
function submit() {
    if (step.value === 1) {
        step.value = 2
        return
    }
    const amount = cents(f.principal)
    save(
        loan ? 'loans/' + loan.id : 'loans',
        {
            ...f,
            combine_first_payment: combined.value,
            rate: cents(f.rate),
            principal: amount,
            initial_draw: f.depot ? amount - cents(f.depotTotal) : amount,
            depot_mode: f.depotMode,
            depot_settlement: f.settlement,
            depot_rate: f.depot ? cents(f.depotRate) : 0,
        },
        recalculate.value
            ? 'Betalingen vanaf de startdatum herberekend'
            : loan
              ? 'Afspraken bijgewerkt'
              : 'Hypotheek toegevoegd',
        (result) => {
            if (loan) return
            history.pushState(
                null,
                '',
                '#' +
                    (user.value?.demo ? 'demo/' : '') +
                    (f.depot ? 'bouwdepots/' : 'hypotheken/') +
                    result.id,
            )
            readHash()
            if (!bank.value) openModal('share', result.id)
        },
    )
}
const firstBill = computed(() => {
    const d = new Date(f.start + 'T12:00:00')
    if (!f.start || !f.day) return ''
    d.setDate(1)
    if (combined.value) d.setMonth(d.getMonth() + 1)
    if (f.arrears) d.setMonth(d.getMonth() + 1)
    d.setDate(Math.min(f.day, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()))
    return new Date(Math.max(+d, +new Date(f.start + 'T12:00:00'))).toLocaleDateString('nl-NL', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    })
})
</script>
<template>
    <form class="formstack" @submit.prevent="submit">
        <template v-if="!loan && step === 1">
            <div class="segments wide" v-if="role === 'borrower'">
                <button type="button" :class="{ chosen: !bank }" @click="setKind('family')">
                    <House />Familie
                </button>
                <button type="button" :class="{ chosen: bank }" @click="setKind('bank')">
                    <Landmark />Bank
                </button>
            </div>
            <p class="notice row" v-if="bank">
                <LockKeyhole :size="18" />Alleen jij en je gekoppelde partner zien dit bankdeel.
            </p>
            <small v-if="bank"
                >Voor een lopende hypotheek kun je de actuele restschuld en resterende looptijd invullen. Kies
                dan als startdatum de eerste maand die je hier wilt bijhouden.</small
            >
            <label>Naam hypotheek of leningdeel<input required v-model.trim="f.name" maxlength="90" /></label>
            <div class="formgrid">
                <label
                    >Hoofdsom (€)<input
                        type="number"
                        step=".01"
                        min="1"
                        max="100000000"
                        required
                        v-model="f.principal"
                        placeholder="100000"
                        inputmode="decimal"
                /></label>
                <label
                    >Jaarrente (%)<input
                        type="number"
                        step=".01"
                        min="0"
                        max="30"
                        required
                        v-model="f.rate"
                        placeholder="3,50"
                        inputmode="decimal"
                /></label>
                <label
                    >Aflosvorm<select v-model="f.method">
                        <option v-for="(label, k) in methods" :value="k">{{ label }}</option>
                    </select></label
                >
                <label
                    >Looptijd
                    <div class="inlineinput">
                        <input
                            type="number"
                            min="1"
                            :max="years ? 50 : 600"
                            required
                            v-model.number="duration"
                        /><select
                            aria-label="Eenheid"
                            :value="years ? 'years' : 'months'"
                            @change="years = ($event.target as HTMLSelectElement).value === 'years'"
                        >
                            <option value="years">jaar</option>
                            <option value="months">mnd</option>
                        </select>
                    </div></label
                >
                <label
                    >Startdatum<input
                        type="date"
                        v-model="f.start"
                        required
                        min="1900-01-01"
                        max="2199-12-31"
                /></label>
                <label
                    >Leendoel<select v-model="f.purpose">
                        <option>Aankoop eigen woning</option>
                        <option>Verbouwing of onderhoud</option>
                        <option>Oversluiten</option>
                        <option>Overig</option>
                    </select></label
                >
            </div>
            <label class="check"
                ><input type="checkbox" v-model="f.depot" />Dit leningdeel heeft een bouwdepot</label
            >
            <DepotFields
                v-if="f.depot"
                :principal="f.principal"
                v-model:total="f.depotTotal"
                v-model:mode="f.depotMode"
                v-model:settlement="f.settlement"
                v-model:rate="f.depotRate"
            />
            <button class="primary">Verder naar afspraken</button>
        </template>
        <template v-else>
            <label v-if="loan"
                >Naam hypotheek of leningdeel<input required v-model.trim="f.name" maxlength="90"
            /></label>
            <div class="formgrid people">
                <div v-for="r in roleList" :key="r">
                    <label v-for="(_, i) in people(r)" :key="i"
                        >{{ r === 'borrower' ? 'Leningnemer' : bank ? 'Naam bank' : 'Geldgever'
                        }}{{ i ? ' 2' : f.role === r ? ' (jij)' : '' }}
                        <span class="row"
                            ><input
                                v-model.trim="people(r)[i]"
                                required
                                maxlength="100"
                                :readonly="locked(r, i)"
                                :placeholder="bank && r === 'lender' ? 'Naam bank' : 'Volledige naam'" />
                            <button
                                type="button"
                                v-if="i && !locked(r, i)"
                                class="plain"
                                aria-label="Tweede naam verwijderen"
                                @click="people(r).pop()"
                            >
                                <X :size="16" /></button
                        ></span>
                    </label>
                    <button
                        type="button"
                        class="link"
                        v-if="people(r).length === 1 && !(bank && r === 'lender')"
                        @click="people(r).push('')"
                    >
                        <Plus :size="15" />Tweede naam
                    </button>
                </div>
            </div>
            <small>Deze namen komen op de documenten. Je partner koppel je via Instellingen.</small>
            <label v-if="f.borrowers.length === 2"
                >Draagplicht eerste leningnemer (%)<input
                    v-model.number="f.share"
                    type="number"
                    min="0"
                    max="100"
                    required
            /></label>
            <div class="formgrid">
                <label
                    >Betaaldag<input v-model.number="f.day" type="number" min="1" max="31" required
                /></label>
                <label
                    >Termijn van<select v-model="f.arrears">
                        <option :value="true">Vorige maand</option>
                        <option :value="false">Dezelfde maand</option>
                    </select></label
                >
            </div>
            <template v-if="partialMonth">
                <label class="check">
                    <input type="checkbox" v-model="f.combine_first_payment" />
                    Startmaand en eerste volledige maand samen betalen
                </label>
                <small v-if="combined">
                    De eerste termijn valt op {{ firstBill }}. Voor de startmaand betaal je dan alleen rente
                    over de werkelijke dagen. Daarna rekenen we met 30 dagen per maand en 360 dagen per jaar.
                    <template v-if="deferredCredit">
                        De depotvergoedingen van beide maanden worden samen verrekend bij de
                        {{ f.arrears ? 'eerste' : 'tweede' }} betaling.
                    </template>
                </small>
                <small v-if="recalculate" class="notice">
                    Bij opslaan berekent Familiehypotheek het schema en alle onbevestigde automatische betalingen
                    opnieuw vanaf de startdatum. Handmatige en bevestigde betalingen blijven staan.
                </small>
            </template>
            <label class="check"
                ><input type="checkbox" v-model="f.automatic" />Maandbetalingen automatisch registreren</label
            >
            <small v-if="f.automatic"
                >Elke maand op dag {{ f.day }}.
                {{
                    !loan
                        ? (combined ? '' : 'De eerste boeking valt op ' + firstBill + '. ') +
                          'Ook eerdere termijnen worden ingevuld.'
                        : ''
                }}
                Controleer boekingen met je bankafschrift. Familiehypotheek maakt geen geld over.</small
            >
            <small v-else>Je voert elke maandbetaling zelf in. Extra aflossen kan altijd.</small>
            <label class="check" v-if="loan && !loan.automatic && f.automatic"
                ><input type="checkbox" v-model="f.catch_up" />Eerdere openstaande termijnen ook
                invullen</label
            >
            <template v-if="!bank">
                <label
                    >Afspraak over terugschenken<select v-model="f.gift_mode">
                        <option v-for="(label, k) in giftModes" :value="k">{{ label }}</option>
                    </select></label
                >
                <small v-if="f.gift_mode === 'both' || f.gift_mode === 'principal'"
                    >Ook extra aflossingen tellen mee voor deze afspraak.</small
                >
                <label class="check" v-if="loan && loan.gift_mode !== f.gift_mode"
                    ><input type="checkbox" v-model="f.retroactive" />Ook toepassen op alle eerdere
                    betalingen</label
                >
            </template>
            <details>
                <summary>Adres, leningnummer en aanvullende afspraken</summary>
                <div class="formstack">
                    <label>Woningadres<input v-model="f.address" maxlength="180" /></label
                    ><label>Leningnummer<input v-model="f.reference" maxlength="60" /></label>
                    <label
                        >Aanvullende leenafspraken<textarea
                            v-model="f.terms"
                            maxlength="2000"
                            rows="3"
                            placeholder="Bijvoorbeeld rentevaste periode en voorwaarden voor extra aflossen"
                        ></textarea>
                    </label>
                </div>
            </details>
            <div class="actions end">
                <button type="button" v-if="!loan" class="secondary" @click="step = 1">Terug</button>
                <button class="primary" :disabled="busy">
                    {{ loan ? 'Afspraken opslaan' : 'Hypotheek toevoegen' }}
                </button>
            </div>
        </template>
    </form>
</template>

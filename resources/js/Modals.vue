<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import { X, Copy, Check, Trash2, Link2, CalendarDays, UserRound } from 'lucide-vue-next'
import {
    type Row,
    modal,
    closeModal,
    error,
    busy,
    selected as loan,
    focusPeriod,
    entry,
    invite,
    openModal,
    euro,
    month,
    displayDate,
    save,
    description,
    api,
    run,
    refresh,
    go,
    next,
    currentRate,
    cents,
    pending,
    overdue,
    loans,
    all,
    role,
    roleNames,
    user,
    invitationInfo,
    inspectInvitation,
} from './portal'
import Account from './Account.vue'
import TwoFactorForm from './TwoFactorForm.vue'
import GiftPeriod from './GiftPeriod.vue'
import DepotForm from './DepotForm.vue'
import LoanForm from './LoanForm.vue'
import EntryForm from './EntryForm.vue'
const titles = {
    login: 'Inloggen',
    register: 'Account aanmaken',
    profile: 'Account bewerken',
    setup: 'Tweestapsverificatie',
    replace: 'Nieuwe herstelcodes',
    disable: 'Tweestapsverificatie uitschakelen',
    new: 'Hypotheek toevoegen',
    edit: 'Afspraken bewerken',
    payment: 'Betaling toevoegen',
    extra: 'Betaling toevoegen',
    gift: 'Schenking toevoegen',
    draw: 'Opname toevoegen',
    entry: 'Transactie',
    depot: 'Bouwdepot instellen',
    amend: 'Registratie aanpassen',
    share: 'Toegang beheren',
    join: 'Uitnodiging',
    confirm: 'Betalingen controleren',
    changes: 'Afspraken doorrekenen',
    alerts: 'Meldingen',
    delete: 'Hypotheek verwijderen',
    partner: 'Mijn partner',
}
const box = ref<HTMLDialogElement>(),
    remove = ref(false),
    code = ref(invite.value),
    link = ref(''),
    copied = ref(false),
    revoke = ref(0)
const giftPeriod = ref(entry.value?.gift_period || '')
function updateGift() {
    save(
        'loans/' + loan.value!.id + '/entries/' + entry.value!.id + '/gift-period',
        { gift_period: giftPeriod.value || null },
        'Maand bijgewerkt',
        undefined,
        'PATCH',
    )
}
const person = ref('')
const consent = ref(false)
const given = computed(() => code.value.split('code=').pop()!.trim())
const info = computed(() => (given.value === invite.value ? invitationInfo.value : null))
function partnerLink() {
    run(async () => {
        const result = await api('partner', { action: 'invite' })
        link.value = location.origin + location.pathname + '#uitnodiging?code=' + result.code
        copied.value = false
        await refresh()
    })
}
const unverified = computed(() =>
    pending.value.filter(
        ({ loan: part, item }) =>
            part.id === loan.value?.id && (!focusPeriod.value || item.date.slice(0, 7) <= focusPeriod.value),
    ),
)
onMounted(() => {
    box.value?.showModal()
    document.body.classList.add('locked')
})
onBeforeUnmount(() => {
    document.body.classList.remove('locked')
})
function createLink(personId: number, name: string) {
    run(async () => {
        const result = await api('loans/' + loan.value!.id + '/access', {
            participant: personId,
            action: 'invite',
        })
        link.value = location.origin + location.pathname + '#uitnodiging?code=' + result.code
        person.value = name
        copied.value = false
        await refresh()
    })
}
async function copy() {
    try {
        await navigator.clipboard.writeText(link.value)
        copied.value = true
    } catch {
        error.value = 'Selecteer en kopieer de link in het tekstveld.'
    }
}
const terms = loan.value?.schedule.filter((r) => !r.paid && r.amount) || []
const months = ref(terms.length),
    rate = ref(loan.value ? currentRate(loan.value) / 100 : 0),
    pause = ref(0)
const projection = ref<{ next: Row; after: Row; end: string; interest: number }>()
function simulate(apply = false) {
    const payload = { months: months.value, rate: cents(rate.value), pause: pause.value, apply }
    const url = 'loans/' + loan.value!.id + '/change'
    if (apply) return save(url, payload, 'Nieuwe afspraken vastgelegd')
    run(async () => (projection.value = await api(url, payload)))
}
function accept() {
    if (!info.value) return run(() => inspectInvitation(given.value))
    const pair = info.value.partner
    save(
        pair ? 'partner/accept' : 'join',
        { code: given.value, consent: consent.value },
        pair ? 'Jullie accounts zijn gekoppeld' : 'Je hebt nu toegang tot de lening',
        (res) => {
            invite.value = ''
            invitationInfo.value = null
            if (location.hash.startsWith('#uitnodiging')) history.replaceState(null, '', location.pathname)
            if (pair) {
                role.value = loans.value[0]?.role || all.value[0]?.role || role.value
                go('overzicht')
            } else {
                role.value = res.role
                go('hypotheken', res.id)
            }
        },
    )
}
</script>
<template>
    <dialog
        ref="box"
        @cancel.prevent="closeModal"
        @click="$event.target === box && closeModal()"
        :class="{ large: modal === 'new' || modal === 'edit' }"
        aria-labelledby="modal-heading"
    >
        <div class="dialog-body" v-if="modal">
            <div class="section-title">
                <h2 id="modal-heading">{{ titles[modal] }}</h2>
                <button class="plain" @click="closeModal" aria-label="Sluiten"><X :size="21" /></button>
            </div>
            <Account v-if="modal === 'register' || modal === 'login' || modal === 'profile'" :mode="modal" />
            <TwoFactorForm
                v-else-if="modal === 'setup' || modal === 'replace' || modal === 'disable'"
                :action="modal"
            />
            <LoanForm v-else-if="modal === 'new' || modal === 'edit'" />
            <DepotForm v-else-if="modal === 'depot' && loan" :loan="loan" />
            <EntryForm v-else-if="['payment', 'extra', 'gift', 'draw', 'amend'].includes(modal)" />
            <form v-else-if="modal === 'join'" class="formstack" @submit.prevent="accept">
                <template v-if="!info">
                    <p>
                        Plak de persoonlijke link die je van je partner of de beheerder van de hypotheek hebt
                        ontvangen.
                    </p>
                    <label
                        >Link of uitnodigingscode<input v-model.trim="code" required minlength="48"
                    /></label>
                </template>
                <template v-else-if="info.partner">
                    <p>
                        <b>{{ info.name }}</b> ({{ info.email }}) wil jullie accounts koppelen als partners.
                    </p>
                    <p class="notice">
                        Jullie krijgen allebei toegang tot alle bestaande én nieuwe leningen van elkaar,
                        inclusief de bankhypotheken, betalingen en documenten.
                    </p>
                    <label class="check"
                        ><input type="checkbox" v-model="consent" required />Ik herken mijn partner en wil
                        deze gegevens delen.</label
                    >
                </template>
                <p v-else>
                    <b>{{ info.name }}</b> nodigt je uit als
                    {{ info.role === 'lender' ? 'geldgever' : 'leningnemer' }} voor <b>{{ info.loan }}</b
                    >. Alleen deze lening wordt gedeeld met jou en je eventuele gekoppelde partner.
                </p>
                <button class="primary" :disabled="busy">
                    {{
                        !info
                            ? 'Uitnodiging bekijken'
                            : info.partner
                              ? 'Accounts koppelen'
                              : 'Uitnodiging accepteren'
                    }}
                </button>
            </form>
            <div v-else-if="modal === 'partner' && user" class="formstack">
                <template v-if="user.partner">
                    <p>
                        Je bent gekoppeld aan <b>{{ user.partner }}</b
                        >. Als je ontkoppelt, verliezen jullie allebei direct de toegang via de ander.
                        Leningen, namen en betalingen blijven bewaard.
                    </p>
                    <button v-if="!remove" class="link red" @click="remove = true">
                        Partner ontkoppelen
                    </button>
                    <button
                        v-else
                        class="danger"
                        @click="
                            save('partner', { action: 'unlink' }, 'Accounts ontkoppeld', () =>
                                go('instellingen'),
                            )
                        "
                    >
                        Ontkoppeling bevestigen
                    </button>
                </template>
                <template v-else>
                    <p>
                        Je kunt één partner koppelen. Zodra je partner accepteert, delen jullie alle bestaande
                        en nieuwe leningen, inclusief bankhypotheken, betalingen en documenten.
                    </p>
                    <p class="notice">
                        Deel de link alleen met je partner. Deze is één keer te gebruiken en verloopt na 7
                        dagen. Een nieuwe link maakt de vorige ongeldig.
                    </p>
                    <p v-if="user.demo">
                        Deze demo is alleen voor fictieve gegevens. Gebruik eigen accounts voor jullie
                        koppeling.
                    </p>
                    <template v-if="link">
                        <label
                            >Persoonlijke uitnodigingslink<input
                                readonly
                                :value="link"
                                @click="($event.target as HTMLInputElement).select()"
                        /></label>
                        <button class="primary" @click="copy">
                            <Copy :size="17" />{{ copied ? 'Gekopieerd' : 'Link kopiëren' }}
                        </button>
                    </template>
                    <button v-else class="primary" @click="partnerLink" :disabled="busy">
                        <Link2 />{{ user.invited ? 'Nieuwe link maken' : 'Uitnodigingslink maken' }}
                    </button>
                    <button
                        v-if="user.invited"
                        class="link red"
                        @click="save('partner', { action: 'cancel' }, 'Uitnodiging ingetrokken')"
                    >
                        Uitnodiging intrekken
                    </button>
                </template>
            </div>
            <div v-else-if="modal === 'alerts'" class="formstack">
                <template v-if="pending.length">
                    <p>
                        {{
                            pending.length === 1
                                ? 'Er staat één automatische betaling klaar voor controle.'
                                : pending.length + ' automatische betalingen wachten op controle.'
                        }}
                    </p>
                    <button class="secondary" @click="go('transacties')">Betalingen bekijken</button>
                </template>
                <template v-if="overdue.length"
                    ><p>
                        {{
                            overdue.length === 1
                                ? 'Er staat één termijn open.'
                                : overdue.length + ' termijnen staan nog open.'
                        }}
                    </p>
                    <button
                        v-for="due in overdue.slice(0, 4)"
                        class="link"
                        @click="openModal('payment', due.loan.id, 0, due.row.period)"
                    >
                        {{ due.loan.name }} · {{ month(due.row.period) }}
                    </button>
                </template>
                <p v-if="!overdue.length && !pending.length" class="notice row">
                    <Check />Je bent helemaal bij.
                </p>
                <template v-for="l in loans"
                    ><div class="row" v-if="next(l)">
                        <CalendarDays :size="19" />
                        <div class="grow">
                            {{ l.name }}<small>{{ displayDate(next(l)!.date, true) }}</small>
                        </div>
                        <b>{{ euro(next(l)!.net_amount) }}</b>
                    </div></template
                >
            </div>
            <div class="formstack" v-else-if="modal === 'entry' && entry && loan">
                <p class="muted">{{ loan.name }} · {{ displayDate(entry.date, true) }}</p>
                <div class="spread">
                    <b>{{ description(entry) }}</b>
                    <h2>{{ euro(entry.net_amount) }}</h2>
                </div>
                <div v-if="entry.period" class="facts">
                    <div><small>Termijn</small>{{ month(entry.period) }}</div>
                    <div><small>Registratie</small>{{ entry.automatic ? 'Automatisch' : 'Handmatig' }}</div>
                    <div><small>Rente</small>{{ euro(entry.interest) }}</div>
                    <div><small>Aflossing</small>{{ euro(entry.amount - entry.interest) }}</div>
                </div>
                <div v-if="entry.period && loan.depot_mode === 'full'" class="facts">
                    <div><small>Brutotermijn</small>{{ euro(entry.amount) }}</div>
                    <div><small>Depotvergoeding</small>{{ euro(0 - entry.depot_credit) }}</div>
                    <div>
                        <small>Rente na vergoeding</small>{{ euro(entry.interest - entry.depot_credit) }}
                    </div>
                    <div>
                        <small>Betaling na vergoeding</small><b>{{ euro(entry.net_amount) }}</b>
                    </div>
                </div>
                <p v-if="entry.note">{{ entry.note }}</p>
                <template v-if="entry.kind === 'gift'">
                    <template v-if="entry.can_delete">
                        <GiftPeriod v-model="giftPeriod" :loan="loan" />
                        <button
                            class="primary"
                            :disabled="busy"
                            v-if="giftPeriod !== (entry.gift_period || '')"
                            @click="updateGift"
                        >
                            Maand opslaan
                        </button>
                    </template>
                    <p v-else>{{ entry.gift_period ? month(entry.gift_period) : 'Automatisch verdeeld' }}</p>
                </template>
                <button
                    v-if="
                        (entry.kind === 'draw' || entry.kind === 'payment') &&
                        (entry.can_delete || !entry.confirmed)
                    "
                    class="link"
                    @click="openModal('amend', loan.id, entry.id)"
                >
                    Datum of bedrag aanpassen
                </button>
                <template v-if="!entry.confirmed">
                    <p class="notice">
                        Controleer de betaaldatum en bedragen met je bankafschrift vóór bevestiging.
                    </p>
                    <button
                        class="primary"
                        @click="
                            save('loans/' + loan.id + '/confirm', { ids: [entry.id] }, 'Betaling bevestigd')
                        "
                    >
                        Betaling bevestigen
                    </button>
                </template>
                <template v-if="entry.can_delete">
                    <button v-if="!remove" class="link red" @click="remove = true">
                        <Trash2 :size="16" />Registratie verwijderen
                    </button>
                    <div v-else class="notice">
                        <p>
                            Deze registratie verdwijnt voor alle deelnemers.
                            {{
                                entry.period ? 'Je kunt deze termijn daarna handmatig opnieuw invoeren.' : ''
                            }}
                        </p>
                        <button
                            class="danger"
                            @click="
                                save(
                                    'loans/' + loan.id + '/entries/' + entry.id,
                                    {},
                                    'Registratie verwijderd',
                                    undefined,
                                    'DELETE',
                                )
                            "
                        >
                            Definitief verwijderen
                        </button>
                    </div>
                </template>
            </div>
            <div v-else-if="modal === 'confirm' && loan" class="formstack">
                <p>
                    Controleer de bedragen en de betaaldatums met je bankafschriften. Je bevestigt alle
                    onderstaande termijnen van {{ loan.name }} voor het jaaroverzicht.
                </p>
                <div class="scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Betaaldatum</th>
                                <th>Rente</th>
                                <th v-if="loan.depot_mode === 'full'">Vergoeding</th>
                                <th>{{ loan.depot_mode === 'full' ? 'Na vergoeding' : 'Bedrag' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="a in unverified">
                                <td>{{ displayDate(a.item.date) }}</td>
                                <td>{{ euro(a.item.interest) }}</td>
                                <td v-if="loan.depot_mode === 'full'">{{ euro(a.item.depot_credit) }}</td>
                                <td>{{ euro(a.item.net_amount) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <button
                    class="primary"
                    @click="
                        save(
                            'loans/' + loan.id + '/confirm',
                            { ids: unverified.map((x) => x.item.id) },
                            'Betaling gecontroleerd',
                        )
                    "
                >
                    {{
                        unverified.length === 1
                            ? 'Deze betaling klopt'
                            : 'Alle ' + unverified.length + ' betalingen kloppen'
                    }}
                </button>
            </div>
            <div v-else-if="modal === 'share' && loan" class="formstack">
                <p v-if="loan.kind === 'family'">
                    Nodig de {{ loan.role === 'borrower' ? 'geldgever' : 'leningnemer' }} uit. De ontvanger en
                    diens gekoppelde partner krijgen toegang tot deze lening. De persoonlijke link is één keer
                    binnen 7 dagen te gebruiken.
                </p>
                <p v-else>Je bankhypotheek is alleen toegankelijk voor jou en je gekoppelde partner.</p>
                <p class="notice" v-if="user?.demo">
                    Demo-uitnodigingen werken alleen met een ander demo-account. Maak voor je familie een
                    eigen account aan.
                </p>
                <div
                    class="row"
                    v-for="p in loan.participants.filter(
                        (p) => p.primary && (p.role === 'borrower' || loan?.kind === 'family'),
                    )"
                >
                    <UserRound :size="19" />
                    <div class="grow">
                        <b>{{ p.name }}</b
                        ><small
                            >{{ roleNames[p.role] }} ·
                            {{
                                p.self
                                    ? 'Jij'
                                    : p.linked
                                      ? 'Gekoppeld'
                                      : p.invited
                                        ? 'Uitgenodigd'
                                        : 'Geen account'
                            }}</small
                        >
                    </div>
                    <button v-if="!p.linked" class="link" @click="createLink(p.id, p.name)">
                        {{ p.invited ? 'Nieuwe link' : 'Uitnodigen' }}
                    </button>
                    <template v-if="!p.owner && (p.linked || p.invited)">
                        <button class="link red" v-if="revoke !== p.id" @click="revoke = p.id">
                            Intrekken
                        </button>
                        <button
                            v-else
                            class="danger"
                            @click="
                                save(
                                    'loans/' + loan.id + '/access',
                                    { participant: p.id, action: 'revoke' },
                                    'Toegang ingetrokken',
                                )
                            "
                        >
                            Bevestigen
                        </button>
                    </template>
                </div>
                <div v-if="link" class="notice formstack">
                    <label
                        >Link voor {{ person
                        }}<input
                            readonly
                            :value="link"
                            @click="($event.target as HTMLInputElement).select()" /></label
                    ><button class="secondary" @click="copy">
                        <Copy :size="17" />{{ copied ? 'Gekopieerd' : 'Link kopiëren' }}
                    </button>
                </div>
                <button class="link" @click="openModal('partner')">
                    {{ user?.partner ? 'Gekoppeld aan ' + user.partner : 'Mijn partner uitnodigen' }}
                </button>
                <button class="link" @click="openModal('edit', loan.id)">Namen of partners wijzigen</button>
            </div>
            <form
                v-else-if="modal === 'changes' && loan"
                class="formstack"
                @submit.prevent="simulate()"
                @input="projection = undefined"
            >
                <p>
                    Bereken het effect vanaf de eerste openstaande termijn. Tijdens een aflossingspauze blijft
                    de rente verschuldigd. Controleer vooraf de fiscale gevolgen.
                </p>
                <label
                    >Nieuwe jaarrente (%)<input
                        type="number"
                        step=".01"
                        min="0"
                        max="30"
                        v-model="rate"
                        required
                /></label>
                <label
                    >Resterende looptijd (maanden)<input
                        type="number"
                        min="1"
                        max="600"
                        v-model="months"
                        required
                /></label>
                <label
                    >Aflossingspauze (maanden)<input
                        type="number"
                        min="0"
                        :max="months - 1"
                        v-model="pause"
                        required
                /></label>
                <button class="secondary" :disabled="busy">Opnieuw berekenen</button>
                <div class="notice" v-if="projection">
                    <p>
                        Vanaf {{ month(projection.next.period) }} betaal je
                        {{ euro(projection.next.net_amount) }} per maand.
                        <template v-if="pause"
                            >Na de pauze wordt dat {{ euro(projection.after.net_amount) }}.</template
                        >
                    </p>
                    <p>
                        Resterende rente {{ euro(projection.interest) }} · Laatste betaling
                        {{ displayDate(projection.end) }}
                    </p>
                    <button type="button" class="primary" v-if="loan.owner" @click="simulate(true)">
                        Nieuwe afspraken toepassen
                    </button>
                </div>
            </form>
            <div class="formstack" v-else-if="modal === 'delete' && loan">
                <p>
                    Je verwijdert {{ loan.name }} inclusief alle betalingen en schenkingen. Dit is
                    onomkeerbaar.
                </p>
                <button
                    class="danger"
                    @click="
                        save('loans/' + loan.id, {}, 'Hypotheek verwijderd', () => go('hypotheken'), 'DELETE')
                    "
                >
                    Hypotheek definitief verwijderen
                </button>
            </div>
            <div v-if="error" role="alert" class="error">{{ error }}</div>
        </div>
    </dialog>
</template>

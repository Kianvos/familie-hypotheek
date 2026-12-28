import { computed, ref, shallowRef } from 'vue'
export type Role = 'borrower' | 'lender'
export type Method = 'linear' | 'annuity' | 'interest'
export type GiftMode = 'none' | 'interest' | 'principal' | 'both'
export type EntryKind = 'payment' | 'extra' | 'gift' | 'draw'
export type User = {
    name: string
    email: string
    role: Role
    demo: boolean
    partner: string | null
    invited: boolean
    two_factor: boolean
    recovery_remaining: number
    recent_recovery: boolean
}
export type Member = {
    id: number
    name: string
    role: Role
    linked: boolean
    invited: boolean
    self: boolean
    owner: boolean
    primary: boolean
}
export type Row = {
    period: string
    date: string
    amount: number
    net_amount: number
    depot_credit: number
    interest: number
    balance: number
    rate: number
    paid: boolean
    paused: boolean
    payment_status: 'scheduled' | 'open' | 'paid' | 'review' | 'none'
    calculated_interest: number
    carried_interest: number | null
    calculated_credit: number
    depot_balance: number
    depot_earned: number
    credited_at: string | null
    settles_at: string | null
    payment_id: number | null
    gift_target: number
    extra_target: number
    gifted: number
    gifts: { id: number; amount: number }[]
}
export type Entry = {
    id: number
    kind: EntryKind
    amount: number
    net_amount: number
    interest: number
    period: string | null
    depot_credit: number
    gift_period: string | null
    date: string
    note: string | null
    confirmed: boolean
    automatic: boolean
    can_delete: boolean
    gift_mode: GiftMode
}
export type Loan = {
    id: number
    name: string
    kind: 'family' | 'bank'
    role: Role
    owner: boolean
    address: string | null
    purpose: string
    reference: string | null
    principal: number
    initial_draw: number
    depot_total: number
    depot_remaining: number
    depot_available: number
    depot_held: number
    depot_settlement: 'direct' | 'next'
    depot_used: number
    depot_mode: 'drawn' | 'full'
    depot_rate: number
    months: number
    rate: number
    method: Method
    start: string
    day: number
    arrears: boolean
    combine_first_payment: boolean
    automatic: boolean
    gift_mode: GiftMode
    terms: string | null
    share: number
    participants: Member[]
    balance: number
    balance_history: { period: string; balance: number; extra: number; draw: number }[]
    drawn: number
    agreed: number
    given: number
    entries: Entry[]
    schedule: Row[]
}
type State = { user: User | null; loans: Loan[]; csrf: string; today: string; preview: boolean }
export type Modal =
    | 'login'
    | 'register'
    | 'new'
    | 'edit'
    | 'payment'
    | 'extra'
    | 'gift'
    | 'draw'
    | 'depot'
    | 'amend'
    | 'entry'
    | 'share'
    | 'join'
    | 'confirm'
    | 'changes'
    | 'alerts'
    | 'delete'
    | 'profile'
    | 'setup'
    | 'replace'
    | 'disable'
    | 'partner'
export const roleNames = { borrower: 'Leningnemer', lender: 'Geldgever' }
export const methods = { annuity: 'Annuïtair', linear: 'Lineair', interest: 'Aflossingsvrij' }
export const giftModes = {
    none: 'Geen schenking',
    interest: 'Alleen rente',
    principal: 'Alleen aflossing',
    both: 'Rente en aflossing',
}
export const kinds = {
    payment: 'Maandbetaling',
    extra: 'Extra aflossing',
    gift: 'Schenking',
    draw: 'Opname bouwdepot',
}
export const user = shallowRef<User | null>(null),
    all = shallowRef<Loan[]>([])
export const role = ref<Role>('borrower'),
    today = ref(''),
    ready = ref(false)
export const loans = computed(() => all.value.filter((l) => l.role === role.value))
export const family = computed(() => loans.value.filter((l) => l.kind === 'family'))
export const page = ref('overzicht'),
    detailId = ref(0)
export const authPage = ref(''),
    demoEnabled = ref(false),
    demoPath = ref(false),
    transactions = ref(false)
export const detail = computed(() => loans.value.find((l) => l.id === detailId.value))
export const modal = ref<Modal | null>(null),
    focusId = ref(0),
    entryId = ref(0),
    focusPeriod = ref('')
export const selected = computed(() => loans.value.find((l) => l.id === focusId.value))
export const entry = computed(() => selected.value?.entries.find((e) => e.id === entryId.value))
export const busy = ref(false),
    error = ref(''),
    toast = ref(''),
    hidden = ref(false)
export const loanFilter = ref(0)
export const activity = computed(() =>
    loans.value
        .flatMap((loan) => loan.entries.map((item) => ({ loan, item })))
        .sort((a, b) => b.item.date.localeCompare(a.item.date) || b.item.id - a.item.id),
)
export const pending = computed(() => activity.value.filter((x) => !x.item.confirmed))
export const openCount = (loan: Loan) => overdue.value.filter((x) => x.loan.id === loan.id).length
export const pendingCount = (loan: Loan) => pending.value.filter((x) => x.loan.id === loan.id).length
export const overdue = computed(() =>
    loans.value.flatMap((loan) =>
        loan.schedule
            .filter((r) => !r.paid && r.amount && r.date <= today.value)
            .map((row) => ({ loan, row })),
    ),
)
export const next = (l: Loan) => l.schedule.find((r) => !r.paid && r.date > today.value && r.amount > 0)
export const names = (l: Loan, r: Role) =>
    l.participants
        .filter((p) => p.role === r)
        .map((p) => p.name)
        .join(' & ')
export const otherParty = (l: Loan) => names(l, l.role === 'borrower' ? 'lender' : 'borrower')
export const loanLabel = (l: Loan) =>
    l.name +
    (l.reference
        ? ' · ' + l.reference
        : loans.value.filter((x) => x.name === l.name).length > 1
          ? ' · ' + otherParty(l) + ' · #' + l.id
          : '')
export const percent = (n: number) => n.toLocaleString('nl-NL', { maximumFractionDigits: 1 }) + '%'
export const rate = (n: number) =>
    (n / 100).toLocaleString('nl-NL', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '%'
export const currentRate = (l: Loan) => next(l)?.rate ?? l.schedule.at(-1)?.rate ?? l.rate
export const outstanding = (l: Loan) => Math.max(l.agreed - l.given, 0)
export const sum = (items: Loan[], fn: (l: Loan) => number) => items.reduce((a, l) => a + fn(l), 0)
const currency = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' })
const rounded = new Intl.NumberFormat('nl-NL', {
    style: 'currency',
    currency: 'EUR',
    maximumFractionDigits: 0,
    minimumFractionDigits: 0,
})
export const euro = (n: number, whole = false) =>
    hidden.value ? '€ •••••' : (whole ? rounded : currency).format(n / 100)
export const cents = (n: string | number) => Math.round(Number(String(n).replace(',', '.')) * 100)
export const displayDate = (d: string, full = false) =>
    new Date(d + 'T12:00:00')
        .toLocaleDateString('nl-NL', { day: 'numeric', month: full ? 'long' : 'short', year: 'numeric' })
        .replace('.', '')
export const month = (d: string) =>
    new Date(d.slice(0, 7) + '-01T12:00:00').toLocaleDateString('nl-NL', { month: 'long', year: 'numeric' })
export const initials = (name: string) =>
    name
        .split(' ')
        .filter((_, i, a) => !i || i === a.length - 1)
        .map((s) => s[0])
        .join('')
        .toUpperCase()
export const description = (e: Entry) =>
    e.kind === 'gift' ? (role.value === 'lender' ? 'Schenking gedaan' : 'Schenking ontvangen') : kinds[e.kind]
export const isIncome = (e: Entry) =>
    (['gift', 'draw'].includes(e.kind) || e.net_amount < 0) === (role.value === 'borrower')
export const invite = ref(new URLSearchParams(location.hash.split('?')[1]).get('code') || '')
export const invitationInfo = ref<{
    name: string
    partner: boolean
    role?: Role
    loan?: string
    email?: string
    demo: boolean
} | null>(null)
export async function inspectInvitation(code: string) {
    invitationInfo.value = await api('invitation', { code })
    invite.value = code
}
let csrf = '',
    timeout: number,
    account = ''
export function notify(message: string) {
    toast.value = message
    clearTimeout(timeout)
    timeout = window.setTimeout(() => (toast.value = ''), 3400)
}
export function readHash() {
    const parts = location.hash.slice(1).split('/')
    demoPath.value = parts[0] === 'demo'
    if (demoPath.value) parts.shift()
    const [route, id] = parts
    transactions.value = route === 'transacties'
    const name = transactions.value ? 'betalingen' : route
    authPage.value =
        route === 'inloggen'
            ? 'login'
            : route === 'registreren' || location.hash.startsWith('#uitnodiging?code=')
              ? 'register'
              : ''
    if (!location.hash.startsWith('#uitnodiging?code=')) {
        invite.value = ''
        invitationInfo.value = null
    }
    page.value = [
        'hypotheken',
        'betalingen',
        'bouwdepots',
        'schenkingen',
        'documenten',
        'instellingen',
        'rekentool',
    ].includes(name)
        ? name
        : 'overzicht'
    detailId.value = Number(id) || 0
    loanFilter.value = page.value !== 'hypotheken' ? detailId.value : 0
    closeModal()
    if (location.hash.startsWith('#uitnodiging?code=') && ready.value) {
        invite.value = location.hash.split('code=').pop() || ''
        invitationInfo.value = null
        if (user.value) openModal('join')
    }
    window.scrollTo(0, 0)
}
export function go(name: string, id?: number) {
    const hash = '#' + (user.value?.demo ? 'demo/' : '') + name + (id ? '/' + id : '')
    if (location.hash === hash) readHash()
    else location.hash = hash
}
export function openModal(name: Modal, id = 0, item = 0, period = '') {
    error.value = ''
    focusId.value = id
    entryId.value = item
    focusPeriod.value = period
    modal.value = name
}
export function closeModal() {
    modal.value = null
    error.value = ''
}
const standalone = window.matchMedia('(display-mode: standalone)').matches ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true

export const apiUrl = (path: string) => (standalone ? '/api/pwa/' : '/api/') + path

export async function api(path: string, data?: unknown, method = 'POST') {
    const response = await fetch(apiUrl(path), {
        method: data === undefined ? 'GET' : method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        cache: 'no-store',
        body: data === undefined ? undefined : JSON.stringify(data),
    })
    const info = await response.json().catch(() => ({}))
    if (!response.ok) {
        if (response.status === 419 || response.status === 401) {
            user.value = null
            all.value = []
            modal.value = null
            await refresh()
            throw new Error('Je sessie is verlopen. Log opnieuw in.')
        }
        const messages: Record<number, string> = {
            403: 'Je hebt geen toegang tot deze actie.',
            404: 'Dit onderdeel is niet meer beschikbaar.',
            429: 'Te veel pogingen. Wacht een minuut en probeer het opnieuw.',
            500: 'Opslaan is niet gelukt. Controleer je gegevens en probeer het opnieuw.',
        }
        throw new Error(
            messages[response.status] ||
                Object.values<string[]>(info.errors || {})[0]?.[0] ||
                info.message ||
                'Probeer het opnieuw.',
        )
    }
    if (info.csrf) csrf = info.csrf
    return info
}
export async function refresh(initial = false) {
    const state: State = await api('state')
    demoEnabled.value = state.preview
    if (initial && invite.value) {
        try {
            await inspectInvitation(invite.value)
        } catch {
            invitationInfo.value = null
        }
    }
    if (account !== state.user?.email) {
        account = state.user?.email || ''
        role.value = state.user?.role || 'borrower'
        if (state.loans.length && !state.loans.some((l) => l.role === role.value))
            role.value = state.loans[0].role
        hidden.value = false
    }
    all.value = state.loans
    user.value = state.user
    today.value = state.today
}
export async function run(action: () => Promise<unknown>) {
    if (busy.value) return
    busy.value = true
    error.value = ''
    try {
        await action()
    } catch (e) {
        error.value = !navigator.onLine
            ? 'Geen internetverbinding. Controleer je verbinding en probeer het opnieuw.'
            : e instanceof Error
              ? e.message
              : 'Er ging iets mis.'
    } finally {
        busy.value = false
    }
}
export async function save(
    path: string,
    data: unknown,
    message: string,
    after?: (data: any) => void,
    method = 'POST',
) {
    await run(async () => {
        const result = await api(path, data, method)
        await refresh()
        closeModal()
        if (message) notify(message)
        after?.(result)
    })
}
export async function switchRole(r: Role) {
    if (user.value?.demo) await save('demo', { role: r }, '')
    else role.value = r
    go('overzicht')
}
export const startDemo = () => save('demo', { role: 'borrower' }, '', () => go('overzicht'))
export const logout = () =>
    save('logout', {}, '', () => {
        location.hash = ''
    })

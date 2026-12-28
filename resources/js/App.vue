<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import {
    LayoutDashboard,
    Hammer,
    House,
    ArrowLeftRight,
    Gift,
    Files,
    Calculator,
    Settings,
    Plus,
    Bell,
    Menu,
    X,
    ChevronsUpDown,
    Check,
    LogOut,
    Link2,
} from 'lucide-vue-next'
import {
    user,
    loans,
    all,
    role,
    roleNames,
    initials,
    ready,
    refresh,
    run,
    readHash,
    page,
    detail,
    go,
    modal,
    openModal,
    logout,
    switchRole,
    toast,
    error,
    pending,
    overdue,
    invite,
    busy,
    invitationInfo,
    authPage,
    demoPath,
    loanFilter,
} from './portal'
import HomePage from './HomePage.vue'
import Overview from './Overview.vue'
import Loans from './Loans.vue'
import Bouwdepots from './Bouwdepots.vue'
import Records from './Records.vue'
import Documents from './Documents.vue'
import CalculatorPage from './CalculatorPage.vue'
import Modals from './Modals.vue'
import Account from './Account.vue'
const nav = [
    { id: 'overzicht', label: 'Overzicht', icon: LayoutDashboard },
    { id: 'hypotheken', label: 'Hypotheken', icon: House },
    { id: 'betalingen', label: 'Betalingen', icon: ArrowLeftRight },
    { id: 'bouwdepots', label: 'Bouwdepots', icon: Hammer },
    { id: 'schenkingen', label: 'Schenkingen', icon: Gift },
    { id: 'documenten', label: 'Documenten', icon: Files },
    { id: 'rekentool', label: 'Rekentools', icon: Calculator },
    { id: 'instellingen', label: 'Instellingen', icon: Settings },
]
const mobile = ref(false),
    profile = ref(false)
const guest = computed(() => !user.value || (user.value.demo && !demoPath.value))
const title = computed(() =>
    page.value === 'hypotheken' && detail.value
        ? detail.value.name
        : nav.find((n) => n.id === page.value)?.label,
)
const action = computed(() => {
    if (['instellingen', 'documenten', 'rekentool', 'bouwdepots'].includes(page.value)) return null
    if (page.value === 'schenkingen' && loans.value.some((l) => l.kind === 'family'))
        return { text: 'Schenking toevoegen', click: () => openModal('gift', loanFilter.value) }
    if (!loans.value.length || (page.value === 'hypotheken' && !detail.value) || page.value === 'schenkingen')
        return { text: 'Hypotheek toevoegen', click: () => openModal('new') }
    return {
        text: 'Betaling toevoegen',
        click: () => openModal('payment', detail.value?.id || loanFilter.value),
    }
})
function closeMenus() {
    mobile.value = false
    profile.value = false
}
function showProfile() {
    mobile.value = true
    profile.value = true
}
function menuAction(action: () => unknown) {
    closeMenus()
    action()
}
function navigate(id: string) {
    closeMenus()
    go(id)
}
watch(page, closeMenus)
function loadPortal() {
    return run(async () => {
        await refresh(true)
        ready.value = true
    })
}
watch(
    [title, guest],
    () =>
        (document.title = guest.value
            ? 'Familiehypotheek · Je lening beheren'
            : (title.value || 'Overzicht') + ' · Familiehypotheek'),
    { immediate: true },
)
onMounted(async () => {
    readHash()
    window.addEventListener('hashchange', readHash)
    await loadPortal()
    if (invite.value && user.value && !guest.value)
        openModal(user.value.demo && invitationInfo.value && !invitationInfo.value.demo ? 'register' : 'join')
    window.addEventListener('focus', () => {
        if (user.value && !busy.value && !modal.value) run(() => refresh())
    })
})
</script>
<template>
    <div v-if="!ready" class="loader">
        <img width="42" src="/logo.svg" alt="Familiehypotheek" />
        <div v-if="error" class="error">
            {{ error }} <button @click="loadPortal">Opnieuw laden</button>
        </div>
    </div>
    <HomePage v-else-if="guest && !authPage" />
    <div v-else-if="guest || !user" class="loginpage">
        <section><Account :key="authPage" mode="auth" /></section>
        <div class="login-illustration" />
    </div>
    <div v-else class="shell" @keydown.esc="closeMenus">
        <div v-if="mobile" class="shade" @click="mobile = false"></div>
        <aside :class="{ shown: mobile }">
            <div class="brandrow">
                <a class="brand" :href="user.demo ? '#demo/overzicht' : '#overzicht'" @click="mobile = false"
                    ><img src="/logo.svg" alt="" />Familiehypotheek</a
                >
                <button class="plain mobile-only" aria-label="Sluiten" @click="mobile = false"><X /></button>
            </div>
            <nav aria-label="Hoofdnavigatie">
                <button
                    v-for="it in nav.slice(0, -1)"
                    :key="it.id"
                    :class="{ active: page === it.id }"
                    @click="navigate(it.id)"
                    :aria-current="page === it.id ? 'page' : undefined"
                >
                    <component :is="it.icon" />{{ it.label }}
                </button>
            </nav>
            <div class="sidebottom">
                <div v-if="user.demo" class="demopanel">
                    <span class="demo-label">Demomodus</span>
                    <button class="link" @click="menuAction(() => openModal('register'))">
                        Account aanmaken
                    </button>
                    <button class="link subtle" @click="menuAction(() => openModal('login'))">
                        Inloggen
                    </button>
                    <button class="link subtle" @click="menuAction(logout)">Demo afsluiten</button>
                </div>
                <nav>
                    <button :class="{ active: page === 'instellingen' }" @click="navigate('instellingen')">
                        <Settings />Instellingen
                    </button>
                </nav>
                <div class="usermenu">
                    <button class="profile" @click="profile = !profile" :aria-expanded="profile">
                        <span class="avatar">{{ initials(user.name) }}</span
                        ><span class="grow"
                            ><b>{{ user.name }}</b
                            ><small>{{ roleNames[role] }}</small></span
                        ><ChevronsUpDown :size="17" />
                    </button>
                </div>
                <template v-if="profile">
                    <div class="clickout" @click="profile = false"></div>
                    <div class="popup">
                        <small>{{ user.demo ? 'Demo bekijken als' : 'Wisselen van rol' }}</small>
                        <button v-for="(label, r) in roleNames" @click="menuAction(() => switchRole(r))">
                            {{ label }}<Check v-if="r === role" />
                        </button>
                        <hr />
                        <button v-if="!user.demo" @click="menuAction(() => openModal('join'))">
                            <Link2 />Uitnodiging invoeren
                        </button>
                        <button @click="menuAction(() => logout())"><LogOut />Uitloggen</button>
                    </div>
                </template>
            </div>
        </aside>
        <main>
            <div class="inside">
                <div class="mobilehead">
                    <button class="plain" aria-label="Menu" @click="mobile = true"><Menu /></button
                    ><a :href="user.demo ? '#demo/overzicht' : '#overzicht'" class="brand"
                        ><img src="/logo.svg" alt="" />Familiehypotheek</a
                    >
                    <button v-if="user.demo" class="link" @click="logout">Demo afsluiten</button>
                    <button v-else class="avatar" @click="showProfile">
                        {{ initials(user.name) }}
                    </button>
                </div>
                <div class="pagehead">
                    <div class="head-title">
                        <h1>{{ title }}</h1>
                    </div>
                    <div class="actions">
                        <button class="bell" aria-label="Meldingen" @click="openModal('alerts')">
                            <Bell :size="20" /><i v-if="pending.length + overdue.length"></i>
                        </button>
                        <button v-if="action" class="primary" @click="action.click">
                            <Plus :size="19" />{{ action.text }}
                        </button>
                    </div>
                </div>
                <div v-if="error && !modal" class="error">{{ error }}</div>
                <div
                    v-if="!loans.length && !['rekentool', 'instellingen', 'bouwdepots'].includes(page)"
                    class="empty panel"
                >
                    <House />
                    <h2>Je eerste hypotheek</h2>
                    <p>
                        Voeg een
                        {{ role === 'lender' ? 'lening aan familie' : 'familie- of bankhypotheek' }} toe. Bij
                        een familielening nodig je daarna de
                        {{ role === 'lender' ? 'leningnemer' : 'geldgever' }} uit via een persoonlijke link.
                    </p>
                    <div class="actions wrap">
                        <button class="primary" @click="openModal('new')"><Plus />Hypotheek toevoegen</button>
                        <button class="secondary" @click="openModal('join')">
                            <Link2 />Uitnodiging invoeren
                        </button>
                    </div>
                    <button v-if="!user.partner" class="link" @click="openModal('partner')">
                        Partner uitnodigen
                    </button>
                    <button
                        class="link"
                        v-if="all.length"
                        @click="switchRole(role === 'borrower' ? 'lender' : 'borrower')"
                    >
                        Bekijk je andere rol
                    </button>
                </div>
                <Overview v-else-if="page === 'overzicht'" />
                <Loans v-else-if="page === 'hypotheken'" :key="detail?.id" />
                <Records v-else-if="page === 'betalingen' || page === 'schenkingen'" :key="page" />
                <Bouwdepots v-else-if="page === 'bouwdepots'" />
                <Documents v-else-if="page === 'documenten'" />
                <CalculatorPage v-else-if="page === 'rekentool'" />
                <Account v-else-if="page === 'instellingen'" mode="settings" />
            </div>
        </main>
        <Modals v-if="modal" :key="modal" />
    </div>
    <div v-if="toast" class="toast" role="status"><Check :size="18" />{{ toast }}</div>
</template>

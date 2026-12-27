<script setup lang="ts">
import { ref } from 'vue'
import { Link2, LogOut, UsersRound } from 'lucide-vue-next'
import {
    type Role,
    user,
    role,
    roleNames,
    openModal,
    invite,
    invitationInfo,
    authPage,
    save,
    go,
    error,
    busy,
    logout,
    switchRole,
} from './portal'
const props = defineProps<{ mode: 'auth' | 'settings' | 'register' | 'login' | 'profile' }>()
const registering = ref(props.mode === 'register' || (props.mode === 'auth' && authPage.value === 'register'))
const editing = props.mode === 'profile'
const name = ref(editing ? user.value?.name : ''),
    email = ref(''),
    password = ref(''),
    current = ref('')
const preference = ref<Role>(editing ? role.value : invitationInfo.value?.role || 'borrower')
function submit() {
    if (editing)
        return save(
            'profile',
            {
                name: name.value,
                role: preference.value,
                password: password.value,
                current_password: current.value,
            },
            'Account bijgewerkt',
            () => (role.value = preference.value),
        )
    save(
        registering.value ? 'register' : 'login',
        { name: name.value, role: preference.value, email: email.value, password: password.value },
        registering.value ? 'Je account is aangemaakt' : 'Welkom terug',
        () => {
            if (invite.value) openModal('join')
            else go('overzicht')
        },
    )
}
</script>
<template>
    <div v-if="mode === 'settings' && user" class="stack">
        <section class="panel block">
            <div class="section-title">
                <h2>Mijn account</h2>
                <button class="link" v-if="!user.demo" @click="openModal('profile')">Bewerken</button>
            </div>
            <p>{{ user.name }} · {{ roleNames[role] }}</p>
            <p class="muted" v-if="!user.demo">{{ user.email }}</p>
            <template v-else>
                <p>
                    Je bekijkt een demo met fictieve leningen. Gebruik een eigen account om echte gegevens te
                    bewaren.
                </p>
                <div class="actions">
                    <button class="primary" @click="openModal('register')">Account aanmaken</button
                    ><button class="secondary" @click="openModal('login')">Inloggen</button>
                </div>
            </template>
        </section>
        <section class="panel block">
            <h2>Mijn partner</h2>
            <p v-if="user.partner">
                Je bent gekoppeld aan <b>{{ user.partner }}</b
                >. Jullie zien alle bestaande en nieuwe leningen van elkaar, inclusief de bankhypotheken.
            </p>
            <p v-else>
                Koppel één partner met een eigen account. Jullie delen dan alle huidige en toekomstige
                leningen, inclusief het bankdeel.
            </p>
            <button class="secondary" @click="openModal('partner')">
                <UsersRound />{{
                    user.partner
                        ? 'Koppeling beheren'
                        : user.invited
                          ? 'Uitnodiging beheren'
                          : 'Partner uitnodigen'
                }}
            </button>
        </section>
        <section class="panel block">
            <h2>Rol in het overzicht</h2>
            <p>
                Je kunt per hypotheek een andere rol hebben. Een leninguitnodiging geeft toegang tot één
                lening.
            </p>
            <div class="segments">
                <button
                    v-for="(label, r) in roleNames"
                    @click="switchRole(r)"
                    :class="{ chosen: role === r }"
                >
                    {{ label }}
                </button>
            </div>
        </section>
        <section class="panel block">
            <h2>Samen beheren</h2>
            <p>Gebruik een ontvangen code of open een hypotheek om een deelnemer uit te nodigen.</p>
            <button class="secondary" @click="openModal('join')"><Link2 />Uitnodiging invoeren</button>
        </section>
        <div>
            <button class="link" @click="logout"><LogOut :size="18" /> Uitloggen</button>
        </div>
    </div>
    <form v-else @submit.prevent="submit" class="formstack">
        <template v-if="mode === 'auth'">
            <a href="#" class="brand" aria-label="Huisboek startpagina"
                ><img src="/logo.svg" alt="" />Huisboek</a
            >
            <h1>{{ registering ? 'Account aanmaken' : 'Inloggen' }}</h1>
            <p v-if="invite">
                Na het inloggen kun je de {{ invitationInfo?.partner ? 'partneruitnodiging' : 'uitnodiging'
                }}{{ invitationInfo ? ' van ' + invitationInfo.name : '' }} accepteren.
            </p>
        </template>
        <template v-if="registering || editing">
            <label
                >Volledige naam<input
                    v-model.trim="name"
                    autocomplete="name"
                    maxlength="100"
                    required
                    placeholder="Voor- en achternaam"
            /></label>
            <label
                >Standaardrol<select v-model="preference">
                    <option value="borrower">Leningnemer · ik leen</option>
                    <option value="lender">Geldgever · ik leen uit</option>
                </select></label
            >
        </template>
        <label v-if="!editing"
            >E-mailadres<input
                v-model.trim="email"
                type="email"
                required
                autocomplete="email"
                placeholder="naam@voorbeeld.nl"
        /></label>
        <label v-if="editing"
            >Huidig wachtwoord<input
                type="password"
                v-model="current"
                autocomplete="current-password"
                :required="!!password"
        /></label>
        <label
            >{{ editing ? 'Nieuw wachtwoord (optioneel)' : 'Wachtwoord'
            }}<input
                type="password"
                v-model="password"
                :autocomplete="editing || registering ? 'new-password' : 'current-password'"
                :required="!editing"
                :minlength="registering || editing ? 10 : 1"
                maxlength="72"
                :placeholder="registering || editing ? 'Minimaal 10 tekens' : 'Je wachtwoord'"
        /></label>
        <div v-if="mode === 'auth' && error" class="error">{{ error }}</div>
        <button class="primary" :disabled="busy">
            {{ editing ? 'Wijzigingen opslaan' : registering ? 'Account aanmaken' : 'Inloggen' }}
        </button>
        <button
            type="button"
            class="link center"
            v-if="!editing"
            @click="
                mode === 'auth'
                    ? ((registering = !registering), (error = ''))
                    : openModal(registering ? 'login' : 'register')
            "
        >
            {{ registering ? 'Al een account? Log in' : 'Nieuw bij Huisboek? Maak een account' }}
        </button>
    </form>
</template>

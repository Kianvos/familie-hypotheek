<script setup lang="ts">
import { ref } from 'vue'
import { Copy } from 'lucide-vue-next'
import { api, busy, closeModal, error, notify, refresh, run, user } from './portal'

const props = defineProps<{ action: 'setup' | 'replace' | 'disable' }>()
const password = ref(''),
    code = ref(''),
    setup = ref<{ secret: string; qr: string }>(),
    codes = ref<string[]>([]),
    copied = ref(false)

function submit() {
    run(async () => {
        if (props.action === 'setup' && !setup.value) {
            setup.value = await api('two-factor/setup', { current_password: password.value })
            password.value = ''
            return
        }
        const result = setup.value
            ? await api('two-factor/confirm', { code: code.value })
            : await api('two-factor/manage', {
                  action: props.action,
                  current_password: password.value,
                  code: code.value,
              })
        password.value = ''
        code.value = ''
        setup.value = undefined
        codes.value = result.codes
        await refresh()
        if (props.action === 'disable') {
            closeModal()
            notify('Tweestapsverificatie uitgeschakeld')
        }
    })
}
async function copyCodes() {
    try {
        await navigator.clipboard.writeText(codes.value.join('\n'))
        copied.value = true
    } catch {
        error.value = 'Selecteer en kopieer de herstelcodes hierboven.'
    }
}
</script>
<template>
    <div v-if="codes.length" class="formstack">
        <h3>{{ action === 'setup' ? '2FA is ingeschakeld' : 'Je herstelcodes zijn vernieuwd' }}</h3>
        <p>
            Bewaar deze codes op een veilige plek buiten Familiehypotheek. Je ziet ze alleen nu. Zonder je telefoon
            kun je per keer één herstelcode gebruiken om in te loggen.
        </p>
        <div class="codes notice">
            <code v-for="item in codes" :key="item">{{ item }}</code>
        </div>
        <button class="secondary" @click="copyCodes">
            <Copy />{{ copied ? 'Gekopieerd' : 'Codes kopiëren' }}
        </button>
        <button class="primary" @click="closeModal">Ik heb de codes bewaard</button>
    </div>
    <form v-else class="formstack" @submit.prevent="submit">
        <template v-if="setup">
            <p>Scan de QR-code met je authenticator-app. Vul daarna binnen tien minuten de appcode in.</p>
            <img class="qr" :src="setup.qr" alt="QR-code voor je authenticator-app" />
            <details>
                <summary>Handmatig koppelen</summary>
                <p>Kies een tijdgebonden code. Gebruik {{ user?.email }} als accountnaam en deze sleutel.</p>
                <code class="secret">{{ setup.secret }}</code>
            </details>
            <label
                >Appcode
                <input
                    v-model.trim="code"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    required
                    autocomplete="one-time-code"
                    placeholder="6 cijfers"
                />
            </label>
            <button class="primary" :disabled="busy">Bevestigen en 2FA inschakelen</button>
        </template>
        <template v-else>
            <p v-if="action === 'setup'">
                Pak je authenticator-app erbij en bevestig je wachtwoord om de QR-code te bekijken.
            </p>
            <p v-else-if="action === 'replace'">Alle oude herstelcodes vervallen zodra je nieuwe aanmaakt.</p>
            <p v-else>Je herstelcodes vervallen. Bij het inloggen heb je dan alleen je wachtwoord nodig.</p>
            <label
                >Huidig wachtwoord
                <input type="password" v-model="password" autocomplete="current-password" required />
            </label>
            <label v-if="action !== 'setup'"
                >Nieuwe appcode of herstelcode
                <input
                    v-model.trim="code"
                    autocomplete="one-time-code"
                    :required="!user?.recent_recovery"
                    maxlength="32"
                />
            </label>
            <small v-if="user?.recent_recovery"
                >Tot vijf minuten na het inloggen met een herstelcode mag je de code leeg laten.</small
            >
            <button :class="action === 'disable' ? 'danger' : 'primary'" :disabled="busy">
                {{
                    action === 'setup'
                        ? 'QR-code bekijken'
                        : action === 'replace'
                          ? 'Herstelcodes vernieuwen'
                          : '2FA uitschakelen'
                }}
            </button>
        </template>
    </form>
</template>
<style scoped>
.qr {
    align-self: center;
    width: min(100%, 230px);
}
.secret {
    overflow-wrap: anywhere;
    user-select: all;
}
.codes {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 23ch), 1fr));
    gap: 12px;
    text-align: center;
    font: 0.88rem monospace;
}
</style>

<script setup lang="ts">
import { ArrowRight, Play, CalendarCheck, UsersRound, Files } from 'lucide-vue-next'
import { demoEnabled, startDemo, busy, error } from './portal'
</script>
<template>
    <div class="home">
        <header class="spread">
            <a class="brand" href="#"><img src="/logo.svg" alt="" />Familiehypotheek</a>
            <a class="secondary" href="#inloggen">Inloggen<ArrowRight /></a>
        </header>
        <section class="intro">
            <h1>Je familiehypotheek<br />op één plek.</h1>
            <p>
                Houd samen de maandbetalingen en de restschuld bij. Je eigen bankleningen en bouwdepots beheer
                je in hetzelfde overzicht.
            </p>
            <div class="actions wrap">
                <a class="primary" href="#registreren">Account aanmaken<ArrowRight /></a>
                <button v-if="demoEnabled" class="secondary" :disabled="busy" @click="startDemo">
                    <Play />Demo bekijken
                </button>
            </div>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
        </section>
        <section class="features">
            <div>
                <span class="icon-box green"><UsersRound /></span>
                <h2>Samen bijhouden</h2>
                <p>
                    Deel een lening met je familie. Je bankhypotheken blijven alleen zichtbaar voor jou en je
                    gekoppelde partner.
                </p>
            </div>
            <div>
                <span class="icon-box blue"><CalendarCheck /></span>
                <h2>Elke maand in beeld</h2>
                <p>
                    Zie welke termijnen betaald zijn en wat er nog openstaat. Laat maandbedragen automatisch
                    invullen of voer ze zelf in.
                </p>
            </div>
            <div>
                <span class="icon-box peach"><Files /></span>
                <h2>Klaar voor je aangifte</h2>
                <p>
                    Download per lening een jaaroverzicht met de betaalde rente, aflossingen en resterende
                    schuld.
                </p>
            </div>
        </section>
    </div>
</template>
<style scoped>
.home {
    width: min(1240px, 91%);
    margin: 0 auto;
    padding-bottom: 38px;
}
header {
    height: 104px;
    padding: 0 6px;
}
header a.secondary {
    border-color: #cfdbd3;
    color: var(--green);
    padding-inline: 22px;
}
.intro {
    border-radius: 30px;
    background:
        linear-gradient(90deg, #e1f1e7 0%, #e1f1e7f2 34%, #e1f1e7bb 46%, #e1f1e720 65%, transparent 80%),
        var(--landschap) 62% center / cover no-repeat,
        #e1f1e7;
    padding: clamp(62px, 6.6vw, 102px) 5.2%;
    overflow: hidden;
}
h1 {
    font-size: clamp(2.4rem, 4.35vw, 3.8rem);
    line-height: 1.07;
    letter-spacing: -0.055em;
    font-weight: 690;
    color: #123e34;
}
.intro p {
    max-width: min(445px, 46%);
    font-size: clamp(1rem, 1.35vw, 1.16rem);
    margin: 23px 0 30px;
    color: #39594e;
}
.intro .primary,
.intro .secondary {
    min-height: 51px;
    font-size: 0.985rem;
    padding: 13px 20px;
    gap: 10px;
}
.intro .secondary {
    color: #1b5345;
    border: 1px solid #cae0d1;
}
.intro .secondary svg {
    width: 16px;
}
.features {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 7%;
    padding: clamp(38px, 4.1vw, 64px) 5.2% 0;
}
.features .icon-box {
    margin-bottom: 18px;
}
.features h2 {
    font-size: 1.32rem;
}
.features p {
    color: #536762;
    font-size: 1rem;
}
@media (max-width: 980px) {
    .intro {
        padding: 48px 4%;
        background-position: 52% center;
    }
    .intro .primary,
    .intro .secondary {
        font-size: 0.9rem;
        padding-inline: 14px;
    }
    .features {
        gap: 4%;
        padding-inline: 2%;
    }
}
@media (max-width: 760px) {
    header {
        height: 80px;
        padding: 0 3px;
    }
    header a.secondary {
        padding: 9px 14px;
        min-height: 40px;
    }
    .intro {
        border-radius: 22px;
        padding: 35px 6% max(190px, 42vw);
        background:
            linear-gradient(#e1f1e7 calc(100% - max(190px, 42vw)), transparent calc(100% - max(130px, 28vw))),
            var(--landschap) 76% bottom/auto max(190px, 42vw) no-repeat,
            #e1f1e7;
    }
    h1 {
        font-size: clamp(1.75rem, 7.85vw, 2.95rem);
    }
    .intro p {
        max-width: 415px;
        margin: 17px 0 22px;
        font-size: 1rem;
    }
    .intro .actions {
        gap: 10px;
    }
    .intro .primary,
    .intro .secondary {
        min-height: 45px;
        padding: 11px 12px;
        gap: 6px;
    }
    .features {
        grid-template-columns: 1fr;
        gap: 26px;
        padding-top: 32px;
    }
    .features > div {
        display: grid;
        grid-template-columns: 44px 1fr;
        column-gap: 16px;
    }
    .features .icon-box {
        width: 44px;
        height: 44px;
        grid-row: span 2;
    }
    .features p {
        margin: 6px 0 0;
        font-size: 0.94rem;
    }
    .features h2 {
        font-size: 1.15rem;
    }
}
@media (max-width: 426px) {
    .intro .primary,
    .intro .secondary {
        width: 100%;
    }
}
</style>

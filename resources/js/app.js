import { createApp } from 'vue'
import '@fontsource-variable/dm-sans/index.css'
import '../css/app.css'
import App from './App.vue'
createApp(App).mount('#app')

if (import.meta.env.PROD && window.isSecureContext && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch((error) => {
        console.warn('Familiehypotheek kon de offlinepagina niet activeren.', error)
    })
}

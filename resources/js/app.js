import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { useLanguageStore } from './stores/language'

const app = createApp(App)

app.use(createPinia())
useLanguageStore().initialize()
app.use(router)

app.mount('#app')

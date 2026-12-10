import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { useLanguageStore } from './stores/language'
import { useAuthStore } from './stores/auth'
import { routeLanguageGroups } from './localization/groups'
import { installQuery, setSessionExpiredHandler } from './api/client'
import { useFlashStore } from './stores/flash'

const app = createApp(App)

app.use(createPinia())
const language = useLanguageStore()
const auth = useAuthStore()
language.install(app)
router.beforeResolve((route) => language.prepare(routeLanguageGroups(route), auth.user, route.meta.discovery ? route.query.lang : undefined))
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') void language.revalidate().catch(() => undefined);
});
setSessionExpiredHandler(() => {
    auth.setUser(null);
    useFlashStore().push('auth.failure.expired', 'warning', true);
});

app.use(router);
Promise.all([installQuery(app), router.isReady()]).then(() => app.mount('#app'));

import { createApp, nextTick } from 'vue'
import { START_LOCATION } from 'vue-router'
import { createPinia } from 'pinia'
import App from './App.vue'
import router, { scrollBehavior } from './router'
import { useLanguageStore } from './stores/language'
import { useAuthStore } from './stores/auth'
import { routeLanguageGroups } from './localization/groups'
import { installQuery, setSessionExpiredHandler } from './api/client'
import { useFlashStore } from './stores/flash'

const app = createApp(App)

app.use(createPinia())
const language = useLanguageStore()
const auth = useAuthStore()
const publicGuest = document.getElementById('app')?.hasAttribute('data-public-guest');
if (publicGuest) {
    auth.loaded = true;
    try {
        language.prime(JSON.parse(document.getElementById('public-languages')?.textContent ?? 'null'));
    } catch { /* The localization API supplies the fallback on a missing or invalid document payload. */ }
}
language.install(app)
const prepareLanguage = (route) => language.prepare(routeLanguageGroups(route), auth.user, route.meta.discovery ? route.query.lang : undefined);
let initialLanguage;
router.beforeEach((route, from) => {
    if (publicGuest && from === START_LOCATION && !route.meta.requiresAuth && !route.meta.cabinet) {
        const ready = prepareLanguage(route);
        initialLanguage = { route, ready };
        void ready.catch(() => undefined);
    }
});
router.beforeResolve((route) => initialLanguage?.route === route ? initialLanguage.ready : prepareLanguage(route));
router.afterEach(async (to, from, failure) => {
    if (failure || from === START_LOCATION || !scrollBehavior(to, from)) return;
    await nextTick();
    if (router.currentRoute.value !== to) return;

    const active = document.activeElement;
    const main = document.getElementById('main');
    if (!active?.closest('dialog[open], [role="dialog"][aria-modal="true"]') && !main?.contains(active)) {
        main?.focus({ preventScroll: true });
    }
});
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') void language.revalidate().catch(() => undefined);
});
setSessionExpiredHandler(() => {
    auth.setUser(null);
    useFlashStore().push('auth.failure.expired', 'warning', true);
});

app.use(router);
Promise.all([installQuery(app), router.isReady()])
    .then(() => app.mount('#app'))
    .catch(() => {
        const loading = document.getElementById('app-startup-loading');
        const error = document.getElementById('app-startup-error');
        if (error) {
            if (loading) loading.hidden = true;
            error.hidden = false;
        }
    });

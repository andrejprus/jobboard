import { fromPageUrl, toPageUrl } from '@/router/pageAddress';
import { navigationMotion } from './router/navigationMotion'
import { observeContentArrival } from './composables/contentArrival'
import { pagePath } from './router/pagePath.ts';
import { createApp, nextTick } from 'vue'
import { START_LOCATION } from 'vue-router'
import { createPinia } from 'pinia'
import App from './App.vue'
import router, { scrollBehavior } from './router'
import { useLanguageStore } from './stores/language'
import { logoutMarker, useAuthStore } from './stores/auth'
import { listenForInstallPrompt } from './composables/pwa'
import { retireWorker } from './retireWorker'
import { routeLanguageGroups } from './localization/groups'
import { installQuery, setSessionExpiredHandler } from './api/client'
import { useFlashStore } from './stores/flash'

const app = createApp(App)

app.use(createPinia())
const language = useLanguageStore()
const auth = useAuthStore()
listenForInstallPrompt();
void retireWorker();
window.addEventListener('storage', (event) => {
    if (event.key !== logoutMarker) return;
    auth.updateLogoutPending(event.newValue === '1', false);
    if (auth.logoutPending) {
        auth.clearLocalSession();
        if (navigator.onLine && (router.currentRoute.value.meta.requiresAuth || router.currentRoute.value.meta.cabinet)) {
            void router.replace(pagePath('home')).catch(() => undefined);
        }
    }
});
const publicGuest = document.getElementById('app')?.hasAttribute('data-public-guest');
if (publicGuest) auth.loaded = true;
try {
    language.prime(JSON.parse(document.getElementById('public-languages')?.textContent ?? 'null'));
} catch { /* The localization API supplies the fallback on a missing or invalid document payload. */ }
language.install(app)
const prepareLanguage = (route) => language.prepare(routeLanguageGroups(route), auth.user, route.meta.localized ? route.query.lang : undefined);
let initialLanguage;
router.beforeEach((route, from) => {
    if (publicGuest && from === START_LOCATION && !route.meta.requiresAuth && !route.meta.cabinet) {
        const ready = prepareLanguage(route);
        initialLanguage = { route, ready };
        void ready.catch(() => undefined);
    }
});
router.beforeResolve((route) => initialLanguage?.route === route ? initialLanguage.ready : prepareLanguage(route));

router.beforeResolve(navigationMotion.leave);
router.afterEach((to, _from, failure) => {
    if (failure) navigationMotion.cancel(to);
    else void navigationMotion.finish(to);
});
window.addEventListener('pagehide', navigationMotion.clear);
app.onUnmount(() => {
    window.removeEventListener('pagehide', navigationMotion.clear);
    navigationMotion.clear();
});

const documentPath = toPageUrl(window.location.pathname + window.location.search);
const documentTitle = document.title;
const siteTitle = document.getElementById('site-identity')?.content;
const pageMetadata = document.head.querySelectorAll('title ~ :not(#site-identity, #site-identity ~ *)');
router.afterEach(async (to, from, failure) => {
    if (failure || from === START_LOCATION) return;
    const path = to.fullPath.split('#')[0];
    if (path !== from.fullPath.split('#')[0]) {
        const original = toPageUrl(path) === documentPath;
        for (const tag of pageMetadata) {
            if (original && !tag.isConnected) document.head.append(tag);
            if (!original) tag.remove();
        }
        if (original || siteTitle) document.title = original ? documentTitle : siteTitle;
    }

    const restoreFocus = await scrollBehavior(to, from);
    await nextTick();
    if (router.currentRoute.value !== to) return;

    const main = document.getElementById('main');
    if (!restoreFocus) return;
    const active = document.activeElement;
    if (!active?.closest('dialog[open], [role="dialog"][aria-modal="true"]') && (!main?.contains(active)
        || (active instanceof HTMLAnchorElement && fromPageUrl(active.pathname).split('?')[0] === to.path))) {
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
    .then(() => {
        const root = document.getElementById('app');
        const serverContent = root.querySelector('main');
        app.mount(root);
        if (!serverContent) document.getElementById('main')?.classList.add('ui-initial-page');
        app.onUnmount(observeContentArrival(document.body));
        // A redirect during boot must not leave the original document for a later visit.
        document.getElementById('initial-home')?.remove();
        document.getElementById('initial-publication')?.remove();
        document.getElementById('public-directory')?.remove();
    })
    .catch(() => {
        const loading = document.getElementById('app-startup-loading');
        const error = document.getElementById('app-startup-error');
        if (error) {
            if (loading) loading.hidden = true;
            error.hidden = false;
        }
    });

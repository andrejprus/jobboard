import { computed, ref, shallowRef } from 'vue';
import { defineStore } from 'pinia';
import api from '@/services/api';
import english from '@/locales/en.json';

const local = import.meta.glob(['../locales/*.json', '!../locales/en.json'], { import: 'default' });
const localeCode = /^[a-z]{2,3}(?:-[a-zA-Z]{2,4})?$/;

function savedLanguage() {
    try {
        return localStorage.getItem('jobboard-locale') ?? sessionStorage.getItem('jobboard-locale');
    } catch {
        return null;
    }
}

function persistLanguage(code) {
    try {
        localStorage.setItem('jobboard-locale', code);
        sessionStorage.removeItem('jobboard-locale');
    } catch {
        // A storage restriction still allows changing the language for the current page.
    }
}

function setRequestLanguage(code) {
    if (api.defaults?.headers?.common) api.defaults.headers.common['Accept-Language'] = code;
}

async function bundledDictionary(code) {
    const loader = local[`../locales/${code}.json`] ?? local[`../locales/${code.split('-')[0]}.json`];
    return loader ? loader() : english;
}

export const useLanguageStore = defineStore('language', () => {
    const languages = ref([]);
    const current = ref('en');
    const pending = ref(null);
    const entries = shallowRef({});
    const bundled = shallowRef(english);
    const enabled = computed(() => languages.value.length > 1);
    let load;
    let registryRequest;
    let selection;
    const saved = savedLanguage();
    if (saved && localeCode.test(saved)) setRequestLanguage(saved);

    async function select(code) {
        if (!languages.value.some((language) => language.code === code)) return false;

        selection?.abort();
        const controller = new AbortController();
        selection = controller;
        pending.value = code;
        try {
            const [response, dictionary] = await Promise.all([
                api.get(`/v1/public/translations/${encodeURIComponent(code)}`, { signal: controller.signal }),
                bundledDictionary(code),
            ]);
            if (controller.signal.aborted) return false;

            entries.value = response.data.data?.entries ?? {};
            bundled.value = dictionary;
            current.value = code;
            document.documentElement.lang = code;
            setRequestLanguage(code);
            return true;
        } catch (error) {
            if (controller.signal.aborted) return false;
            throw error;
        } finally {
            if (selection === controller) {
                selection = undefined;
                pending.value = null;
            }
        }
    }

    async function change(code) {
        if (await select(code)) persistLanguage(code);
    }

    function initialize() {
        if (!load) {
            const controller = new AbortController();
            registryRequest = controller;
            load = (async () => {
                const response = await api.get('/v1/public/languages', { signal: controller.signal });
                if (controller.signal.aborted || !Array.isArray(response.data.data)) return;
                languages.value = response.data.data;
                const saved = savedLanguage();
                const active = languages.value.some((language) => language.code === saved)
                    ? saved
                    : languages.value.find((language) => language.is_default)?.code ?? languages.value[0]?.code;
                const pendingIsActive = languages.value.some((language) => language.code === pending.value);
                if (active && !pendingIsActive) await select(active);
            })().catch(() => {
                // Keep the installed copy available and retry on the next layout mount.
                if (registryRequest === controller) load = undefined;
            });
        }
        return load;
    }

    function refresh() {
        registryRequest?.abort();
        load = undefined;
        return initialize();
    }

    function text(key, fallback, values = {}) {
        const override = Object.hasOwn(entries.value, key) ? entries.value[key] : null;
        const message = typeof override === 'string' && override.trim()
            ? override
            : bundled.value[key] ?? english[key] ?? fallback;
        return message?.replace(/\{(\w+)\}/g, (template, name) => String(values[name] ?? template));
    }

    return { languages, current, pending, enabled, change, initialize, refresh, text };
});

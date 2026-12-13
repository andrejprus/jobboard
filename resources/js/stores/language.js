import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import { setApiLocale } from '@/api/client';
import { localizationApi } from '@/api/localization';
import { inPreview } from '@/modules/identity/preview';
import { sessionApi } from '@/modules/identity/api/session';
import { nextPageParameters } from '@/api/pagination';
import { commonLanguageGroups } from '@/localization/groups';
import { bundledMessages, createInterfaceI18n, hasBundledMessages, messageFunctions } from '@/localization/messages';
import { LocaleDirection } from '@/generated/enums/bootstrap';

const localeCode = /^[a-z]{2,8}(?:-[a-zA-Z0-9]{2,8}){0,7}$/;
const languageMemoryCookie = 'jobboard_locale_memory';

function remembersLanguage() {
    return !globalThis.document?.cookie.split(/;\s*/u).includes(`${languageMemoryCookie}=0`);
}

function savedLanguage() {
    try {
        return (remembersLanguage() ? localStorage.getItem('jobboard-locale') : null) ?? sessionStorage.getItem('jobboard-locale');
    } catch {
        return null;
    }
}

function persistLanguage(code) {
    try {
        if (remembersLanguage()) {
            localStorage.setItem('jobboard-locale', code);
            sessionStorage.removeItem('jobboard-locale');
        } else {
            localStorage.removeItem('jobboard-locale');
            sessionStorage.setItem('jobboard-locale', code);
        }
    } catch {
        // A storage restriction still allows changing the language for the current page.
    }
}

async function loadLanguages(signal) {
    const records = new Map();
    let page = 1;
    let detected;
    for (;;) {
        const response = await localizationApi.languages(page, signal);
        if (signal.aborted || !Array.isArray(response.data.data)) return null;
        if (page === 1) detected = response.headers?.get?.('content-language') ?? response.headers?.['content-language'];

        for (const language of response.data.data) records.set(language.code, language);
        const next = Number(nextPageParameters(response)?.page);
        if (next !== page + 1) return { records: [...records.values()], detected };
        page = next;
    }
}

function browserLanguage(languages) {
    for (const tag of globalThis.navigator?.languages ?? []) {
        const [base] = tag.toLowerCase().split('-');
        const language = languages.find(({ code }) => code.toLowerCase() === tag.toLowerCase())
            ?? languages.find(({ code }) => code === base);
        if (language) return language.code;
    }
}

export const useLanguageStore = defineStore('language', () => {
    /** @type {import('vue').Ref<import('@/api/localization').ManagedLanguage[]>} */
    const languages = ref([]);
    const current = ref('en');
    const rememberLanguage = ref(remembersLanguage());
    const direction = ref(LocaleDirection.LeftToRight);
    const pending = ref(null);
    const enabled = computed(() => languages.value.length > 1);
    const i18n = createInterfaceI18n();
    const catalogs = new Map();
    let groups = commonLanguageGroups;
    let account;
    let load;
    let registryRequest;
    let selection;
    let validation;
    let lastValidation = 0;
    let inFlight;
    let preferenceWrite = Promise.resolve();
    const saved = savedLanguage();
    if (saved && localeCode.test(saved)) setApiLocale(saved);

    const has = (code) => languages.value.some((language) => language.code === code);
    const missingGroups = (code) => groups.filter((group) => !catalogs.get(code)?.groups.has(group));

    function install(app) {
        app.use(i18n);
    }

    function prime(bootstrap) {
        const { languages: available, translations } = bootstrap ?? {};
        if (!Array.isArray(available)) return;
        if (!translations && available.some(({ code }) => code === document.documentElement.lang)) {
            languages.value = available;
            apply(document.documentElement.lang);
            load = Promise.resolve();
            return;
        }
        if (!translations?.groups || !translations.entries
            || !available.some(({ code }) => code === translations.locale)) return;
        languages.value = available;
        rememberMessages(translations.locale, translations.groups, translations.entries,
            translations.group_revisions, translations.plural_locales);
        apply(translations.locale);
        load = Promise.resolve();
    }

    function apply(code) {
        i18n.global.locale.value = code;
        current.value = code;
        direction.value = languages.value.find((language) => language.code === code)?.direction === LocaleDirection.RightToLeft
            ? LocaleDirection.RightToLeft : LocaleDirection.LeftToRight;
        document.documentElement.lang = code;
        document.documentElement.dir = direction.value;
        setApiLocale(code);
    }

    function rememberMessages(code, selectedGroups, entries, revisions = [], pluralLocales = {}) {
        const previous = catalogs.get(code);
        const untouched = ([key]) => !selectedGroups.includes(key.split('.')[0]);
        const messages = Object.fromEntries(Object.entries(previous?.entries ?? {}).filter(untouched));
        const origins = Object.fromEntries(Object.entries(previous?.pluralLocales ?? {}).filter(untouched));
        Object.assign(messages, entries);
        Object.assign(origins, pluralLocales);
        i18n.global.setLocaleMessage(code, messageFunctions(messages, code, origins));
        const versions = new Map(previous?.revisions);
        for (const { group, revision } of revisions) versions.set(group, revision);
        catalogs.set(code, { groups: new Set([...(previous?.groups ?? []), ...selectedGroups]), entries: messages, revisions: versions, pluralLocales: origins });
    }

    async function fetchMessages(code, signal, selectedGroups = missingGroups(code), fresh = false) {
        if (!selectedGroups.length) return;
        const response = await localizationApi.translations(code, selectedGroups, signal, fresh);
        const result = response.data.data;
        if (result?.groups) {
            if (!signal.aborted) rememberMessages(code, selectedGroups, result.entries, result.group_revisions, result.plural_locales);
            return;
        }

        const bundled = await bundledMessages(code, selectedGroups);
        for (const key of Object.keys(result?.entries ?? {})) delete bundled.plural_locales[key];
        if (!signal.aborted) rememberMessages(code, selectedGroups, { ...bundled.entries, ...result?.entries }, undefined, bundled.plural_locales);
    }

    function updatePreference(user, code, signal) {
        if (!user || inPreview() || user.preferred_locale === code) return Promise.resolve();
        const write = preferenceWrite.catch(() => undefined).then(async () => {
            if (signal.aborted || account?.id !== user.id) return;
            await sessionApi.chooseLocale(code);
            user.preferred_locale = code;
        });
        preferenceWrite = write;
        return write;
    }

    function select(code, save = false) {
        if (!has(code)) return Promise.resolve(false);

        selection?.abort();
        validation?.abort();
        const controller = new AbortController();
        selection = controller;
        const user = account;
        const { signal } = controller;
        pending.value = code;
        inFlight = (async () => {
            try {
                await fetchMessages(code, signal);
                if (save && !signal.aborted) await updatePreference(user, code, signal);
                if (signal.aborted) return false;
                apply(code);
                return true;
            } catch (error) {
                if (signal.aborted) return false;
                throw error;
            } finally {
                if (selection === controller) {
                    selection = undefined;
                    pending.value = null;
                }
            }
        })();
        return inFlight;
    }

    async function change(code, { alreadySaved = false } = {}) {
        if (alreadySaved && has(code) && account) account.preferred_locale = code;
        if (await select(code, !alreadySaved)) persistLanguage(code);
    }

    function setLanguageMemory(remember) {
        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${languageMemoryCookie}=0; Max-Age=${remember ? 0 : 31_536_000}; Path=/; SameSite=Lax${secure}`;
        rememberLanguage.value = remembersLanguage();
        if (rememberLanguage.value !== remember) return false;
        persistLanguage(current.value);
        return true;
    }

    async function restoreBundled(code) {
        const selectedGroups = missingGroups(code);
        if (selectedGroups.length) {
            const bundled = await bundledMessages(code, selectedGroups);
            rememberMessages(code, selectedGroups, bundled.entries, undefined, bundled.plural_locales);
        }
        apply(code);
    }

    function fallbackLanguage() {
        return [account?.preferred_locale, savedLanguage(), document.documentElement.lang, current.value]
            .find(hasBundledMessages) ?? 'en';
    }

    function initialize() {
        if (!load) {
            const controller = new AbortController();
            registryRequest = controller;
            load = (async () => {
                try {
                    const result = await loadLanguages(controller.signal);
                    if (controller.signal.aborted) return;
                    if (!result) {
                        await restoreBundled(fallbackLanguage());
                        return;
                    }
                    languages.value = result.records;
                    const active = [account?.preferred_locale, savedLanguage(), result.detected, browserLanguage(result.records)]
                        .find(has) ?? result.records.find((language) => language.is_default)?.code ?? result.records[0]?.code;
                    if (active && !has(pending.value)) await select(active);
                    if (!active) await restoreBundled(current.value);
                } catch {
                    if (registryRequest === controller) {
                        await restoreBundled(fallbackLanguage());
                        load = undefined;
                    }
                }
            })();
        }
        return load;
    }

    function refresh() {
        registryRequest?.abort();
        selection?.abort();
        validation?.abort();
        pending.value = null;
        catalogs.clear();
        load = undefined;
        return initialize();
    }

    async function revalidate() {
        const code = current.value;
        if (selection || validation || !has(code) || Date.now() - lastValidation < 15_000) return;
        const versions = catalogs.get(code)?.revisions;
        if (!versions?.size) return;
        const checkedGroups = groups.filter((group) => versions.has(group));
        if (!checkedGroups.length) return;

        const controller = new AbortController();
        validation = controller;
        lastValidation = Date.now();
        try {
            const response = await localizationApi.manifest(code, checkedGroups, controller.signal);
            const updated = (response.data.data?.groups ?? [])
                .filter(({ group, revision }) => checkedGroups.includes(group) && versions.get(group) !== revision)
                .map(({ group }) => group);
            if (!controller.signal.aborted) await fetchMessages(code, controller.signal, updated, true);
        } finally {
            validation = undefined;
        }
    }

    async function prepare(requiredGroups, user = null, routeLocale = undefined) {
        groups = requiredGroups;
        account = user;
        await initialize();
        await inFlight?.catch(() => undefined);
        const preferred = account?.preferred_locale ?? savedLanguage();
        const target = has(routeLocale) ? routeLocale : has(preferred) ? preferred : current.value;
        if (!has(target)) {
            await restoreBundled(fallbackLanguage());
        } else if (target !== current.value || missingGroups(target).length) {
            try {
                await select(target);
            } catch {
                await restoreBundled(current.value);
            }
        }
    }

    function text(key, fallback, values = {}) {
        const message = i18n.global.t(key, values);
        return message === key ? fallback?.replace?.(/\{([\w-]+)\}/gu, (token, name) => String(values[name] ?? token)) : message;
    }

    return { languages, current, direction, pending, enabled, rememberLanguage, setLanguageMemory, install, prime, change, initialize, prepare, refresh, revalidate, text };
});

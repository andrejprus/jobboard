import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/services/api';
import english from '@/locales/en.json';
import russian from '@/locales/ru.json';

const local = { en: english, ru: russian };

export const useLanguageStore = defineStore('language', () => {
    const languages = ref([]);
    const current = ref('en');
    const entries = ref({});
    const enabled = computed(() => languages.value.length > 1);
    let load;

    async function select(code) {
        if (!languages.value.some((language) => language.code === code)) return;
        const response = await api.get(`/v1/public/translations/${encodeURIComponent(code)}`);
        entries.value = response.data.data.entries ?? {};
        current.value = code;
        document.documentElement.lang = code;
        if (api.defaults) api.defaults.headers.common['Accept-Language'] = code;
    }

    async function change(code) {
        await select(code);
        try {
            sessionStorage.setItem('jobboard-locale', code);
        } catch {
            // Language selection applies to this page when browser storage is disabled.
        }
    }

    function initialize() {
        load ??= (async () => {
            try {
                const response = await api.get('/v1/public/languages');
                if (!Array.isArray(response.data.data)) return;
                languages.value = response.data.data;
                const preferred = sessionStorage.getItem('jobboard-locale');
                const active = languages.value.some((language) => language.code === preferred) ? preferred : languages.value.find((language) => language.is_default)?.code;
                if (active) await select(active);
            } catch {
                // Default interface copy remains available if translations cannot be loaded.
            }
        })();
        return load;
    }

    function text(key, fallback) {
        const value = Object.hasOwn(entries.value, key) ? entries.value[key] : null;
        return typeof value === 'string' && value.trim() ? value : local[current.value]?.[key] ?? english[key] ?? fallback;
    }

    return { languages, current, enabled, change, initialize, text };
});

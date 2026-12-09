import { computed, toValue } from 'vue';
import { useLanguageStore } from '@/stores/language';
import english from './en.json';
import russian from './ru.json';

const dictionaries = { en: english, ru: russian };

export const geographyLocales = ['en', 'lt', 'ru', 'pl', 'lv', 'et', 'uk', 'de', 'fr', 'es', 'it', 'pt'];

export function useGeographyLabels(preferredLocale) {
    const language = useLanguageStore();
    const locale = computed(() => toValue(preferredLocale) || language.current);
    const copy = computed(() => dictionaries[locale.value.split('-')[0]] ?? english);
    const text = (key, values = {}) => language.text(`geography.${key}`, copy.value[key] ?? english[key])
        ?.replace(/\{(\w+)\}/g, (template, name) => values[name] ?? template);
    return { locale, text };
}

export function geographicName(location) {
    return location?.label ?? location?.name ?? location?.native_name ?? '';
}

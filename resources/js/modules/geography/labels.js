import { computed, toValue } from 'vue';
import { useLanguageStore } from '@/stores/language';

export const geographyLocales = ['en', 'lt', 'ru', 'pl', 'lv', 'et', 'uk', 'de', 'fr', 'es', 'it', 'pt'];

export function useGeographyLabels(locationLocale) {
    const language = useLanguageStore();
    const locale = computed(() => toValue(locationLocale) || language.current);
    const text = (key, values = {}) => language.text(`geography.${key}`, undefined, values);
    return { locale, text };
}

export function geographicName(location) {
    return location?.label ?? location?.name ?? location?.native_name ?? '';
}

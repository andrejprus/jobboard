import { computed, type Ref } from 'vue';
import { useLanguageStore } from '@/stores/language';

// Keep the stored key for submission even if the current catalog no longer
// contains it. Intl can still name a language or country in the active locale.
export function useReferenceName(type: 'language' | 'region', locale?: Ref<string>) {
    const language = useLanguageStore();
    const names = computed(() => new Intl.DisplayNames(locale?.value || language.current, { type, fallback: 'none' }));
    return (code: unknown): string => {
        if (typeof code === 'string' && code) {
            try {
                const name = names.value.of(code);
                if (name && name.toLowerCase() !== code.toLowerCase()) return name;
            } catch (error) {
                if (!(error instanceof RangeError)) throw error;
            }
        }
        return language.text('common.reference.unavailable');
    };
}

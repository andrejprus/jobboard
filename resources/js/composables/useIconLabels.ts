import { computed, type Ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { localizationApi } from '@/api/localization';
import { useLanguageStore } from '@/stores/language';

/** Fetch the large group only for an open picker. Each locale has its own cache entry. */
function useIconTranslations(open: Readonly<Ref<boolean>>) {
    const language = useLanguageStore();
    const { data } = useQuery({
        queryKey: computed(() => ['localization', 'icon_names', language.current] as const),
        enabled: computed(() => open.value && !!language.current),
        queryFn: async ({ queryKey: [, group, locale], signal }) => {
            const response = await localizationApi.translations(locale, [group], signal, true);
            const prefix = group + '.';
            const names: Record<string, string> = {};
            for (const [key, value] of Object.entries(response.data.data.entries)) {
                if (key.startsWith(prefix)) names[key.slice(prefix.length)] = value;
            }
            return { names, disabled: new Set(response.data.data.disabled_icons ?? []) };
        },
        staleTime: 30_000,
        gcTime: 5 * 60_000,
    });
    return data;
}

export function useIconLabels(open: Readonly<Ref<boolean>>) {
    const data = useIconTranslations(open);
    return computed<Record<string, string>>(() => data.value?.names ?? {});
}

export function useDisabledIcons(open: Readonly<Ref<boolean>>) {
    const data = useIconTranslations(open);
    return computed<ReadonlySet<string>>(() => data.value?.disabled ?? new Set<string>());
}

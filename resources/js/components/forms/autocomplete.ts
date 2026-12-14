import { computed, ref, shallowRef, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { searchDebounceMs } from '@/composables/searchDebounce';

export interface Suggestion {
    value: string;
    label?: string;
    group?: string;
    keywords?: readonly string[];
    icon?: string;
}
export type Suggestions = readonly (string | Suggestion)[];
export type SuggestionLoader = (query: string, signal: AbortSignal) => Promise<Suggestions>;

export interface SuggestionSource {
    suggestions?: Suggestions;
    loadSuggestions?: SuggestionLoader;
    contextKey?: string | number;
    minChars?: number;
    prefiltered?: boolean;
    maxSuggestionLength?: number;
    maxlength?: string | number;
}

export function fold(value: string) {
    return value.normalize('NFD').replace(/\p{M}/gu, '').trim().replace(/\s+/gu, ' ').toLowerCase();
}

function displayMatch(label: string, term: string) {
    const index = term ? label.toLowerCase().indexOf(term) : -1;
    if (index < 0) return undefined;
    return { before: label.slice(0, index), hit: label.slice(index, index + term.length), after: label.slice(index + term.length) };
}

type Option = Suggestion & { match?: ReturnType<typeof displayMatch> };
export function suggestionGroups(source: Suggestions, query: string, maxlength?: number | string, prefiltered = false) {
    const term = query.trim().toLowerCase();
    const groups = new Map<string, Option[]>();
    const seen = new Set<string>();
    const words = fold(query).split(' ').filter(Boolean);
    for (const raw of source) {
        const item = typeof raw === 'string' ? { value: raw } : raw;
        if (!item.value?.trim() || (maxlength != null && item.value.length > Number(maxlength))) continue;
        const label = item.label?.trim() || item.value;
        const key = label.normalize('NFC').trim().replace(/\s+/gu, ' ').toLowerCase();
        if (seen.has(key)) continue;
        if (!prefiltered && words.length) {
            const index = fold([label, item.value, ...item.keywords ?? []].join(' '));
            if (!words.every(word => index.includes(word))) continue;
        }
        seen.add(key);
        const group = item.group ?? '';
        if (!groups.has(group)) groups.set(group, []);
        groups.get(group)?.push({ ...item, label, match: displayMatch(label, term) });
    }
    // Keep source relevance for aliases and translated matches.
    const rank = ({ match }: Option) => !match ? 3 : match.before ? 2 : match.after ? 1 : 0;
    return Array.from(groups, ([label, items]) => ({ label, items: term ? items.sort((a, b) => rank(a) - rank(b)) : items }));
}

export function useSuggestions(props: SuggestionSource, input: () => string, locked: () => boolean) {
    const language = useLanguageStore();
    const requested = ref(false);
    const loading = ref(false);
    const failed = ref(false);
    const remote = shallowRef<Suggestions>([]);
    const query = computed(() => input().trim());
    const eligible = computed(() => !locked()
        && Array.from(query.value).length >= (props.minChars ?? (props.loadSuggestions ? 2 : 0)));
    const open = computed(() => requested.value && eligible.value);
    const groups = computed(() => !open.value ? [] : suggestionGroups(
        props.loadSuggestions ? remote.value : props.suggestions ?? [], query.value,
        props.maxSuggestionLength ?? props.maxlength, Boolean(props.loadSuggestions || props.prefiltered),
    ));

    watch([locked, () => props.contextKey], () => { requested.value = false; });
    watch([open, query, () => language.current, () => props.contextKey, () => props.loadSuggestions],
        ([visible, term, , , load], _, cleanup) => {
            remote.value = [];
            failed.value = false;
            loading.value = Boolean(visible && load);
            if (!visible || !load) return;
            const controller = new AbortController();
            const { signal } = controller;
            const timer = setTimeout(async () => {
                try {
                    const result = await load(term, signal);
                    if (!signal.aborted) remote.value = result;
                } catch {
                    if (!signal.aborted) failed.value = true;
                } finally {
                    if (!signal.aborted) loading.value = false;
                }
            }, searchDebounceMs);
            cleanup(() => {
                clearTimeout(timer);
                controller.abort();
            });
        });

    return { requested, open, eligible, groups, loading, failed };
}

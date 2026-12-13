import { computed, reactive, ref, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import { useLanguageStore } from '@/stores/language';
import type { PublicReferenceEntry as Entry } from '@/types/openapi.generated';

export const levels = ['categories', 'subcategories'] as const;
export type Level = typeof levels[number];
type Value = string | number;
type Keys = Value | readonly Value[] | null;
export interface OccupationProps {
    category?: Keys;
    subcategory?: Keys;
    categoryKey?: 'id' | 'code';
    subcategoryKey?: 'id' | 'code';
    categoryOnly?: boolean;
    multiple?: boolean;
    limit?: number;
    options?: readonly { value: Value; label: string }[];
    registry?: boolean;
    excludeRegistryId?: number | null;
    labels?: Record<string, string>;
}
export type OccupationKeys = Record<Level, string[]>;
export interface OccupationSelection extends OccupationKeys {
    entries?: Record<string, Entry>;
    category?: Entry;
    subcategory?: Entry;
    labels: Record<string, string>;
    categoryLabels: Record<string, string>;
    subcategoryLabels: Record<string, string>;
    subcategoryParents?: Record<string, string>;
    selectedEntries?: Record<Level, Entry[]>;
}

export function keys(value?: Keys): string[] {
    return [...new Set((Array.isArray(value) ? value : [value]).filter(item => item != null && item !== '').map(String))];
}

// Public forms submit native IDs or codes. Only reference management stores registry IDs.
export function entryKey(props: OccupationProps, kind: Level, entry: Entry) {
    if (props.registry) return String(entry.registry_id);
    return String(entry[kind === 'categories' ? props.categoryKey ?? 'id' : props.subcategoryKey ?? 'id']);
}

export function useOccupationLabels(props: OccupationProps, selection: () => OccupationKeys) {
    const language = useLanguageStore();
    const known = reactive({ categories: new Map<string, Entry>(), subcategories: new Map<string, Entry>() });
    const retry = ref(0);
    const resolving = ref(false);
    const failed = ref(false);
    const local = computed(() => new Map(props.options?.map(option => [String(option.value), option.label])));
    function remember(kind: Level, entries: Entry[]) {
        for (const entry of entries) known[kind].set(entryKey(props, kind, entry), entry);
    }
    function label(kind: Level, key: string) {
        const entry = known[kind].get(key);
        for (const candidate of [local.value.get(key), props.labels?.[key], entry?.name]) {
            const name = candidate?.trim();
            if (name && name !== key && name !== entry?.code && !/^\d+$/.test(name)) return name;
        }
        return language.text(!entry && resolving.value ? 'common.ui.loading' : 'common.reference.unavailable');
    }
    function parentOf(key: string) {
        const child = known.subcategories.get(key);
        const parent = props.categoryKey === 'code' ? child?.category_key : child?.category_id;
        return parent == null ? undefined : String(parent);
    }
    function result(values: OccupationKeys): OccupationSelection {
        const categoryLabels = Object.fromEntries(values.categories.map(key => [key, label('categories', key)]));
        const subcategoryLabels = Object.fromEntries(values.subcategories.map(key => [key, label('subcategories', key)]));
        const subcategoryParents: Record<string, string> = {};
        for (const key of values.subcategories) {
            const parent = parentOf(key);
            if (parent) subcategoryParents[key] = parent;
        }
        const selectedEntries = (kind: Level) => values[kind].map(key => known[kind].get(key)).filter((entry): entry is Entry => !!entry);
        const entries: Record<string, Entry> = {};
        if (props.registry) for (const kind of levels) for (const key of values[kind]) {
            const entry = known[kind].get(key);
            if (entry) entries[key] = entry;
        }
        return {
            ...(props.registry ? { entries } : { subcategoryParents }),
            selectedEntries: { categories: selectedEntries('categories'), subcategories: selectedEntries('subcategories') },
            ...values, category: known.categories.get(values.categories[0]), subcategory: known.subcategories.get(values.subcategories[0]),
            categoryLabels, subcategoryLabels, labels: { ...categoryLabels, ...subcategoryLabels },
        };
    }

    watch([() => language.current, retry, () => JSON.stringify(selection())], async ([locale], previous, cleanup) => {
        if (previous?.[0] !== locale) for (const kind of levels) known[kind].clear();
        const controller = new AbortController();
        const { signal } = controller;
        cleanup(() => controller.abort());
        resolving.value = failed.value = false;
        if (props.registry || props.options) return;
        const values = selection();
        await Promise.all(levels.map(async kind => {
            const missing = values[kind].filter(key => !known[kind].has(key));
            const field = kind === 'categories' ? props.categoryKey : props.subcategoryKey;
            for (let offset = 0; offset < missing.length && !signal.aborted; offset += 20) {
                resolving.value = true;
                const batch = missing.slice(offset, offset + 20);
                try {
                    const { data } = await loadReferencePage(kind, {
                        params: { [field === 'code' ? 'codes' : 'ids']: batch, per_page: batch.length, locale }, signal,
                    });
                    if (!signal.aborted) remember(kind, data.data);
                } catch {
                    if (!signal.aborted) failed.value = true;
                }
            }
        }));
        if (!signal.aborted) resolving.value = false;
    }, { immediate: true });

    return { remember, known, parentOf, label, result, failed, resolving, retry };
}

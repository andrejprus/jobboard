import { ref, shallowRef, toValue, watch } from 'vue';
import type { MaybeRefOrGetter } from 'vue';
import { loadReferencePage } from '@/api/references';
import type { ReferenceEntry } from '@/api/references';
export type { ReferenceEntry } from '@/api/references';

type ReferenceValueKey = 'id' | 'code' | 'registry_id';
type ParentIdentity = string | number | null;

interface ReferenceOption {
    id: number;
    registry_id: number | null;
    value: ReferenceEntry[ReferenceValueKey];
    label: string;
    code?: string | null;
    parent_id: number | null;
}

interface ReferenceRequest {
    locale?: string;
    parentId?: ParentIdentity;
    valueKey?: ReferenceValueKey;
    query?: string;
    maxPages?: number;
    signal?: AbortSignal;
}

interface ReactiveReferenceRequest extends Pick<ReferenceRequest, 'valueKey' | 'maxPages'> {
    locale?: MaybeRefOrGetter<string | undefined>;
    parentId?: MaybeRefOrGetter<ParentIdentity | undefined>;
    query?: MaybeRefOrGetter<string | undefined>;
}

export async function fetchReferenceOptions(kind: string, { locale, parentId, valueKey = 'id', query, maxPages = Infinity, signal }: ReferenceRequest = {}): Promise<ReferenceOption[]> {
    const choices: ReferenceOption[] = [];
    let page = 1;
    let lastPage: number;

    do {
        const response = await loadReferencePage(kind, {
            params: { page, per_page: 50, locale, parent_id: parentId, ...(query ? { q: query } : {}) }, signal,
        });
        const rows = response.data.data ?? [];
        choices.push(...rows.filter((row) => parentId == null || String(row.parent_id) === String(parentId)).map((row) => ({
            id: row.id,
            registry_id: row.registry_id,
            value: row[valueKey],
            label: row.name,
            code: row.code,
            parent_id: row.parent_id,
        })));
        lastPage = response.data.meta?.last_page ?? 1;
        page += 1;
    } while (page <= lastPage && page <= maxPages && !signal?.aborted);

    return choices;
}

export function useReferenceOptions(kind: MaybeRefOrGetter<string | null | undefined>, { locale, parentId, valueKey = 'id', query, maxPages }: ReactiveReferenceRequest = {}) {
    const options = shallowRef<ReferenceOption[]>([]);
    const loading = ref(false);
    const error = shallowRef<unknown>(null);
    const revision = ref(0);

    watch([() => toValue(kind), () => toValue(locale), () => toValue(parentId), () => toValue(query), revision], async ([name, language, parent, term], _, onCleanup) => {
        const request = new AbortController();
        onCleanup(() => request.abort());
        options.value = [];
        error.value = null;
        loading.value = Boolean(name);
        if (!name) return;

        try {
            const choices = await fetchReferenceOptions(name, { locale: language, parentId: parent, valueKey, query: term, maxPages, signal: request.signal });
            if (!request.signal.aborted) options.value = choices;
        } catch (reason) {
            if (!request.signal.aborted) error.value = reason;
        } finally {
            if (!request.signal.aborted) loading.value = false;
        }
    }, { immediate: true });

    return { options, loading, error, reload: () => { revision.value += 1; } };
}

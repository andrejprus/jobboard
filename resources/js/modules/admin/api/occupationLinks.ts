import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import type { OccupationLinkKind } from '@/generated/enums';
import { computed, ref, watch, type Ref } from 'vue';
import { useInfiniteQuery, useMutation, useQuery } from '@tanstack/vue-query';
import { readFailure } from '@/api/errors';
import { loadReferencePage } from '@/api/references';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse, AdminOccupationLinksInput, AdminOccupationLinksResponse, AdminReferenceEntry } from '@/types/openapi.generated';
import { createReferenceEntry, listReferenceEntries, listReferenceGroups, updateReferenceEntry } from '../api';

export const loadOccupationLinks = (profession: number, kind: OccupationLinkKind, options?: RequestOptions) =>
    adminApi.get<AdminOccupationLinksResponse>(apiRoutes.audienceAdminReferencesProfessionsLinksShow(profession, kind), { ...options, cache: false });

export const saveOccupationLinks = (profession: number, kind: OccupationLinkKind, input: AdminOccupationLinksInput) =>
    adminApi.patch<AdminOccupationLinksResponse>(apiRoutes.audienceAdminReferencesProfessionsLinksUpdate(profession, kind), input);

const queryDefaults = { gcTime: 0, retry: false, refetchOnWindowFocus: false };
const pageSize = 20;
const parentKinds: Record<string, string[]> = {
    legal_forms: ['countries'],
    subcategories: ['categories'],
    professions: ['categories', 'subcategories'],
    positions: ['categories', 'subcategories', 'professions'],
    industries: ['industries'],
    skill_groups: ['skill_groups'],
    isco_groups: ['isco_groups'],
    skills: ['skill_groups'],
    benefits: ['benefit_categories'],
    technologies: ['technology_categories'],
    technology_specializations: ['technologies'],
};
type Entry = Partial<AdminReferenceEntry> & { country_id?: number | null };
type Parent = { id: number; source: string; label?: string; owner?: boolean };
type Save = { kind: string; id?: number; payload: Record<string, unknown> };

export function useReferenceScope() {
    const auth = useAuthStore();
    const language = useLanguageStore();
    const viewer = computed(() => (auth.user as AccountResponse['data'] | null)?.id);
    const authorized = computed(() => auth.can('admin.references'));
    const scope = computed(() => ['admin', authorized.value ? viewer.value : null, language.current, 'references'] as const);
    return { scope, viewer, authorized };
}

export function useReferenceSearch() {
    const search = ref('');
    const applied = ref('');
    const pending = computed(() => search.value.trim() !== applied.value);
    const apply = () => { applied.value = search.value.trim(); };
    watch(search, (value, _, onCleanup) => {
        if (!value.trim()) return apply();
        const timer = setTimeout(apply, searchDebounceMs);
        onCleanup(() => clearTimeout(timer));
    });
    return { search, applied, pending, apply };
}

export function useReferenceCatalog(listing: Ref<boolean>) {
    const { scope, viewer, authorized } = useReferenceScope();
    const kind = ref('categories');
    const page = ref(1);
    const { search, applied, pending, apply } = useReferenceSearch();
    watch([kind, applied], () => { page.value = 1; }, { flush: 'sync' });

    const filters = useQuery({
        ...queryDefaults,
        queryKey: computed(() => ['admin', authorized.value ? viewer.value : null, 'reference-kinds'] as const),
        enabled: authorized,
        queryFn: async ({ signal }) => {
            const { data } = await listReferenceGroups({ signal, cache: false });
            return Array.isArray(data) ? data.filter((item): item is string => typeof item === 'string') : [];
        },
    });
    const entries = useQuery({
        ...queryDefaults,
        queryKey: computed(() => [...scope.value, 'entries', kind.value, page.value, pending.value ? null : applied.value] as const),
        enabled: computed(() => listing.value && authorized.value && !pending.value),
        queryFn: ({ signal, queryKey: [, , locale, , , group, number, term] }) => listReferenceEntries(group, {
            params: { page: number, per_page: pageSize, q: term || undefined, locale }, signal, cache: false,
        }),
    });
    const write = useMutation({
        mutationFn: ({ kind: group, id, payload }: Save) => id ? updateReferenceEntry(group, id, payload) : createReferenceEntry(group, payload),
        retry: false,
    });
    const failure = computed(() => filters.error.value ?? entries.error.value);
    const groups = computed(() => (filters.data.value ?? [kind.value]).filter((item) => !['countries', 'regions', 'cities'].includes(item)));
    const rows = computed(() => entries.data.value?.data ?? []);
    const meta = computed(() => entries.data.value?.meta);
    const searching = computed(() => entries.isFetching.value || pending.value);
    const error = computed(() => failure.value ? errorMessage(failure.value) : '');
    const errorState = computed(() => readFailure(failure.value).state);
    const refresh = () => filters.error.value ? filters.refetch() : entries.refetch();
    return { viewer, authorized, groups, groupsLoading: filters.isFetching, groupsFailed: filters.isError,
        kind, page, pageSize, search, applied, apply, searching, rows, meta, error, errorState, refresh, saveEntry: write.mutateAsync };
}

type LookupPage<T> = { data: T[]; meta: { last_page: number } };
type LookupParams = { locale: string; q?: string; page: number };

function useReferencePages<T>(
    key: 'choices' | 'link-options', active: Ref<number | string | null>, catalogs: Ref<readonly string[]>,
    fetchPage: (catalog: string, params: LookupParams, signal: AbortSignal) => Promise<LookupPage<T>>,
) {
    const { scope, authorized } = useReferenceScope();
    const { search, applied, pending } = useReferenceSearch();
    const enabled = computed(() => authorized.value && active.value !== null && catalogs.value.length > 0 && !pending.value);
    const pages = useInfiniteQuery({
        ...queryDefaults,
        queryKey: computed(() => [...scope.value, key, active.value, catalogs.value, pending.value ? null : applied.value] as const),
        enabled,
        initialPageParam: 1,
        queryFn: async ({ signal, pageParam, queryKey: [, , locale, , , , sources, term] }) => {
            const params = { locale, q: term || undefined, page: pageParam };
            const groups = await Promise.all(sources.map(source => fetchPage(source, params, signal)));
            return { rows: groups.flatMap(group => group.data), last: Math.max(...groups.map(group => group.meta?.last_page ?? 1)) };
        },
        getNextPageParam: (last, _, page) => page < last.last ? page + 1 : undefined,
    });
    const results = computed(() => pages.data.value?.pages.flatMap(page => page.rows) ?? []);
    const loading = computed(() => pending.value || pages.isFetching.value);
    function loadMore() {
        if (enabled.value && pages.hasNextPage.value && !pages.isFetching.value && !pages.isError.value) void pages.fetchNextPage();
    }
    function retry() {
        if (!enabled.value || pages.isFetching.value) return;
        return pages.isFetchNextPageError.value ? pages.fetchNextPage() : pages.refetch();
    }
    return { search, results, loading, failed: pages.isError, hasMore: pages.hasNextPage, loadMore, retry };
}

export function useReferenceParents(
    kind: Ref<string>, record: Ref<Entry | null>, rows: Ref<readonly AdminReferenceEntry[]>, searching: Ref<boolean>,
) {
    const { scope, authorized } = useReferenceScope();
    const language = useLanguageStore();
    const open = ref(false);
    const target = ref<(Parent & { locale: string }) | null>(null);
    const country = computed(() => kind.value === 'legal_forms');
    const field = computed(() => country.value ? 'country_id' : 'parent_id');
    const required = computed(() => ['subcategories', 'technologies', 'technology_specializations', 'legal_forms'].includes(kind.value));
    const sources = computed(() => record.value && !record.value.lpk ? parentKinds[kind.value] ?? [] : []);
    const source = computed(() => target.value?.owner ? record.value?.parent_kind : target.value?.source);
    // Positions can have a profession as parent instead of a node in the category picker.
    const lookupSources = computed(() => sources.value.filter(group => group !== 'categories' && group !== 'subcategories'));
    const active = computed(() => open.value ? kind.value : null);
    const options = useReferencePages('choices', active, lookupSources, async (source, params, signal) => {
        const { data: { data, meta } } = await loadReferencePage(source, {
            params: { ...params, per_page: 50 }, signal, cache: false,
        });
        return { meta, data: data.map(row => ({
            source, id: row.id, code: row.code, label: row.name, value: source === 'countries' ? row.id : row.registry_id,
        })) };
    });

    function select(option: Parent | null) {
        target.value = option ? { ...option, locale: language.current } : null;
    }
    function close() {
        open.value = false;
        options.search.value = '';
    }
    watch(record, (entry) => {
        close();
        select(country.value && entry?.country_id ? { source: 'countries', id: entry.country_id }
            : entry?.parent_id && entry.id ? { source: kind.value, id: entry.id, owner: true, label: entry.parent_name ?? undefined } : null);
    }, { flush: 'sync' });

    const listedParent = computed(() => {
        if (!target.value?.owner) return null;
        const row = rows.value.find((row) => row.id === target.value?.id);
        return row?.parent_id === record.value?.parent_id ? row?.parent_name : null;
    });
    const resolve = computed(() => {
        if (target.value?.owner && (searching.value || listedParent.value)) return null;
        return target.value && (!target.value.label || target.value.locale !== language.current) ? target.value : null;
    });
    const selected = useQuery({
        ...queryDefaults,
        queryKey: computed(() => [...scope.value, 'parent', resolve.value?.source, resolve.value?.id,
            resolve.value?.owner ? record.value?.parent_id : null] as const),
        enabled: computed(() => authorized.value && !!resolve.value),
        queryFn: async ({ signal, queryKey: [, , locale, , , source, id, parent] }) => {
            if (!source || !id) return null;
            const { data } = await listReferenceEntries(source, { params: { ids: [id], per_page: 1, locale }, signal, cache: false });
            return data.find((entry) => entry.id === id && (parent == null || entry.parent_id === parent)) ?? null;
        },
    });
    const labelFailed = computed(() => !!resolve.value && (selected.isError.value || selected.data.value === null));
    const label = computed(() => {
        if (listedParent.value) return listedParent.value;
        const entry = selected.data.value;
        if (labelFailed.value) return language.text('common.reference.unavailable');
        if (!entry || !resolve.value) return target.value?.locale === language.current ? target.value.label ?? '' : '';
        if (resolve.value.owner) return entry.parent_name ?? '';
        return String(entry.labels[language.current] || entry.name);
    });
    const choices = computed(() => {
        const available = options.results.value.filter(({ value }) => value != null && (country.value || value !== record.value?.registry_id));
        return [...new Map(available.map(item => [item.value, item])).values()];
    });
    // A missing saved label must not block searching or paging through replacements.
    const unavailable = computed(() => open.value ? options.failed.value : labelFailed.value);
    const loading = computed(() => open.value ? options.loading.value : selected.isFetching.value);
    watch([loading, choices], () => {
        if (open.value && !loading.value && !choices.value.length) options.loadMore();
    });
    function retry() {
        if (open.value) void options.retry();
        else if (authorized.value && labelFailed.value) void selected.refetch();
    }
    return { country, field, required, sources, source, open, search: options.search, select, close, label, choices,
        unavailable, labelFailed, loading, hasMore: options.hasMore, loadMore: options.loadMore, retry };
}

type Relation = { value: OccupationLinkKind; catalogs: readonly string[] };

export function useOccupationLinks(profession: () => number, relation: Ref<Relation>, enabled: Ref<boolean>) {
    const { scope, authorized } = useReferenceScope();
    const active = computed(() => authorized.value && enabled.value ? profession() : null);
    const links = useQuery({
        ...queryDefaults,
        queryKey: computed(() => [...scope.value, 'links', active.value, relation.value.value] as const),
        enabled: computed(() => active.value !== null),
        queryFn: async ({ signal, queryKey: [, , , , , id, kind] }) => {
            if (id === null) return null;
            return (await loadOccupationLinks(id, kind, { signal })).data;
        },
    });
    const catalogs = computed(() => relation.value.value === 'category' ? [] : relation.value.catalogs);
    const suggestions = useReferencePages('link-options', active, catalogs, (catalog, params, signal) =>
        listReferenceEntries(catalog, { params: { ...params, per_page: 15 }, signal, cache: false }));
    const write = useMutation({
        mutationFn: (input: AdminOccupationLinksInput) => saveOccupationLinks(profession(), relation.value.value, input),
        retry: false,
    });
    const reload = () => Promise.all([links.refetch(), suggestions.retry()]);
    return {
        response: links.data, loading: links.isFetching, readError: links.error, search: suggestions.search,
        searching: suggestions.loading, results: suggestions.results, lookupFailed: suggestions.failed,
        hasMore: suggestions.hasMore, loadMore: suggestions.loadMore, retryLookup: suggestions.retry,
        saving: write.isPending, saveLinks: write.mutateAsync, reload,
    };
}

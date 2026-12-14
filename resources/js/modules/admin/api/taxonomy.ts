import { computed, type Ref } from 'vue';
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import api from '@/api/client';
import { adminApi } from '@/api/admin';
import * as apiRoutes from '@/generated/apiRoutes';
import type { AdminOccupationMergeInput, AdminOccupationMergeResponse, AdminTaxonomyContextResponse, AdminTaxonomyImportInput, AdminTaxonomyReleaseResponse, AdminTaxonomyPage, AdminTaxonomyQualityResponse, AdminTaxonomyPath } from '@/types/openapi.generated';
import { listReferenceEntries } from './index';
import { useReferenceScope } from './occupationLinks';

const defaults = { gcTime: 0, retry: false, refetchOnWindowFocus: false };
export type TaxonomyIssue = keyof AdminTaxonomyQualityResponse['data']['problems'];

export function useTaxonomyQuality() {
    const { scope, authorized } = useReferenceScope();
    return useQuery({
        ...defaults,
        queryKey: computed(() => [...scope.value, 'quality'] as const),
        enabled: authorized,
        queryFn: async ({ signal }) => {
            const response = await adminApi.get<AdminTaxonomyQualityResponse>(apiRoutes.audienceAdminTaxonomyQuality(), { signal, cache: false });
            return response.data;
        },
    });
}

export function useTaxonomyBranch(props: { parentId?: number; query?: string; issue?: TaxonomyIssue }, page: Ref<number>) {
    const { scope, authorized } = useReferenceScope();
    return useQuery({
        ...defaults,
        queryKey: computed(() => [...scope.value, 'tree', props.parentId, props.query, props.issue, page.value] as const),
        enabled: authorized,
        queryFn: ({ signal, queryKey: [, , locale, , , parent, query, issue, current] }) =>
            adminApi.get<AdminTaxonomyPage>(apiRoutes.audienceAdminTaxonomyTree(), {
                params: { locale, parent_id: parent, q: query || undefined, issue, page: current, per_page: 15 },
                signal, cache: false,
            }),
    });
}

export async function fetchTaxonomyEntry(row: AdminTaxonomyPath, locale: string, signal: AbortSignal) {
    const response = await listReferenceEntries(row.kind, { params: { ids: [row.id], locale, per_page: 1 }, signal, cache: false });
    return response.data.find((entry) => entry.registry_id === row.registry_id);
}

export function useTaxonomyExchange() {
    const { scope } = useReferenceScope();
    const cache = useQueryClient();
    const exchange = useMutation({
        retry: false,
        mutationFn: async (input?: AdminTaxonomyImportInput) => {
            const result = input
                ? await adminApi.post<AdminTaxonomyReleaseResponse>(apiRoutes.audienceAdminTaxonomyImport(), input, { timeout: 180_000 })
                : await adminApi.get<AdminTaxonomyReleaseResponse>(apiRoutes.audienceAdminTaxonomyRelease(), { cache: false });
            return result.data;
        },
        onSuccess: async (_, input) => {
            if (input) await cache.invalidateQueries({ queryKey: scope.value });
        },
    });

    return {
        exportUrl: api.getUri({ url: apiRoutes.audienceAdminTaxonomyExport() }),
        release: exchange.data,
        busy: exchange.isPending,
        error: exchange.error,
        preview: () => exchange.mutate(undefined),
        install: (checksum: string, editorialChecksum: string) => exchange.mutateAsync({ checksum, editorial_checksum: editorialChecksum }),
    };
}

export function useTaxonomyContext(id: Ref<number>) {
    const { scope, authorized } = useReferenceScope();
    return useQuery({
        ...defaults,
        queryKey: computed(() => [...scope.value, 'context', id.value] as const),
        enabled: computed(() => authorized.value && id.value > 0),
        queryFn: async ({ queryKey: [, , , , , key], signal }) => {
            const response = await adminApi.get<AdminTaxonomyContextResponse>(apiRoutes.audienceAdminTaxonomyContext(key), { signal, cache: false });
            return response.data;
        },
    });
}

export function useOccupationMerge(id: Ref<number>) {
    const { scope } = useReferenceScope();
    const cache = useQueryClient();
    const merge = useMutation({
        retry: false,
        mutationFn: async (input?: AdminOccupationMergeInput) => {
            const response = input
                ? await adminApi.post<AdminOccupationMergeResponse>(apiRoutes.audienceAdminTaxonomyMergeApply(id.value), input)
                : await adminApi.get<AdminOccupationMergeResponse>(apiRoutes.audienceAdminTaxonomyMergePreview(id.value), { cache: false });
            return response.data;
        },
        onSuccess: (_, input) => {
            if (input) {
                void cache.invalidateQueries({ queryKey: scope.value });
                void cache.invalidateQueries({ queryKey: ['admin-occupation-aliases'] });
            }
        },
    });
    return { run: merge.mutateAsync, busy: merge.isPending };
}

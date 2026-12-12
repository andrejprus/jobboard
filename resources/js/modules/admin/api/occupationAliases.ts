import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { AccountResponse, AdminOccupationAlias, AdminOccupationAliasInput, AdminOccupationAliasPage, AdminOccupationAliasResponse } from '@/types/openapi.generated';
import { useAuthStore } from '@/stores/auth';
import { useMutation, useQuery } from '@tanstack/vue-query';
import { computed, type Ref } from 'vue';

export function useOccupationAliases(entry: number, enabled: Ref<boolean>, locale: Ref<string>, page: Ref<number>) {
    const auth = useAuthStore();
    const listing = useQuery({
        queryKey: computed(() => ['admin-occupation-aliases', (auth.user as AccountResponse['data'] | null)?.id, entry, locale.value, page.value]),
        queryFn: ({ signal }) => adminApi.get<AdminOccupationAliasPage>(apiRoutes.audienceAdminTaxonomyAliasesIndex(entry), {
            cache: false, signal, params: { locale: locale.value, page: page.value, per_page: 10 },
        }),
        enabled, gcTime: 0, retry: false, refetchOnWindowFocus: false,
    });
    const mutation = useMutation({
        mutationFn: ({ original, values }: { original?: AdminOccupationAlias; values: AdminOccupationAliasInput }) => original
            ? adminApi.patch<AdminOccupationAliasResponse>(apiRoutes.audienceAdminTaxonomyAliasesUpdate(entry, original.id), {
                ...values, revision: original.revision,
            })
            : adminApi.post<AdminOccupationAliasResponse>(apiRoutes.audienceAdminTaxonomyAliasesStore(entry), values),
    });

    return {
        result: listing.data, loading: listing.isFetching, readError: listing.error, refresh: listing.refetch,
        saveAlias: mutation.mutateAsync, saving: mutation.isPending,
    };
}

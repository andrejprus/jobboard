import { computed, shallowRef, watch, type ComputedRef } from 'vue';
import { useMutation, useQuery, useQueryClient, type QueryKey } from '@tanstack/vue-query';
import { ApiError } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { SystemDatasetSyncResponse } from '@/types/openapi.generated';
import { previewSettingsDataset, syncSettingsDataset } from './api';

type Notice = { variant: 'success' | 'info' | 'danger'; message: string };

export function useSettingsDatasetSync(statusKey: ComputedRef<QueryKey>) {
    const language = useLanguageStore();
    const { text: t } = language;
    const queryClient = useQueryClient();
    const plan = shallowRef<SystemDatasetSyncResponse['data'] | null>(null);
    const notice = shallowRef<Notice | null>(null);
    const confirmationError = shallowRef('');

    const { refetch, isFetching: isPreviewing } = useQuery({
        queryKey: computed(() => [...statusKey.value, 'settings-preview']),
        queryFn: ({ signal }) => previewSettingsDataset({ signal }),
        enabled: false,
        gcTime: 0,
        retry: false,
    });
    const { mutateAsync, isPending: isApplying } = useMutation({ mutationFn: syncSettingsDataset });

    function closePreview() {
        plan.value = null;
        confirmationError.value = '';
    }

    watch(statusKey, () => {
        closePreview();
        notice.value = null;
    });

    async function openPreview() {
        if (isPreviewing.value || isApplying.value || plan.value) return;
        const key = statusKey.value;
        notice.value = null;
        try {
            const result = await refetch({ throwOnError: true });
            if (key !== statusKey.value || !result.data) return;
            if (result.data.data.missing.length) plan.value = result.data.data;
            else notice.value = { variant: 'info', message: t('platform_datasets.complete') };
        } catch (issue) {
            if (key === statusKey.value) notice.value = { variant: 'danger', message: errorMessage(issue) };
        }
    }

    async function apply() {
        if (!plan.value || isApplying.value) return;
        const key = statusKey.value;
        confirmationError.value = '';
        try {
            const { data } = await mutateAsync({ revision: plan.value.revision });
            if (key !== statusKey.value) return;
            closePreview();
            notice.value = data.inserted.length
                ? { variant: 'success', message: t('platform_datasets.added', undefined, {
                    count: formatNumber(data.inserted.length, undefined, language.current),
                }) }
                : { variant: 'info', message: t('platform_datasets.complete') };
            void queryClient.invalidateQueries({ queryKey: key, exact: true });
        } catch (issue) {
            if (key !== statusKey.value) return;
            if (issue instanceof ApiError && issue.status === 409) {
                closePreview();
                notice.value = { variant: 'danger', message: t('platform_datasets.conflict') };
                void queryClient.invalidateQueries({ queryKey: key, exact: true });
            } else {
                confirmationError.value = errorMessage(issue);
            }
        }
    }

    return { plan, notice, confirmationError, isPreviewing, isApplying, openPreview, closePreview, apply };
}

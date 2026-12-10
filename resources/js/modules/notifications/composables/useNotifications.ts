import { computed, toValue, type MaybeRefOrGetter } from 'vue';
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import { refreshWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import {
    listCandidateNotifications, listEmployerNotifications, readAllCandidateNotifications, readAllEmployerNotifications,
    readCandidateNotification, readEmployerNotification,
} from '../api';
import type { AccountResponse } from '@/types/openapi.generated';
import type { NotificationAudience, NotificationCategory, NotificationPage } from '../types';

interface FeedFilters {
    cursor?: string;
    category?: NotificationCategory;
    unread?: boolean;
    limit?: number;
}

export function useNotifications(
    audience: MaybeRefOrGetter<NotificationAudience>,
    company: MaybeRefOrGetter<string | number | undefined>,
    filters: MaybeRefOrGetter<FeedFilters>,
) {
    const auth = useAuthStore();
    const language = useLanguageStore();
    const cache = useQueryClient();
    const scope = computed(() => ['notification-feed', (auth.user as AccountResponse['data'] | null)?.id, toValue(audience), toValue(company)?.toString()] as const);
    const feed = useQuery({
        queryKey: computed(() => [...scope.value, language.current, toValue(filters)] as const),
        enabled: () => Boolean(scope.value[1]),
        staleTime: 0,
        gcTime: 0,
        queryFn: ({ signal, queryKey: [, , role, companyId, , options] }): Promise<NotificationPage> => {
            const list = role === 'employer' ? listEmployerNotifications : listCandidateNotifications;
            return list({
                signal,
                cache: false,
                params: {
                    company_id: role === 'employer' ? companyId : undefined,
                    pagination: 'cursor',
                    cursor: options.cursor,
                    category: options.category,
                    unread: options.unread ? 1 : undefined,
                    limit: options.limit,
                },
            });
        },
    });
    const mutation = useMutation({
        mutationFn: async ({ key, id }: { key: typeof scope.value; id?: string | number }) => {
            const [, , role, companyId] = key;
            const options = { params: { company_id: companyId } };
            if (role === 'candidate') {
                return id == null ? readAllCandidateNotifications() : readCandidateNotification(id);
            }
            return id == null ? readAllEmployerNotifications(options) : readEmployerNotification(id, {}, options);
        },
        onSuccess: async (_, { key }) => {
            refreshWorkspaceIndicators();
            await cache.invalidateQueries({ queryKey: key.slice(0, 3) });
        },
    });
    return { feed, mutation, markRead: (id?: string | number) => mutation.mutateAsync({ key: scope.value, id }) };
}

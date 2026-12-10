import { onMounted, onUnmounted, ref, toValue, watch } from 'vue';
import { useRoute } from 'vue-router';

const updated = 'workspace-indicators-updated';

export function refreshWorkspaceIndicators() {
    window.dispatchEvent(new Event(updated));
}

export function useWorkspaceIndicators(audience, selectedCompany = null) {
    const route = useRoute();
    const messages = ref(0);
    const notifications = ref(0);
    let activeAudience;
    let activeCompany;
    let request;
    const companyForRequest = () => toValue(audience) === 'employer'
        ? selectedCompany?.value?.id ?? null
        : null;

    async function refresh() {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        const company = companyForRequest();
        const role = toValue(audience);
        if (role !== activeAudience || company !== activeCompany) {
            activeAudience = role;
            activeCompany = company;
            messages.value = 0;
            notifications.value = 0;
        }
        if (!role || (role === 'employer' && company === null)) return;
        const params = { pagination: 'cursor', limit: 1, ...(company ? { company_id: company } : {}) };
        const [inbox, notices] = await Promise.allSettled([
            import('@/modules/messaging/api/unread').then(({ unreadConversations }) =>
                controller.signal.aborted ? 0 : unreadConversations(role, company, controller.signal)),
            import('@/modules/notifications/api').then(({ listEmployerNotifications, listCandidateNotifications }) => {
                if (controller.signal.aborted) return;
                const list = role === 'employer' ? listEmployerNotifications : listCandidateNotifications;
                return list({ signal: controller.signal, params });
            }),
        ]);
        if (controller.signal.aborted) return;
        messages.value = inbox.status === 'fulfilled' ? inbox.value : 0;
        notifications.value = notices.status === 'fulfilled' ? Number(notices.value?.meta?.unread ?? notices.value?.unread) || 0 : 0;
    }

    watch([() => route.fullPath, () => toValue(audience), companyForRequest], refresh, { immediate: true });
    onMounted(() => window.addEventListener(updated, refresh));
    onUnmounted(() => {
        request?.abort();
        window.removeEventListener(updated, refresh);
    });
    return { messages, notifications };
}

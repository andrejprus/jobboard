import { onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { chatApi } from '@/modules/messaging/api/chatApi';
import { listCandidateNotifications, listEmployerNotifications } from '@/modules/notifications/api';

const updated = 'workspace-indicators-updated';

export function refreshWorkspaceIndicators() {
    window.dispatchEvent(new Event(updated));
}

export function useWorkspaceIndicators(audience, selectedCompany = null) {
    const route = useRoute();
    const messages = ref(0);
    const notifications = ref(0);
    const listNotifications = audience === 'employer' ? listEmployerNotifications : listCandidateNotifications;
    let activeCompany;
    let request;
    const companyForRequest = () => audience === 'employer'
        ? route.query.company_id ?? selectedCompany?.value?.id ?? null
        : null;

    async function refresh() {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        const company = companyForRequest();
        if (company !== activeCompany) {
            activeCompany = company;
            messages.value = 0;
            notifications.value = 0;
        }
        if (audience === 'employer' && company === null) return;
        const params = { pagination: 'cursor', limit: 1, ...(company ? { company_id: company } : {}) };
        const [inbox, notices] = await Promise.allSettled([
            chatApi(audience, company).unread(controller.signal),
            listNotifications({ signal: controller.signal, params }),
        ]);
        if (controller.signal.aborted) return;
        messages.value = inbox.status === 'fulfilled' ? inbox.value : 0;
        notifications.value = notices.status === 'fulfilled' ? Number(notices.value?.meta?.unread ?? notices.value?.unread) || 0 : 0;
    }

    watch([() => route.fullPath, companyForRequest], refresh, { immediate: true });
    onMounted(() => window.addEventListener(updated, refresh));
    onUnmounted(() => {
        request?.abort();
        window.removeEventListener(updated, refresh);
    });
    return { messages, notifications };
}

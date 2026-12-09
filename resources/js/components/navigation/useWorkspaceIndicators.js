import { onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '@/services/api';

export function useWorkspaceIndicators(audience) {
    const route = useRoute();
    const messages = ref(0);
    const notifications = ref(0);
    let request;

    async function refresh() {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        const config = { signal: controller.signal, params: route.query.company_id ? { company_id: route.query.company_id } : {} };
        const [inbox, notices] = await Promise.allSettled([
            api.get(`/v1/${audience}/messages`, config),
            api.get(`/v1/${audience}/notifications`, { ...config, params: { ...config.params, per_page: 1 } }),
        ]);
        if (controller.signal.aborted) return;
        const threads = inbox.status === 'fulfilled' ? inbox.value?.data : null;
        messages.value = Array.isArray(threads) ? threads.reduce((total, item) => total + (Number(item.unread_count) || 0), 0) : 0;
        notifications.value = notices.status === 'fulfilled' ? Number(notices.value?.data?.unread) || 0 : 0;
    }

    watch(() => route.fullPath, refresh, { immediate: true });
    onMounted(() => window.addEventListener('workspace-indicators-updated', refresh));
    onUnmounted(() => {
        request?.abort();
        window.removeEventListener('workspace-indicators-updated', refresh);
    });
    return { messages, notifications };
}

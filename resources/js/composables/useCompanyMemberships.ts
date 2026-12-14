import { onMounted, onScopeDispose, ref, watch } from 'vue';
import type { listCompanyMemberships } from '@/modules/companies/api';
import { useAuthStore } from '@/stores/auth';

type Memberships = Awaited<ReturnType<typeof listCompanyMemberships>>;
const updated = 'employer-companies-updated';

export function useCompanyMemberships() {
    const auth = useAuthStore();
    const companies = ref<Memberships['data']>([]);
    const defaultCompanyId = ref<Memberships['default_company_id']>(null);
    const loading = ref(false);
    let pending: AbortController | undefined;

    async function refresh() {
        pending?.abort();
        companies.value = [];
        defaultCompanyId.value = null;
        loading.value = auth.isEmployer;
        if (!auth.isEmployer) return;

        const request = new AbortController();
        pending = request;
        try {
            const { listCompanyMemberships } = await import('@/modules/companies/api');
            if (request.signal.aborted) return;
            const response = await listCompanyMemberships({ signal: request.signal });
            if (request.signal.aborted) return;
            companies.value = Array.isArray(response.data) ? response.data : [];
            defaultCompanyId.value = response.default_company_id;
        } catch {
            // Company actions are available once membership has been confirmed.
        } finally {
            if (request === pending) loading.value = false;
        }
    }

    watch(() => auth.isEmployer ? auth.user : null, refresh, { immediate: true });
    onMounted(() => window.addEventListener(updated, refresh));
    onScopeDispose(() => {
        pending?.abort();
        window.removeEventListener(updated, refresh);
    });

    return { companies, defaultCompanyId, loading };
}

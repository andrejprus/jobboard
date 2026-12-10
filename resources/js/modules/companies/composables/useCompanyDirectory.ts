import { computed, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { apiValidationErrors } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { PublicCompanyDirectoryResponse } from '@/types/openapi.generated';
import { listPublicCompanies } from '../api';

export interface CompanyDirectorySelection {
    q: string;
    country_code: string | null;
    industry_id: number | null;
    size: string;
    verified: boolean;
    has_jobs: boolean;
}

function positiveInt(value: unknown): number | null {
    if (typeof value !== 'string' || !/^\d+$/u.test(value)) return null;
    const number = Number(value);
    return Number.isSafeInteger(number) && number > 0 ? number : null;
}

function toQuery(selection: CompanyDirectorySelection, page: number) {
    return {
        q: selection.q.trim() || undefined,
        country_code: selection.country_code || undefined,
        industry_id: selection.industry_id == null ? undefined : String(selection.industry_id),
        size: selection.size.trim() || undefined,
        verified: selection.verified ? '1' : undefined,
        has_jobs: selection.has_jobs ? '1' : undefined,
        page: page > 1 ? String(page) : undefined,
    };
}

export function useCompanyDirectory() {
    const route = useRoute();
    const router = useRouter();
    const language = useLanguageStore();
    const filters = computed<CompanyDirectorySelection>(() => ({
        q: typeof route.query.q === 'string' ? route.query.q : '',
        country_code: typeof route.query.country_code === 'string' ? route.query.country_code.toUpperCase() : null,
        industry_id: positiveInt(route.query.industry_id),
        size: typeof route.query.size === 'string' ? route.query.size : '',
        verified: route.query.verified === '1',
        has_jobs: route.query.has_jobs === '1',
    }));
    const filtered = computed(() => Object.values(filters.value).some(Boolean));
    const page = computed(() => positiveInt(route.query.page) ?? 1);
    const result = shallowRef<PublicCompanyDirectoryResponse>();
    const loading = ref(true);
    const error = ref('');
    const fieldErrors = shallowRef<Record<string, string[]>>({});
    const revision = ref(0);

    watch([filters, page, () => language.current, revision], async ([selection, currentPage, , attempt], previous, onCleanup) => {
        const controller = new AbortController();
        const { signal } = controller;
        onCleanup(() => controller.abort());
        loading.value = true;
        error.value = '';
        fieldErrors.value = {};
        const params = toQuery(selection, currentPage);
        const fresh = previous.length > 0 && previous[3] !== attempt;
        try {
            const response = await listPublicCompanies({ params, signal, fresh });
            if (!signal.aborted) result.value = response.data;
        } catch (reason) {
            if (signal.aborted) return;
            error.value = errorMessage(reason);
            fieldErrors.value = apiValidationErrors(reason);
        } finally {
            if (!signal.aborted) loading.value = false;
        }
    }, { immediate: true });

    return {
        filters, filtered, page, result, loading, error, fieldErrors,
        retry: () => { revision.value += 1; },
        apply: (next: CompanyDirectorySelection) => router.push({ query: toQuery(next, 1) }),
        clear: () => router.push({ query: {} }),
        changePage: (next: number) => router.push({ query: toQuery(filters.value, next) }),
    };
}

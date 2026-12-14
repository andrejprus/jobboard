import { toPageUrl } from '@/router/pageAddress';
import { computed, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { apiValidationErrors } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { PublicCompanyDirectoryResponse } from '@/types/openapi.generated';
import { listPublicCompanies } from '../api';

import { fromQuery, positiveInt, toQuery } from '../components/public/directoryCriteria';
import type { CompanyDirectorySelection } from '../components/public/directoryCriteria';

export type { CompanyDirectorySelection } from '../components/public/directoryCriteria';

type DirectoryPage = {
    data: PublicCompanyDirectoryResponse['data'];
    meta: Pick<PublicCompanyDirectoryResponse['meta'], 'current_page' | 'last_page' | 'total'>;
};

function takeInitialPage(locale: string, page: number): DirectoryPage | undefined {
    const node = document.getElementById('initial-companies');
    if (!node) return;
    node.remove();
    try {
        const payload = JSON.parse(node.textContent ?? '');
        if (typeof payload?.uri === 'string' && toPageUrl(payload.uri) === toPageUrl(location.pathname + location.search) && payload.locale === locale
            && payload.meta?.current_page === page && Number.isInteger(payload.meta.last_page) && Number.isInteger(payload.meta.total)
            && Array.isArray(payload.data) && payload.data.every((row: DirectoryPage['data'][number]) =>
                Number.isInteger(row?.id) && typeof row.name === 'string' && typeof row.slug === 'string')) {
            return { data: payload.data, meta: payload.meta };
        }
    } catch { /* The regular directory request recovers from malformed initial data. */ }
}

export function useCompanyDirectory() {
    const route = useRoute();
    const router = useRouter();
    const language = useLanguageStore();
    const filters = computed(() => fromQuery(route.query));
    const filtered = computed(() => Object.keys(toQuery(filters.value)).some((key) => key !== 'sort'));
    const page = computed(() => positiveInt(route.query.page) ?? 1);
    const result = shallowRef<DirectoryPage>();
    const loading = ref(true);
    const error = ref('');
    const fieldErrors = shallowRef<Record<string, string[]>>({});
    const revision = ref(0);

    watch([filters, page, () => language.current, revision], async ([selection, currentPage, , attempt], previous, onCleanup) => {
        if (!previous.length) {
            const initial = takeInitialPage(language.current, currentPage);
            if (initial) {
                result.value = initial;
                loading.value = false;
                return;
            }
        }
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
        apply: (next: CompanyDirectorySelection) => router.push({ query: { lang: route.query.lang, ...toQuery(next) } }),
        clear: () => router.push({ query: { lang: route.query.lang } }),
        changePage: (next: number) => router.push({ query: { lang: route.query.lang, ...toQuery(filters.value, next) } }),
    };
}

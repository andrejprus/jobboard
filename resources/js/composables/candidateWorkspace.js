import { onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { ApplicationStatus } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { readFailure } from '@/api/errors';

export const card = 'workspace-panel workspace-panel-elevated';
export const input = 'form-control workspace-field mt-1';
export const button = 'ui-button workspace-button workspace-button-secondary';
export const primary = 'ui-button workspace-button';
export const link = 'ui-link';

/**
 * @param {(config: { params: { search: string }, signal: AbortSignal }) => Promise<{ data: { name: string }[] }>} request
 * @returns {import('@/components/forms/autocomplete').SuggestionLoader}
 */
export function companySuggestions(request) {
    return async (query, signal) => {
        const { data } = await request({ params: { search: query }, signal });
        return data.map(({ name }) => name);
    };
}

/**
 * Results are valid only for the current text, user and sharing dialog.
 * A request may still complete after abort when it was shared by the API cache.
 * @param {(config: { params: { search: string }, signal: AbortSignal }) => Promise<{ data: { id: number, name: string }[] }>} request
 * @param {() => string | number | undefined} context
 */
export function useCompanyLookup(request, context) {
    const language = useLanguageStore();
    const search = ref('');
    const results = shallowRef([]);
    const selectedCompany = ref(null);
    const pending = ref(false);
    const issue = ref('');
    const hasSearched = ref(false);
    const suggestCompanies = companySuggestions(request);
    let active;

    function reset() {
        active?.abort();
        active = undefined;
        results.value = [];
        selectedCompany.value = null;
        pending.value = false;
        issue.value = '';
        hasSearched.value = false;
    }

    watch(context, () => { search.value = ''; reset(); }, { flush: 'sync' });
    watch([search, () => language.current], reset, { flush: 'sync' });
    onBeforeUnmount(reset);

    async function lookup() {
        const term = search.value.trim();
        if (!term || pending.value) return;
        reset();
        active = new AbortController();
        const { signal } = active;
        pending.value = true;
        try {
            const response = await request({ params: { search: term }, signal });
            if (signal.aborted) return;
            results.value = response.data;
            hasSearched.value = true;
        } catch (error) {
            if (!signal.aborted) issue.value = failure(error, language.text('common.reference.unavailable'));
        } finally {
            if (!signal.aborted) {
                pending.value = false;
                active = undefined;
            }
        }
    }

    return { search, suggestCompanies, lookup, pending, selectedCompany, results, issue, hasSearched, reset };
}

export function failure(error, fallback) {
    return Object.values(error?.response?.data?.errors ?? {}).flat().find(Boolean) || errorMessage(error, fallback);
}

/**
 * @template Data
 * @param {(page: number) => Promise<{ data: Data, meta?: { current_page?: number, last_page?: number } }>} load
 */
export function useCandidateResource(load) {
    const { text } = useLanguageStore();
    const data = ref(/** @type {Data | null} */ (null));
    const meta = ref(/** @type {{ current_page?: number, last_page?: number }} */ ({}));
    const busy = ref(true);
    const error = ref('');
    const errorState = ref('error');
    let requestId = 0;

    async function refresh(page = 1) {
        const id = ++requestId;
        busy.value = true;
        error.value = '';
        errorState.value = 'error';

        try {
            const response = await load(page);
            if (id !== requestId) return;
            data.value = response.data;
            meta.value = response.meta ?? {};
        } catch (reason) {
            if (id !== requestId) return;
            const issue = readFailure(reason);
            errorState.value = issue.state;
            if (!issue.retain) {
                data.value = null;
                meta.value = {};
            }
            error.value = failure(reason, text('errors.sectionLoadFailed'));
        } finally {
            if (id === requestId) busy.value = false;
        }
    }

    onMounted(() => refresh());
    onBeforeUnmount(() => { ++requestId; });

    return { data, meta, busy, error, errorState, refresh };
}

const isoDate = (value) => typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d/.test(value) ? `${value.replace(' ', 'T')}Z` : value;

export const moment = (value) => formatDate(isoDate(value), {
    dateStyle: 'medium', timeStyle: 'short',
});

export const day = (value) => formatDate(isoDate(value), {
    year: 'numeric', month: 'short', day: 'numeric',
});

export { statusLabel } from '@/localization/statusLabel';

/** @param {{status: string, public_status?: string}} application */
export function candidateApplicationStatus({ status, public_status: publicStatus }) {
    return status === ApplicationStatus.OfferAccepted ? status : (publicStatus ?? status);
}

export const activityMetrics = [
    { key: 'profile_views', label: 'candidate.dashboard.activity.profileViews', hint: 'candidate.dashboard.activity.profileViewsHint' },
    { key: 'resume_views', label: 'candidate.dashboard.activity.resumeViews', hint: 'candidate.dashboard.activity.resumeViewsHint' },
    { key: 'resume_downloads', label: 'candidate.dashboard.activity.resumeDownloads', hint: 'candidate.dashboard.activity.resumeDownloadsHint' },
    { key: 'companies_invited', label: 'candidate.dashboard.activity.companyInvites', hint: 'candidate.dashboard.activity.companyInvitesHint' },
];

export function useMutation() {
    const { text } = useLanguageStore();
    const saving = ref(false);
    const notice = ref('');
    const issue = ref('');
    const errors = ref({});

    async function mutate(action, message = '') {
        if (saving.value) return false;
        saving.value = true;
        notice.value = '';
        issue.value = '';
        errors.value = {};

        try {
            await action();
            notice.value = message;
            return true;
        } catch (error) {
            errors.value = validationErrors(error);
            issue.value = failure(error, text('errors.saveFailed'));
            return false;
        } finally {
            saving.value = false;
        }
    }

    return { saving, notice, issue, errors, mutate };
}

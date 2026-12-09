import { onBeforeUnmount, onMounted, ref } from 'vue';
import { errorMessage } from '@/services/api';

export const card = 'rounded-xl border border-slate-200 bg-white p-5 shadow-sm';
export const input = 'mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-primary-600 focus:ring-primary-600';
export const button = 'inline-flex items-center justify-center rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50';
export const primary = 'inline-flex items-center justify-center rounded-md bg-primary-700 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-800 disabled:opacity-50';
export const link = 'font-medium text-primary-700 underline decoration-primary-300 underline-offset-2 hover:text-primary-900';

export function failure(error, fallback) {
    return Object.values(error?.response?.data?.errors ?? {}).flat().find(Boolean) || errorMessage(error, fallback);
}

export function useCandidateResource(load) {
    const data = ref(null);
    const meta = ref({});
    const busy = ref(true);
    const error = ref('');
    let requestId = 0;

    async function refresh(page = 1) {
        const id = ++requestId;
        busy.value = true;
        error.value = '';

        try {
            const response = await load(page);
            if (id !== requestId) return;
            data.value = response.data;
            meta.value = response.meta ?? {};
        } catch (reason) {
            if (id !== requestId) return;
            error.value = failure(reason, 'This section could not be loaded.');
        } finally {
            if (id === requestId) busy.value = false;
        }
    }

    onMounted(() => refresh());
    onBeforeUnmount(() => { ++requestId; });

    return { data, meta, busy, error, refresh };
}

const isoDate = (value) => /^\d{4}-\d{2}-\d{2} \d/.test(value) ? `${value.replace(' ', 'T')}Z` : value;

export const moment = (value, timezone) => new Date(isoDate(value)).toLocaleString(document.documentElement.lang || undefined, {
    dateStyle: 'medium', timeStyle: 'short', ...(timezone ? { timeZone: timezone } : {}),
});

export const day = (value) => value ? new Date(value.length === 10 ? `${value}T00:00:00` : isoDate(value)).toLocaleDateString(document.documentElement.lang || undefined, {
    year: 'numeric', month: 'short', day: 'numeric',
}) : '';

export const statusLabel = (status) => ({
    sent: 'Sent',
    pending: 'Pending',
    viewed: 'Viewed',
    reviewed: 'Under review',
    interview: 'Interview',
    offer: 'Job offer',
    hired: 'Hired',
    rejected: 'Rejected',
    withdrawn: 'Withdrawn',
    closed: 'Job closed',
    invited: 'Invitation pending',
    accepted: 'Confirmed',
    declined: 'Declined',
    reschedule_requested: 'Time proposed',
    cancelled: 'Cancelled',
    approved: 'Approved',
})[status] ?? status;

export const activityMetrics = [
    { key: 'profile_views', label: 'Employers who viewed your profile', hint: 'Distinct signed-in employer accounts' },
    { key: 'resume_downloads', label: 'Resume downloads', hint: 'Authorized downloads by employers' },
    { key: 'companies_invited', label: 'Companies that invited you to apply', hint: 'Distinct companies with recorded invitations' },
];

export function useMutation() {
    const saving = ref(false);
    const notice = ref('');
    const issue = ref('');

    async function mutate(action, message = '') {
        if (saving.value) return false;
        saving.value = true;
        notice.value = '';
        issue.value = '';

        try {
            await action();
            notice.value = message;
            return true;
        } catch (error) {
            issue.value = failure(error, 'The change could not be saved.');
            return false;
        } finally {
            saving.value = false;
        }
    }

    return { saving, notice, issue, mutate };
}

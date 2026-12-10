import { onBeforeUnmount, onMounted, ref } from 'vue';
import { ApplicationStatus } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';

export const card = 'workspace-panel workspace-panel-elevated';
export const input = 'form-control workspace-field mt-1';
export const button = 'ui-button workspace-button workspace-button-secondary';
export const primary = 'ui-button workspace-button';
export const link = 'ui-link';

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
            error.value = failure(reason, text('errors.sectionLoadFailed'));
        } finally {
            if (id === requestId) busy.value = false;
        }
    }

    onMounted(() => refresh());
    onBeforeUnmount(() => { ++requestId; });

    return { data, meta, busy, error, refresh };
}

const isoDate = (value) => typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d/.test(value) ? `${value.replace(' ', 'T')}Z` : value;

export const moment = (value) => formatDate(isoDate(value), {
    dateStyle: 'medium', timeStyle: 'short',
});

export const day = (value) => formatDate(isoDate(value), {
    year: 'numeric', month: 'short', day: 'numeric',
});

const statusMessages = {
    sent: 'candidate.status.sent',
    submitted: 'candidate.status.submitted',
    pending: 'candidate.status.pending',
    viewed: 'candidate.status.viewed',
    reviewed: 'candidate.status.reviewed',
    reviewing: 'candidate.status.reviewed',
    shortlisted: 'candidate.status.shortlisted',
    interview: 'candidate.status.interview',
    offer: 'candidate.status.offer',
    offer_accepted: 'offers.applicationStatus.offer_accepted',
    hired: 'candidate.status.hired',
    rejected: 'candidate.status.rejected',
    withdrawn: 'candidate.status.withdrawn',
    closed: 'candidate.status.closed',
    invited: 'candidate.status.invited',
    accepted: 'candidate.status.accepted',
    declined: 'candidate.status.declined',
    reschedule_requested: 'candidate.status.reschedule_requested',
    cancelled: 'candidate.status.cancelled',
    approved: 'candidate.status.approved',
};

export function statusLabel(status) {
    return Object.hasOwn(statusMessages, status) ? useLanguageStore().text(statusMessages[status], status) : status;
}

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

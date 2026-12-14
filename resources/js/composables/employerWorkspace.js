import api from '@/api/client';
import { computed, onScopeDispose, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { formatDate as localizedDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { employerApi } from '../api/employer';
import { readFailure } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';

export const primaryButton = 'ui-button workspace-button';
export const secondaryButton = 'ui-button workspace-button workspace-button-secondary';
export const field = 'form-control workspace-field';
export const panel = 'workspace-panel';

export function useCompanyContext() {
    const route = useRoute();
    const companyId = computed(() => typeof route.query.company_id === 'string' ? route.query.company_id : null);
    const params = computed(() => companyId.value ? { company_id: companyId.value } : {});
    const scoped = (path, query = {}) => ({ path, query: { ...params.value, ...query } });

    return { companyId, params, scoped };
}

export function useWorkspaceData(path, options = {}) {
    const { companyId, params, scoped } = useCompanyContext();
    const auth = useAuthStore();
    const language = useLanguageStore();
    const data = ref(null);
    const meta = ref({});
    const response = ref(null);
    const loading = ref(true);
    const error = ref('');
    const errorState = ref('error');
    const stale = ref(false);
    const refreshing = computed(() => loading.value && data.value !== null);
    const hasNext = computed(() => Boolean(response.value?.links?.next));
    let controller;
    let loadedScope;

    function clear() {
        loadedScope = undefined;
        data.value = null;
        response.value = null;
        meta.value = {};
    }

    async function fetchPage(append, preserve = false) {
        const page = append ? (meta.value.current_page ?? 1) + 1 : 1;
        controller?.abort();
        const active = new AbortController();
        controller = active;
        const endpoint = typeof path === 'function' ? path() : path;
        const values = { ...params.value, ...options.filters?.() };
        // An editor may keep mounted fields while its labels refresh. Any change
        // to the user, company, record or filters must still invalidate its data.
        const locale = options.preserveOnLocaleChange ? null : options.locale?.() ?? language.current;
        const scope = JSON.stringify([auth.user?.id, endpoint, values, locale]);
        if (scope !== loadedScope || (!append && !preserve)) clear();
        error.value = '';
        errorState.value = 'error';
        stale.value = false;
        if (!endpoint && !options.request) {
            loading.value = false;
            return;
        }

        loading.value = true;
        try {
            const config = {
                params: { ...values, ...(append ? { page } : {}) }, signal: active.signal,
                ...(preserve ? { fresh: true } : {}),
            };
            const result = options.request ? await options.request(config) : await employerApi.get(endpoint, config);
            if (controller !== active) return;
            data.value = append && data.value !== null ? [...data.value, ...result.data] : result.data;
            response.value = result;
            meta.value = result.meta ?? {};
            loadedScope = scope;
        } catch (issue) {
            if (controller === active && !active.signal.aborted) {
                const failure = readFailure(issue);
                errorState.value = failure.state;
                stale.value = data.value !== null && failure.retain;
                if (!stale.value) clear();
                error.value = errorMessage(issue);
            }
        } finally {
            if (controller === active) loading.value = false;
        }
    }

    const load = () => fetchPage(false);
    const refresh = () => fetchPage(false, true);
    const loadNext = () => hasNext.value && !loading.value ? fetchPage(true) : undefined;
    watch([companyId, () => auth.user?.id, () => typeof path === 'function' ? path() : path, () => options.filters?.(), () => options.locale?.()],
        options.preserveOnLocaleChange ? refresh : load, { immediate: true });
    onScopeDispose(() => controller?.abort());

    return { data, meta, response, loading, refreshing, error, errorState, stale, load, refresh, hasNext, loadNext, params, scoped };
}

export function useOperation() {
    const saving = ref(false);
    const notice = ref('');
    const problem = ref('');
    const errors = ref({});

    async function submit(action, success = '') {
        if (saving.value) return;
        saving.value = true;
        notice.value = '';
        problem.value = '';
        errors.value = {};

        try {
            const result = await action();
            notice.value = success;
            return result;
        } catch (error) {
            errors.value = validationErrors(error);
            problem.value = messageFor(error);
        } finally {
            saving.value = false;
        }
    }

    return { saving, notice, problem, errors, submit };
}

export function messageFor(error) {
    const response = error?.response?.data;
    const details = Object.values(response?.errors ?? {}).flat();
    return details.length ? details.join(' ') : response?.message || useLanguageStore().text('errors.actionFailed');
}

export function formatDate(date) {
    if (!date) return '—';
    const value = date.includes('T') ? date : date.replace(' ', 'T') + 'Z';
    return localizedDate(value, {
        dateStyle: 'medium', timeStyle: 'short',
    });
}

const labels = {
    pending: 'candidate.status.sent',
    viewed: 'candidate.status.viewed',
    reviewed: 'candidate.status.reviewed',
    shortlisted: 'candidate.status.shortlisted',
    interview: 'candidate.status.interview',
    offer: 'candidate.status.offer',
    offer_accepted: 'offers.applicationStatus.offer_accepted',
    hired: 'employer.ui.hired',
    rejected: 'candidate.status.rejected',
    withdrawn: 'candidate.status.withdrawn',
    invited: 'candidate.status.invited',
    accepted: 'offers.status.accepted',
    declined: 'candidate.status.declined',
    reschedule_requested: 'candidate.status.reschedule_requested',
    cancelled: 'candidate.status.cancelled',
    completed: 'common.status.completed',
    approved: 'candidate.status.approved',
    verified: 'common.status.verified',
    unverified: 'common.status.unverified',
    remote: 'enums.interview_format.remote.label',
    onsite: 'enums.interview_format.onsite.label',
    phone: 'enums.interview_format.phone.label',
    open: 'enums.task_status.open.label',
    in_progress: 'enums.task_status.in_progress.label',
    done: 'enums.task_status.done.label',
    active: 'common.ui.active',
    draft: 'offers.status.draft',
    published: 'common.ui.published',
    paused: 'jobs.lifecycle.paused',
    closed: 'common.ui.closed',
    archived: 'jobs.lifecycle.archived',
    expired: 'offers.status.expired',
    pause: 'jobs.lifecycle.pause',
    publish: 'jobForm.ui.publish-vacancy',
    extend: 'jobs.lifecycle.extend',
    archive: 'jobs.lifecycle.archive',
    copy: 'resumes.ui.copy',
    close: 'common.ui.close',
    low: 'common.priority.low',
    normal: 'common.priority.normal',
    high: 'common.priority.high',
    urgent: 'common.priority.urgent',
    company_owner: 'employer.team.role.owner',
    company_administrator: 'employer.team.role.administrator',
    hr_manager: 'employer.team.role.hrManager',
    hiring_manager: 'employer.team.role.hiringManager',
    recruiter: 'enums.team_member_role.recruiter.label',
    interviewer: 'employer.team.role.interviewer',
    viewer: 'employer.team.role.viewer',
};

export function humanize(code) {
    if (Object.hasOwn(labels, code)) return useLanguageStore().text(labels[code]);
    return typeof code === 'string' ? code.replaceAll('_', ' ').replace(/^./, (character) => character.toUpperCase()) : '—';
}

export function endpoint(path, query = {}) {
    const parameters = new URLSearchParams(Object.entries(query).filter(([, value]) => value !== '' && value !== null && value !== undefined));
    const suffix = parameters.size ? '?' + parameters : '';
    return api.getUri({ url: path }) + suffix;
}

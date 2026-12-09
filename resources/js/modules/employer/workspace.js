import { computed, onScopeDispose, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { employerApi } from './api';

export const primaryButton = 'inline-flex min-h-11 items-center rounded-md bg-primary px-3 py-2 text-sm font-semibold text-on-primary hover:bg-action-hover disabled:cursor-not-allowed disabled:opacity-50';
export const secondaryButton = 'inline-flex min-h-11 items-center rounded-md border border-control bg-surface px-3 py-2 text-sm font-semibold text-strong hover:bg-canvas disabled:cursor-not-allowed disabled:opacity-50';
export const field = 'min-h-11 w-full rounded-md border-control bg-surface text-sm';
export const panel = 'rounded-xl border border-subtle bg-surface p-5';

export function useCompanyContext() {
    const route = useRoute();
    const companyId = computed(() => typeof route.query.company_id === 'string' ? route.query.company_id : null);
    const params = computed(() => companyId.value ? { company_id: companyId.value } : {});
    const scoped = (path, query = {}) => ({ path, query: { ...params.value, ...query } });

    return { companyId, params, scoped };
}

export function useWorkspaceData(path, options = {}) {
    const { companyId, params, scoped } = useCompanyContext();
    const data = ref(null);
    const meta = ref({});
    const response = ref(null);
    const loading = ref(true);
    const error = ref('');
    let controller;

    async function load() {
        controller?.abort();
        const active = new AbortController();
        controller = active;
        const endpoint = typeof path === 'function' ? path() : path;
        data.value = null;
        response.value = null;
        meta.value = {};
        error.value = '';
        if (!endpoint) {
            loading.value = false;
            return;
        }

        loading.value = true;
        try {
            const result = await employerApi.get(endpoint, {
                params: { ...params.value, ...options.filters?.() }, signal: active.signal,
            });
            if (controller !== active) return;
            data.value = result.data;
            response.value = result;
            meta.value = result.meta ?? {};
        } catch (issue) {
            if (controller === active && !active.signal.aborted) error.value = messageFor(issue);
        } finally {
            if (controller === active) loading.value = false;
        }
    }

    watch([companyId, () => typeof path === 'function' ? path() : path, () => options.filters?.()], load, { immediate: true });
    onScopeDispose(() => controller?.abort());

    return { data, meta, response, loading, error, load, params, scoped };
}

export function useOperation() {
    const saving = ref(false);
    const notice = ref('');
    const problem = ref('');

    async function submit(action, success = '') {
        if (saving.value) return;
        saving.value = true;
        notice.value = '';
        problem.value = '';

        try {
            const result = await action();
            notice.value = success;
            return result;
        } catch (error) {
            problem.value = messageFor(error);
        } finally {
            saving.value = false;
        }
    }

    return { saving, notice, problem, submit };
}

export function messageFor(error) {
    const response = error?.response?.data;
    const details = Object.values(response?.errors ?? {}).flat();
    return details.length ? details.join(' ') : response?.message ?? 'The request could not be completed.';
}

export function formatDate(date, timezone) {
    if (!date) return '—';
    const value = new Date(date.includes('T') ? date : date.replace(' ', 'T') + 'Z');
    return value.toLocaleString(undefined, {
        dateStyle: 'medium', timeStyle: 'short', ...(timezone ? { timeZone: timezone } : {}),
    });
}

export function humanize(status) {
    if (status === 'pending') return 'Sent';
    return typeof status === 'string' ? status.replaceAll('_', ' ').replace(/^./, (character) => character.toUpperCase()) : '—';
}

export function endpoint(path, query = {}) {
    const parameters = new URLSearchParams(Object.entries(query).filter(([, value]) => value !== '' && value !== null && value !== undefined));
    const suffix = parameters.size ? '?' + parameters : '';
    return '/api/v1/employer' + path + suffix;
}

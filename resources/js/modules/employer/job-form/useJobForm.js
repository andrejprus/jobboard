import { computed, nextTick, onScopeDispose, reactive, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { employerApi } from '../api';
import { fieldId, fieldStage, hydrate, steps, validateStep } from './jobFormFields';

const BASE = '/job-form';
const AUTOSAVE_MS = 850;

export function useJobForm() {
    const route = useRoute();
    const router = useRouter();
    const options = ref(null);
    const draftId = ref(null);
    const revision = ref(null);
    const draftStatus = ref('');
    const form = reactive(hydrate());
    const selectedSkills = ref([]);
    const stage = ref('basics');
    const loading = ref(true);
    const saving = ref(false);
    const publishing = ref(false);
    const errors = ref({});
    const error = ref('');
    const savedAt = ref('');
    const savedSnapshot = ref('');
    const initialized = ref(false);
    const activeJob = computed(() => Number(route.params.id) || null);
    const params = computed(() => route.query.company_id ? { company_id: route.query.company_id } : {});
    const snapshot = computed(() => JSON.stringify(form));
    const dirty = computed(() => initialized.value && snapshot.value !== savedSnapshot.value);
    const currentScope = computed(() => JSON.stringify([activeJob.value, params.value.company_id ?? null]));
    const editable = computed(() => !loading.value && options.value && (activeJob.value || options.value.can_create));
    const status = computed(() => {
        if (publishing.value) return 'Publishing vacancy…';
        if (saving.value) return 'Saving draft…';
        if (error.value && dirty.value) return 'Draft has unsaved changes';
        if (dirty.value) return 'Unsaved changes';
        return savedAt.value ? 'Draft saved' : 'Draft not started';
    });

    let timer;
    let inFlight;
    let controller;
    let editorScope = '';
    let clientKey;

    function startNewSession() {
        clientKey = globalThis.crypto?.randomUUID?.() ?? undefined;
    }

    function accept(record) {
        Object.assign(form, hydrate(record?.form));
        draftId.value = record?.id ?? null;
        revision.value = record?.revision ?? null;
        draftStatus.value = record?.status ?? '';
        selectedSkills.value = record?.skills ?? [];
        savedAt.value = record?.updated_at ?? '';
        savedSnapshot.value = snapshot.value;
    }

    function message(issue, fallback) {
        return issue?.response?.data?.message ?? fallback;
    }

    async function initialize({ refresh = false } = {}) {
        const scope = currentScope.value;
        const requestedDraft = Number(route.query.draft_id) || null;
        if (!refresh && initialized.value && editorScope === scope && requestedDraft && requestedDraft === draftId.value) return;

        clearTimeout(timer);
        controller?.abort();
        controller = new AbortController();
        const signal = controller.signal;
        initialized.value = false;
        loading.value = true;
        options.value = null;
        error.value = '';
        errors.value = {};
        stage.value = steps[0].value;
        const context = { params: params.value, signal };
        try {
            const hydrated = requestedDraft
                ? employerApi.get(`${BASE}/drafts/${requestedDraft}`, context)
                : activeJob.value ? employerApi.get(`${BASE}/jobs/${activeJob.value}`, context) : Promise.resolve({ data: null });
            const [catalog, record] = await Promise.all([employerApi.get(`${BASE}/options`, context), hydrated]);
            if (signal.aborted) return;
            if (record.data && (record.data.job_id ?? null) !== activeJob.value) {
                throw new Error('This draft belongs to another vacancy.');
            }
            options.value = catalog.data;
            accept(record.data);
            editorScope = scope;
            startNewSession();
            initialized.value = true;
        } catch (issue) {
            if (!signal.aborted) error.value = message(issue, issue.message || 'The vacancy editor could not be opened.');
        } finally {
            if (!signal.aborted) loading.value = false;
        }
    }

    function schedule() {
        clearTimeout(timer);
        if (!dirty.value || !editable.value || publishing.value || draftStatus.value === 'published') return;
        timer = setTimeout(() => persist().catch(() => undefined), AUTOSAVE_MS);
    }

    watch([currentScope, () => route.query.draft_id], () => initialize(), { immediate: true });
    watch(snapshot, () => {
        if (initialized.value) {
            error.value = '';
            schedule();
        }
    });

    async function showErrors(validation) {
        errors.value = Object.fromEntries(Object.entries(validation ?? {}).map(([key, messages]) => [key.replace(/^form\./, ''), messages]));
        const first = Object.keys(errors.value)[0];
        if (!first) return;
        stage.value = fieldStage(first);
        await nextTick();
        if (first === 'description' && !document.getElementById(fieldId(first))) await nextTick();
        const exact = document.getElementById(fieldId(first));
        const container = document.getElementById(fieldId(first.split('.').slice(0, 2).join('.')));
        const fallback = document.querySelector('#job-form-error-summary');
        (exact ?? container?.querySelector('input, select, textarea, button') ?? fallback)?.focus();
    }

    async function persist({ report = false } = {}) {
        clearTimeout(timer);
        if (!editable.value || draftStatus.value === 'published') return null;
        if (inFlight) {
            await inFlight;
            if (!dirty.value) return draftId.value;
        }
        if (draftId.value && !dirty.value) return draftId.value;

        const formData = snapshot.value;
        const data = JSON.parse(formData);
        const context = { params: params.value };
        const scope = currentScope.value;
        const operation = draftId.value
            ? employerApi.patch(`${BASE}/drafts/${draftId.value}`, { revision: revision.value, form: data }, context)
            : employerApi.post(`${BASE}/drafts`, {
                form: data, job_id: activeJob.value, client_key: clientKey,
            }, context);
        inFlight = operation;
        error.value = '';
        saving.value = true;

        try {
            let { data: record } = await operation;
            if (currentScope.value !== scope || !initialized.value) return null;
            if (record.reused && record.status === 'draft') {
                const response = await employerApi.patch(`${BASE}/drafts/${record.id}`, { revision: record.revision, form: data }, context);
                record = response.data;
                if (currentScope.value !== scope || !initialized.value) return null;
            }
            draftId.value = record.id;
            revision.value = record.revision;
            draftStatus.value = record.status;
            savedAt.value = record.updated_at;
            savedSnapshot.value = formData;
            if (String(route.query.draft_id ?? '') !== String(record.id)) {
                await router.replace({ query: { ...route.query, draft_id: String(record.id) } });
            }
            if (dirty.value) schedule();
            return record.id;
        } catch (issue) {
            if (currentScope.value === scope) {
                if (report || issue?.response?.status === 422) errors.value = Object.fromEntries(
                    Object.entries(issue?.response?.data?.errors ?? {}).map(([key, messages]) => [key.replace(/^form\./, ''), messages]),
                );
                error.value = message(issue, 'The draft could not be saved.');
            }
            throw issue;
        } finally {
            if (inFlight === operation) {
                inFlight = null;
                saving.value = false;
            }
        }
    }

    async function nextStep(next, current) {
        const previousIndex = steps.findIndex((entry) => entry.value === current);
        const nextIndex = steps.findIndex((entry) => entry.value === next);
        if (nextIndex <= previousIndex) return true;
        const invalid = validateStep(current, form);
        if (Object.keys(invalid).length) {
            await showErrors(invalid);
            return false;
        }
        errors.value = {};
        return true;
    }

    async function publish({ reopen = false } = {}) {
        if (publishing.value) return;
        publishing.value = true;
        error.value = '';
        errors.value = {};
        try {
            let id = await persist({ report: true });
            if (dirty.value) id = await persist({ report: true });
            if (!id) return;
            const response = await employerApi.post(`${BASE}/drafts/${id}/publish`, {
                revision: revision.value,
                intent: activeJob.value && !reopen ? 'save' : 'publish',
            }, { params: params.value });
            accept(response.data);
            if (response.data.published_job?.id) {
                await router.push({ path: `/employer/jobs/${response.data.published_job.id}`, query: params.value });
            }
        } catch (issue) {
            const validation = issue?.response?.data?.errors;
            if (validation) await showErrors(validation);
            else error.value = message(issue, 'The vacancy could not be updated.');
        } finally {
            publishing.value = false;
        }
    }

    function warnBeforeUnload(event) {
        if (!dirty.value) return;
        event.preventDefault();
        event.returnValue = '';
    }

    if (typeof window !== 'undefined') window.addEventListener('beforeunload', warnBeforeUnload);
    onBeforeRouteLeave(() => !dirty.value || window.confirm('Leave without saving these vacancy changes?'));
    onScopeDispose(() => {
        clearTimeout(timer);
        controller?.abort();
        if (typeof window !== 'undefined') window.removeEventListener('beforeunload', warnBeforeUnload);
    });

    return {
        options, form, selectedSkills, activeJob, draftId, draftStatus, stage, loading, saving, publishing,
        editable, dirty, status, error, errors, params, persist, nextStep, publish,
        reload: () => initialize({ refresh: true }),
    };
}

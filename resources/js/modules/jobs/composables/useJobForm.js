import { pagePath } from '../../../router/pagePath.ts';
import { computed, nextTick, onScopeDispose, reactive, ref, watch } from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import { JobDraftStatus, JobFormIntent } from '@/generated/enums';
import { apiValidationErrors } from '@/api/errors';
import { loadReferencePage } from '@/api/references';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { jobEditorApi } from '../api/editor';
import { draftPayload, fieldId, fieldSnapshot, fieldStage, hydrate, sectionSnapshots, steps, validateStep } from '../schemas/jobFormFields';

const AUTOSAVE_MS = 850;
const INITIAL_DRAFT_REVISION = 1;
const JOB_SOURCE_CONFLICT = 'jobboard_messages.draft_job_conflict';
const EMPTY_SECTIONS = sectionSnapshots(hydrate());

export function useJobForm() {
    const language = useLanguageStore();
    const { text: t } = language;
    const route = useRoute();
    const router = useRouter();
    const options = ref(null);
    const draftId = ref(null);
    const revision = ref(null);
    const draftStatus = ref('');
    const copiedFrom = ref(null);
    const mode = ref('creation');
    const form = reactive(hydrate());
    const selectedSkills = ref([]);
    const stage = ref('basics');
    const loading = ref(true);
    const saving = ref(false);
    const publishing = ref(false);
    const checkedSections = reactive(new Set());
    const editedIssues = reactive(new Set());
    const serverErrors = ref({});
    const error = ref('');
    const conflict = ref(null);
    const catalogError = ref(false);
    const savedAt = ref('');
    const savedSnapshot = ref('');
    const initialized = ref(false);
    const activeJob = computed(() => Number(route.params.id) || null);
    const companyId = computed(() => route.query.company_id ?? options.value?.company.id);
    const params = computed(() => companyId.value ? { company_id: String(companyId.value) } : {});
    const snapshot = computed(() => JSON.stringify(form));
    const dirty = computed(() => initialized.value && snapshot.value !== savedSnapshot.value);
    const errors = computed(() => {
        const sections = new Set([...checkedSections, ...Array.from(editedIssues, fieldStage)]);
        const visible = {};
        for (const section of sections) {
            for (const [field, messages] of Object.entries(validateStep(section, form, t))) {
                if (checkedSections.has(section) || editedIssues.has(field)) visible[field] = messages;
            }
        }
        return { ...visible, ...serverErrors.value };
    });
    const savedSections = computed(() => savedSnapshot.value ? sectionSnapshots(JSON.parse(savedSnapshot.value)) : {});
    const sectionStates = computed(() => {
        const current = sectionSnapshots(form);
        const saved = savedSections.value;
        const counts = {};
        for (const field of Object.keys(errors.value)) {
            const section = fieldStage(field);
            counts[section] = (counts[section] ?? 0) + 1;
        }

        return Object.fromEntries(steps.map(({ value }) => [value, {
            errors: counts[value] ?? 0,
            unsaved: current[value] !== saved[value],
            saved: Boolean(draftId.value && current[value] !== EMPTY_SECTIONS[value] && current[value] === saved[value]),
        }]));
    });
    const currentScope = computed(() => JSON.stringify([activeJob.value, route.query.company_id ?? null]));
    const editable = computed(() => !loading.value && options.value && (activeJob.value || options.value.can_create));
    const status = computed(() => {
        if (publishing.value) return t('jobs.editor.status.publishing');
        if (saving.value) return t('jobs.editor.status.saving');
        if (error.value && dirty.value) return t('jobs.editor.status.draftUnsaved');
        if (dirty.value) return t('jobs.editor.status.unsaved');
        return t(savedAt.value ? 'jobs.editor.status.saved' : 'jobs.editor.status.new');
    });

    let timer;
    let inFlight;
    let controller;
    let editorScope = '';
    let clientKey;
    let optionsLocale;
    let hydratedSnapshot;

    function startNewSession() {
        clientKey = globalThis.crypto?.randomUUID?.() ?? undefined;
    }

    function accept(record, initialForm) {
        Object.assign(form, hydrate(record?.form ?? initialForm));
        draftId.value = record?.id ?? null;
        revision.value = record?.revision ?? null;
        draftStatus.value = record?.status ?? '';
        copiedFrom.value = record?.copied_from_id ?? null;
        selectedSkills.value = record?.skills ?? [];
        savedAt.value = record?.updated_at ?? '';
        savedSnapshot.value = snapshot.value;
        hydratedSnapshot = savedSnapshot.value;
    }

    async function initialize({ refresh = false } = {}) {
        const scope = currentScope.value;
        const requestedDraft = Number(route.query.draft_id) || null;
        if (!refresh && initialized.value && editorScope === scope && requestedDraft === draftId.value) return;

        clearTimeout(timer);
        controller?.abort();
        controller = new AbortController();
        const signal = controller.signal;
        initialized.value = false;
        inFlight = null;
        saving.value = false;
        publishing.value = false;
        loading.value = true;
        options.value = null;
        catalogError.value = false;
        error.value = '';
        conflict.value = null;
        serverErrors.value = {};
        checkedSections.clear();
        editedIssues.clear();
        stage.value = steps[0].value;
        const context = { params: params.value, signal };
        const locale = language.current;
        try {
            const hydrated = requestedDraft
                ? jobEditorApi.readDraft(requestedDraft, context)
                : activeJob.value ? jobEditorApi.readJob(activeJob.value, context) : Promise.resolve({ data: null });
            const [catalog, record] = await Promise.all([jobEditorApi.options(context), hydrated]);
            if (signal.aborted) return;
            if (record.data && ((record.data.job_id ?? null) !== activeJob.value
                || (record.data.company_id != null && record.data.company_id !== catalog.data.company.id))) {
                error.value = t('jobForm.errors.wrongDraft');
                return;
            }
            if (catalog.data.next_page && record.data?.form) {
                const { department_id, recruiter_id } = record.data.form;
                const selected = {
                    ...(department_id && !catalog.data.departments.some(({ id }) => id === department_id) ? { department_id } : {}),
                    ...(recruiter_id && !catalog.data.recruiters.some(({ id }) => id === recruiter_id) ? { recruiter_id } : {}),
                };
                if (Object.keys(selected).length > 0) {
                    const { data } = await jobEditorApi.options({
                        signal, params: { company_id: catalog.data.company.id, ...selected },
                    });
                    if (signal.aborted) return;
                    if (data.selected_department) catalog.data.departments.push(data.selected_department);
                    if (data.selected_recruiter) catalog.data.recruiters.push(data.selected_recruiter);
                }
            }
            optionsLocale = locale;
            options.value = catalog.data;
            accept(record.data, catalog.data.company_defaults);
            mode.value = activeJob.value ? 'editing' : copiedFrom.value ? 'duplication' : requestedDraft ? 'draft' : 'creation';
            if (draftStatus.value === JobDraftStatus.Published || (activeJob.value && route.query.intent === JobFormIntent.Publish)) {
                stage.value = 'preview';
            }
            editorScope = JSON.stringify([activeJob.value, String(catalog.data.company.id)]);
            startNewSession();
            initialized.value = true;
        } catch (issue) {
            if (!signal.aborted) error.value = errorMessage(issue, t('jobForm.errors.open'));
        } finally {
            if (!signal.aborted) loading.value = false;
        }
    }

    function schedule() {
        clearTimeout(timer);
        if (!dirty.value || !editable.value || conflict.value || publishing.value || draftStatus.value === JobDraftStatus.Published) return;
        timer = setTimeout(() => persist().catch(() => undefined), AUTOSAVE_MS);
    }

    watch([currentScope, () => route.query.draft_id], () => initialize(), { immediate: true });
    watch([() => language.current, currentScope], async ([locale, scope], [previousLocale, previousScope], onCleanup) => {
        if (locale === previousLocale || scope !== previousScope) return;
        const ids = [...new Set([...form.required_skill_ids, ...form.preferred_skill_ids])];
        if (!ids.length) return;
        const request = new AbortController();
        onCleanup(() => request.abort());
        try {
            const { data } = await loadReferencePage('skills', { params: { ids, locale, per_page: ids.length }, signal: request.signal });
            if (request.signal.aborted) return;
            const entries = new Map(data.data.map(({ id, name }) => [id, name]));
            selectedSkills.value = selectedSkills.value.map((skill) => entries.has(skill.id) ? { ...skill, name: entries.get(skill.id) } : skill);
        } catch { /* The editor retains the selected labels if the catalog is unavailable. */ }
    });
    watch([() => language.current, options], async ([locale, currentOptions], _, onCleanup) => {
        if (!currentOptions || locale === optionsLocale) return;
        const request = new AbortController();
        onCleanup(() => request.abort());
        catalogError.value = false;
        try {
            const { data } = await jobEditorApi.options({
                signal: request.signal, params: { company_id: currentOptions.company.id },
            });
            if (!request.signal.aborted) {
                currentOptions.references = data.references;
                optionsLocale = locale;
            }
        } catch {
            if (!request.signal.aborted) catalogError.value = true;
        }
    });
    watch(snapshot, (now, before) => {
        const hydrated = hydratedSnapshot;
        hydratedSnapshot = undefined;
        if (!initialized.value || now === hydrated) return;
        if (!conflict.value) error.value = '';
        const previous = JSON.parse(before);
        if (!checkedSections.has(stage.value)) {
            // Validate dependent values too, for example an existing maximum after the minimum changes.
            const identify = (key) => key;
            const prior = validateStep(stage.value, previous, identify);
            for (const [field, messages] of Object.entries(validateStep(stage.value, form, identify))) {
                if (fieldSnapshot(previous, field) !== fieldSnapshot(form, field) || prior[field]?.[0] !== messages[0]) {
                    editedIssues.add(field);
                }
            }
        }
        if (Object.keys(serverErrors.value).length) {
            serverErrors.value = Object.fromEntries(Object.entries(serverErrors.value)
                .filter(([field]) => fieldSnapshot(previous, field) === fieldSnapshot(form, field)));
        }
        schedule();
    });

    function setErrors(validation, submitted) {
        serverErrors.value = Object.fromEntries(Object.entries(validation).map(([key, messages]) => {
            const field = key.replace(/^form\./, '');
            return [field === 'work_mode' ? 'work_format' : field, messages];
        }).filter(([field]) => fieldSnapshot(submitted, field) === fieldSnapshot(form, field)));
    }

    async function focusField(field) {
        const targetStage = fieldStage(field);
        stage.value = targetStage;
        await nextTick();
        if (['description', 'hiring_process_document'].includes(field)) {
            // Tiptap attaches its editable element after Vue mounts the step.
            await new Promise((resolve) => requestAnimationFrame(resolve));
            if (stage.value !== targetStage) return;
        }
        const parts = field.split('.');
        while (parts.length) {
            const element = document.getElementById(fieldId(parts.join('.')));
            const control = element?.matches('input, select, textarea, button, [contenteditable], [tabindex]')
                ? element : element?.querySelector('input, select, textarea, button, [contenteditable], [tabindex]');
            if (control) {
                control.focus();
                return;
            }
            parts.pop();
        }
        document.querySelector('#job-form-error-summary')?.focus();
    }

    async function focusFirst(errors) {
        const first = Object.keys(errors)[0];
        if (first) await focusField(first);
    }

    async function persist({ report = false } = {}) {
        clearTimeout(timer);
        if (!editable.value || conflict.value || draftStatus.value === JobDraftStatus.Published) return null;
        const editor = controller;
        if (inFlight) {
            await inFlight;
            return editor === controller ? persist({ report }) : null;
        }
        if (draftId.value && !dirty.value) return draftId.value;

        const formData = snapshot.value;
        const data = draftPayload(JSON.parse(formData));
        const context = { params: params.value };
        const current = () => controller === editor && !editor.signal.aborted && initialized.value;
        const operation = saveSnapshot(data, formData, context, current, report);
        inFlight = operation;
        try {
            return await operation;
        } finally {
            if (inFlight === operation) {
                inFlight = null;
                saving.value = false;
            }
        }
    }

    async function saveSnapshot(data, formData, context, current, report) {
        error.value = '';
        saving.value = true;

        async function linkSavedDraft(id) {
            if (String(route.query.draft_id ?? '') !== String(id)) {
                await router.replace({ query: { ...route.query, ...context.params, draft_id: String(id) } });
            }
        }

        try {
            const request = draftId.value
                ? jobEditorApi.update(draftId.value, revision.value, data, context)
                : jobEditorApi.create(data, activeJob.value, clientKey, context);
            let { data: record } = await request;
            if (!current()) return null;
            if (record.reused) {
                draftId.value = record.id;
                revision.value = record.revision;
                if (record.status !== JobDraftStatus.Draft || record.revision !== INITIAL_DRAFT_REVISION) {
                    conflict.value = 'revision';
                    error.value = t('jobs.editor.status.conflict');
                }
                await linkSavedDraft(record.id);
                if (!current() || conflict.value) return null;
                const response = await jobEditorApi.update(record.id, record.revision, data, context);
                record = response.data;
                if (!current()) return null;
            }
            draftId.value = record.id;
            revision.value = record.revision;
            draftStatus.value = record.status;
            savedAt.value = record.updated_at;
            savedSnapshot.value = formData;
            await linkSavedDraft(record.id);
            if (dirty.value) schedule();
            return record.id;
        } catch (issue) {
            if (current()) {
                if (issue?.response?.status === 422) {
                    setErrors(apiValidationErrors(issue), JSON.parse(formData));
                    if (report && !publishing.value) await focusFirst(serverErrors.value);
                }
                if (issue?.response?.status === 409 && (draftId.value || activeJob.value)) conflict.value = 'revision';
                error.value = errorMessage(issue, t('jobForm.errors.save'));
            }
            throw issue;
        }
    }

    async function nextStep(next, current, source) {
        if (source === 'list') return true;
        const previousIndex = steps.findIndex((entry) => entry.value === current);
        const nextIndex = steps.findIndex((entry) => entry.value === next);
        if (nextIndex <= previousIndex) return true;
        checkedSections.add(current);
        const invalid = Object.fromEntries(Object.entries(errors.value).filter(([field]) => fieldStage(field) === current));
        if (!Object.keys(invalid).length) return true;
        await focusFirst(invalid);
        return false;
    }

    async function publish({ reopen = false } = {}) {
        if (publishing.value || conflict.value) return;
        const editor = controller;
        publishing.value = true;
        error.value = '';
        try {
            let id;
            do {
                id = await persist({ report: true });
            } while (id && dirty.value);
            if (!id || editor.signal.aborted) return;
            const response = await jobEditorApi.publish(id, revision.value, activeJob.value && !reopen ? JobFormIntent.Save : JobFormIntent.Publish, { params: params.value });
            if (editor.signal.aborted) return;
            accept(response.data);
            serverErrors.value = {};
            checkedSections.clear();
        editedIssues.clear();
            if (response.data.published_job?.id) {
                await router.push({
                    path: pagePath('employer.jobs.show', { id: response.data.published_job.id }),
                    query: { ...params.value, setup: route.query.setup === '1' ? '1' : undefined },
                });
            }
        } catch (issue) {
            if (editor.signal.aborted) return;
            publishing.value = false;
            if (issue?.response?.status === 422) {
                setErrors(apiValidationErrors(issue), form);
                await focusFirst(serverErrors.value);
                if (!Object.keys(serverErrors.value).length) error.value = errorMessage(issue, t('jobForm.errors.publish'));
            } else {
                if (issue?.response?.status === 409) conflict.value = issue.code === JOB_SOURCE_CONFLICT ? 'source' : 'revision';
                error.value = errorMessage(issue, t('jobForm.errors.publish'));
            }
        } finally {
            if (controller === editor) publishing.value = false;
        }
    }

    function warnBeforeUnload(event) {
        if (!dirty.value) return;
        event.preventDefault();
        event.returnValue = '';
    }

    if (typeof window !== 'undefined') window.addEventListener('beforeunload', warnBeforeUnload);
    const canLeave = () => !dirty.value || window.confirm(t('jobForm.errors.leave'));

    function reloadDraft() {
        if (conflict.value === 'revision' && canLeave()) return initialize({ refresh: true });
    }

    async function changeCompany(id) {
        if (activeJob.value || copiedFrom.value || publishing.value) return false;
        if (Number(companyId.value) === id && options.value) return true;
        const failure = await router.push({ path: route.path, query: { company_id: String(id) } });
        return !failure;
    }

    onBeforeRouteLeave(canLeave);
    onBeforeRouteUpdate((next) => {
        const sameDraft = next.query.draft_id === route.query.draft_id || String(next.query.draft_id ?? '') === String(draftId.value ?? '');
        const sameCompany = next.query.company_id === route.query.company_id
            || (!route.query.company_id && next.query.company_id === String(options.value?.company.id));
        return (next.params.id === route.params.id && sameCompany && sameDraft) || canLeave();
    });
    onScopeDispose(() => {
        clearTimeout(timer);
        controller?.abort();
        if (typeof window !== 'undefined') window.removeEventListener('beforeunload', warnBeforeUnload);
    });

    return {
        options, form, selectedSkills, activeJob, draftId, draftStatus, copiedFrom, mode, stage, loading, saving, publishing,
        editable, dirty, status, savedAt, error, errors, sectionStates, conflict, reloadDraft,
        catalogError, params, changeCompany, persist, nextStep, publish, focusField,
        reload: () => initialize({ refresh: true }),
    };
}

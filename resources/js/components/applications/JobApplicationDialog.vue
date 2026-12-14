<script setup lang="ts">
import { onBeforeRouteUpdate } from 'vue-router';
import { useDraftGuard } from '@/composables/useDraftGuard';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { ScreeningQuestionType } from '@/generated/enums';
import { computed, onScopeDispose, ref, useId, watch } from 'vue';
import { submitApplication } from '@/modules/jobs/api/candidateJobs';
import { listResumes } from '@/modules/resumes/api';
import { FormCheckbox, FormErrorSummary, FormField } from '@/components/forms';
import { richTextPlain } from '@/components/forms/richTextContent';
import { validationErrors } from '@/components/forms/validationErrors';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useUploadProgress } from '@/composables/useUploadProgress';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { ApplicationSubmissionResponse, CandidateResume, PublicJob } from '@/types/openapi.generated';
import ApplicationCoverLetter from './ApplicationCoverLetter.vue';
import ApplicationResumePicker from './ApplicationResumePicker.vue';
import ApplicationScreeningQuestions from './ApplicationScreeningQuestions.vue';

const MAX_LETTER_LENGTH = 10000;
const props = defineProps<{ job: PublicJob }>();
const open = defineModel('open', { type: Boolean, default: false });
const emit = defineEmits<{ submitted: [ApplicationSubmissionResponse]; duplicate: [string] }>();
const { text: t } = useLanguageStore();
const id = useId();
const options = computed(() => {
    const application = props.job.form?.application;
    return application && !Array.isArray(application) ? application : {};
});
const requireResume = computed(() => Boolean(options.value.resume_required ?? true));
const allowUpload = computed(() => Boolean(options.value.resume_upload_allowed ?? true));
const requireLetter = computed(() => Boolean(options.value.cover_letter_required ?? false));
const questions = computed(() => (props.job.screening_questions ?? []).map((question, index) => typeof question === 'string'
    ? { id: index, label: question, type: ScreeningQuestionType.Textarea, max_length: 2000, required: false }
    : { ...question, id: question.id ?? index }));

const resumeFile = ref<File | null>(null);
const version = ref<string | number>('');
const resumes = ref<CandidateResume[]>([]);
const selectedResume = computed(() => resumes.value.find((document) => document.versions.some((entry) => entry.id === Number(version.value))));
const showUpload = computed(() => allowUpload.value && !version.value);
const page = ref(0);
const lastPage = ref(1);
const lookupError = ref('');
const loading = ref(false);
const letter = ref<string | Record<string, unknown> | null>('');
const answers = ref<Record<string, string | number | boolean | string[] | null>>(Object.create(null));
const confirmed = ref(false);
const busy = ref(false);
const uploadProgress = useUploadProgress();
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
let attempt: { content: string; file: File | null; key: string } | undefined;
const lifetime = new AbortController();
onScopeDispose(() => lifetime.abort());

const pickerId = `${id}-resume`;
const fileId = `${id}-resume-file`;
const letterId = `${id}-cover-letter`;
const confirmationId = `${id}-confirmation`;
const screeningId = `${id}-answers`;
const fieldIds = computed(() => ({
    job_id: undefined,
    idempotency_key: undefined,
    resume: resumes.value.length ? pickerId : (showUpload.value ? fileId : undefined),
    resume_id: resumes.value.length ? pickerId : undefined,
    resume_version_id: resumes.value.length ? pickerId : undefined,
    resume_file: showUpload.value ? fileId : undefined,
    cover_letter: letterId,
    cover_letter_document: letterId,
    confirmation: confirmationId,
    screening_answers: screeningId,
    ...Object.fromEntries(questions.value.map((question, index) => [`screening_answers.${question.id}`, `${screeningId}-${index}`])),
}));

async function loadResumes() {
    if (loading.value || page.value >= lastPage.value) return;
    loading.value = true;
    lookupError.value = '';
    const nextPage = page.value + 1;
    try {
        const data = await listResumes({ params: { page: nextPage }, signal: lifetime.signal });
        if (lifetime.signal.aborted) return;
        const documents = Array.isArray(data.data) ? data.data.filter((document) => document.versions?.length) : [];
        resumes.value = [...resumes.value, ...documents];
        page.value = nextPage;
        lastPage.value = Number(data.meta?.last_page ?? 1);
    } catch (error) {
        if (!lifetime.signal.aborted) lookupError.value = errorMessage(error, t('jobs.application.resumeLoadError'));
    } finally {
        if (!lifetime.signal.aborted) loading.value = false;
    }
}

watch(open, (shown) => {
    if (shown && page.value === 0) void loadResumes();
}, { immediate: true });

function requestKey(form: FormData) {
    const content = JSON.stringify(Array.from(form, ([key, value]) => [key, typeof value === 'string' ? value : null]));
    if (!attempt || attempt.content !== content || attempt.file !== resumeFile.value) {
        const key = globalThis.crypto.randomUUID?.()
            ?? Array.from(globalThis.crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        attempt = { content, file: resumeFile.value, key };
    }
    return attempt.key;
}

const plainLetter = computed(() => richTextPlain(letter.value).trim());
// Closing the panel preserves its data. Leaving the job destroys that draft.
const { confirmation, canLeave } = useDraftGuard(() => Boolean(
    plainLetter.value || resumeFile.value || version.value || confirmed.value
    || Object.values(answers.value).some(value => Array.isArray(value) ? value.length : value != null && value !== ''),
), () => busy.value);
onBeforeRouteUpdate((to, from) => to.params.slug === from.params.slug || canLeave());

const applicationIssues = computed<Record<string, string>>(() => {
    const issues: Record<string, string> = {};
    if ((requireResume.value && !selectedResume.value && !(allowUpload.value && resumeFile.value)) || (version.value && !selectedResume.value)) {
        const message = t(allowUpload.value ? 'jobs.detail.resumeMissing' : 'jobs.application.chooseSavedResume');
        if (resumes.value.length) issues.resume_version_id = message;
        if (showUpload.value) issues.resume_file = message;
        if (!resumes.value.length && !showUpload.value) issues.resume = message;
    }
    if (requireLetter.value && !plainLetter.value) issues.cover_letter = t('jobs.application.letterRequired');
    if (Array.from(plainLetter.value).length > MAX_LETTER_LENGTH) issues.cover_letter = t('jobs.application.letterLimit');
    if (!confirmed.value) issues.confirmation = t('jobs.application.confirmationRequired');
    return issues;
});

async function submit() {
    if (busy.value) return;
    errors.value = Object.fromEntries(Object.entries(applicationIssues.value).map(([field, message]) => [field, [message]]));
    failure.value = '';
    if (Object.keys(errors.value).length) return;
    const upload = allowUpload.value ? resumeFile.value : null;
    const form = new FormData();
    form.append('job_id', String(props.job.id));
    form.append('confirmation', '1');
    if (selectedResume.value) {
        form.append('resume_id', String(selectedResume.value.id));
        form.append('resume_version_id', String(version.value));
    } else if (upload) {
        form.append('resume_file', upload);
    }
    if (plainLetter.value) {
        form.append('cover_letter', plainLetter.value);
        if (typeof letter.value === 'object') form.append('cover_letter_document', JSON.stringify(letter.value));
    }
    if (props.job.screening_key) form.append('screening_key', props.job.screening_key);
    for (const [question, answer] of Object.entries(answers.value)) {
        if (Array.isArray(answer)) {
            for (const choice of answer) form.append(`screening_answers[${question}][]`, choice);
        } else if (answer != null && String(answer).trim()) {
            form.append(`screening_answers[${question}]`, String(answer).trim());
        }
    }

    busy.value = true;
    try {
        const request = {
            headers: { 'Idempotency-Key': requestKey(form) }, signal: lifetime.signal,
        };
        const { data } = upload
            ? await uploadProgress.send((onUploadProgress) => submitApplication(props.job.id, form, { ...request, onUploadProgress }))
            : await submitApplication(props.job.id, form, request);
        if (!lifetime.signal.aborted) emit('submitted', data);
    } catch (error) {
        if (lifetime.signal.aborted) return;
        const response = error && typeof error === 'object' && 'response' in error ? error.response : undefined;
        const status = response && typeof response === 'object' && 'status' in response ? response.status : undefined;
        if (status === 409) {
            emit('duplicate', errorMessage(error, t('jobs.application.duplicate')));
        } else if (status === 422) {
            errors.value = validationErrors(error);
            if (!Object.keys(errors.value).length) failure.value = errorMessage(error, t('jobs.application.closed'));
        } else {
            failure.value = errorMessage(error, t('jobs.application.submitError'));
        }
    } finally {
        if (!lifetime.signal.aborted) busy.value = false;
    }
}
</script>

<template>
    <UiModal v-model:open="open" scrollable editor-icon="send" :title="t('jobs.application.dialogTitle')" :close-label="t('common.ui.close')" :busy="busy" size="lg">
        <UiForm :id="id" validation-route="audience.candidate.apply" :validation-issues="applicationIssues" class="ui-editor-form" data-test="apply-form" @submit="submit">
            <section class="grid gap-2 rounded-md border border-subtle bg-canvas p-4 text-sm">
                <h3 data-autofocus tabindex="-1" class="wrap-anywhere font-semibold">
                    {{ job.title }} · {{ job.company?.name }}
                </h3>
            </section>
            <p v-if="failure" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert" data-test="apply-error">{{ failure }}</p>
            <FormErrorSummary :errors="errors" :field-ids="fieldIds" :title="t('auth.failure.validation')" focus-on-error />

            <ApplicationResumePicker v-model:version="version" v-model:file="resumeFile" :resumes="resumes" :picker-id="pickerId" :file-id="fileId"
                :show-upload="showUpload" :allow-upload="allowUpload" :required="requireResume" :disabled="busy" :loading="loading"
                :loaded="page > 0" :has-more="page < lastPage" :lookup-error="lookupError" :errors="errors" @load="loadResumes" />

            <ApplicationCoverLetter v-model="letter" :id="letterId" :required="requireLetter" :disabled="busy"
                :error="errors.cover_letter_document ?? errors.cover_letter" />

            <ApplicationScreeningQuestions v-model="answers" :questions="questions" :group-id="screeningId" :errors="errors" :disabled="busy" />

            <FormField :id="confirmationId" name="confirmation" :error="errors.confirmation"
                :description="t('jobs.application.disclosure', undefined, { company: job.company.name })" required :disabled="busy">
                <FormCheckbox icon="confirm" v-model="confirmed" :label="t('jobs.application.confirmation')" />
            </FormField>
            <UiProgress v-if="uploadProgress.active.value" :value="uploadProgress.percent.value" :label="t('resumes.library.uploading')" show-value />
        </UiForm>
        <template #footer>
            <UiButton icon="close" variant="secondary" :disabled="busy" @click="open = false">{{ t('editor.cancel') }}</UiButton>
            <UiButton icon="send" type="submit" :form="id" :disabled="busy" :loading="busy && !uploadProgress.active.value" data-test="send-application">{{ t(busy ? 'jobs.ui.submitting' : 'jobs.ui.submit-application') }}</UiButton>
        </template>
    </UiModal>
    <UiConfirmDialog v-bind="confirmation" />
</template>

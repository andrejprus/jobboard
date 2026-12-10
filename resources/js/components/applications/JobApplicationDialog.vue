<script setup>
import { ScreeningQuestionType } from '@/generated/enums';
import { computed, defineAsyncComponent, onScopeDispose, ref, useId, watch } from 'vue';
import { listApplicationResumes, submitApplication } from '@/modules/jobs/api';
import { FormCheckbox, FormErrorSummary, FormField, FormFileUpload, FormInput, FormMultiSelect, FormNumberInput, FormSelect, FormTextarea } from '@/components/forms';
import { richTextPlain } from '@/components/forms/richTextContent';
import { validationErrors } from '@/components/forms/validationErrors';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));
const MAX_FILE_SIZE = 10 * 1024 * 1024;
const MAX_LETTER_LENGTH = 10000;
const props = defineProps({ job: { type: Object, required: true } });
const open = defineModel('open', { type: Boolean, default: false });
const emit = defineEmits(['submitted', 'duplicate']);
const { text: t } = useLanguageStore();
const id = useId();
const options = computed(() => props.job.form?.application ?? {});
const requireResume = computed(() => options.value.resume_required ?? true);
const allowUpload = computed(() => options.value.resume_upload_allowed ?? true);
const requireLetter = computed(() => options.value.cover_letter_required ?? false);
const questions = computed(() => (props.job.screening_questions ?? []).map((question, index) => typeof question === 'string'
    ? { id: index, label: question, type: ScreeningQuestionType.Textarea, max_length: 2000, required: false }
    : question));

const resumeFile = ref(null);
const version = ref('');
const resumes = ref([]);
const selectedResume = computed(() => resumes.value.find(document => document.versions.some(entry => entry.id === version.value)));
const showUpload = computed(() => allowUpload.value && !version.value);
const page = ref(0);
const lastPage = ref(1);
const lookupError = ref('');
const loading = ref(false);
const letter = ref('');
const answers = ref(Object.create(null));
const confirmed = ref(false);
const busy = ref(false);
const errors = ref({});
const failure = ref('');
let attempt;
const lifetime = new AbortController();
onScopeDispose(() => lifetime.abort());

const pickerId = `${id}-resume`;
const fileId = `${id}-resume-file`;
const letterId = `${id}-cover-letter`;
const confirmationId = `${id}-confirmation`;
const questionId = (index) => `${id}-answer-${index}`;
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
    screening_answers: undefined,
    ...Object.fromEntries(questions.value.map((question, index) => [`screening_answers.${question.id}`, questionId(index)])),
}));

async function loadResumes() {
    if (loading.value || page.value >= lastPage.value) return;
    loading.value = true;
    lookupError.value = '';
    const nextPage = page.value + 1;
    try {
        const { data } = await listApplicationResumes({ params: { page: nextPage }, signal: lifetime.signal });
        if (lifetime.signal.aborted) return;
        const documents = Array.isArray(data.data) ? data.data : [];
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

watch(version, (selected) => {
    if (selected) resumeFile.value = null;
});

function choices(question) {
    if (question.type === ScreeningQuestionType.Boolean) return [
        { value: '1', label: t('jobs.ui.yes') }, { value: '0', label: t('jobs.ui.no') },
    ];
    return (question.choices ?? []).map(value => ({ value, label: value }));
}

const controls = {
    [ScreeningQuestionType.Textarea]: FormTextarea,
    [ScreeningQuestionType.Number]: FormNumberInput,
    [ScreeningQuestionType.Boolean]: FormSelect,
    [ScreeningQuestionType.Single]: FormSelect,
    [ScreeningQuestionType.Multiple]: FormMultiSelect,
};

function requestKey(form) {
    const content = JSON.stringify(Array.from(form, ([key, value]) => [key, typeof value === 'string' ? value : null]));
    if (!attempt || attempt.content !== content || attempt.file !== resumeFile.value) {
        const key = globalThis.crypto.randomUUID?.()
            ?? Array.from(globalThis.crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        attempt = { content, file: resumeFile.value, key };
    }
    return attempt.key;
}

async function submit() {
    if (busy.value) return;
    errors.value = {};
    failure.value = '';
    const plainLetter = richTextPlain(letter.value).trim();
    const validation = {};
    if (requireResume.value && !version.value && !resumeFile.value) {
        validation.resume = [t(allowUpload.value ? 'jobs.detail.resumeMissing' : 'jobs.application.chooseSavedResume')];
    }
    if (requireLetter.value && !plainLetter) validation.cover_letter = [t('jobs.application.letterRequired')];
    if (Array.from(plainLetter).length > MAX_LETTER_LENGTH) validation.cover_letter = [t('jobs.application.letterLimit')];
    if (!confirmed.value) validation.confirmation = [t('jobs.application.confirmationRequired')];
    if (Object.keys(validation).length) {
        errors.value = validation;
        return;
    }

    const form = new FormData();
    form.append('job_id', String(props.job.id));
    form.append('confirmation', '1');
    if (version.value) {
        if (selectedResume.value) form.append('resume_id', String(selectedResume.value.id));
        form.append('resume_version_id', String(version.value));
    } else if (allowUpload.value && resumeFile.value) form.append('resume_file', resumeFile.value);
    if (plainLetter) form.append('cover_letter_document', JSON.stringify(letter.value));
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
        const { data } = await submitApplication(props.job.id, form, {
            headers: { 'Idempotency-Key': requestKey(form) }, signal: lifetime.signal,
        });
        if (!lifetime.signal.aborted) emit('submitted', data);
    } catch (error) {
        if (lifetime.signal.aborted) return;
        const status = error.response?.status;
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
    <UiModal v-model:open="open" :title="t('jobs.application.dialogTitle')" :close-label="t('common.ui.close')" :busy="busy" size="lg">
        <form class="grid gap-5" data-test="apply-form" @submit.prevent="submit">
            <section class="grid gap-2 rounded-md border border-subtle bg-canvas p-4 text-sm">
                <h3 data-autofocus tabindex="-1" class="wrap-anywhere font-semibold">
                    {{ job.title }} · {{ job.company?.name }}
                </h3>
                <p>{{ t('jobs.application.disclosure') }}</p>
            </section>
            <p v-if="failure" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert" data-test="apply-error">{{ failure }}</p>
            <FormErrorSummary :errors="errors" :field-ids="fieldIds" :title="t('auth.failure.validation')" focus-on-error />

            <section class="grid gap-3">
                <FormField v-if="resumes.length" :id="pickerId" name="resume_version_id" :label="t('jobs.ui.submitted-resume-version')"
                    :error="errors.resume_id ?? errors.resume_version_id ?? errors.resume" :disabled="busy">
                    <FormSelect v-model="version" :placeholder="t('jobs.application.noSavedResume')">
                        <template #options>
                            <optgroup v-for="document in resumes" :key="document.id" :label="document.title">
                                <option v-for="entry in document.versions" :key="entry.id" :value="entry.id">
                                    {{ t('common.ui.value1-version-value2', undefined, { value1: document.title, value2: entry.version }) }}
                                </option>
                            </optgroup>
                        </template>
                    </FormSelect>
                </FormField>
                <p v-if="loading" role="status" class="text-sm text-secondary">{{ t('common.ui.loading') }}</p>
                <div v-if="lookupError" class="flex flex-wrap items-center gap-2">
                    <p role="alert" class="text-sm text-danger">{{ lookupError }}</p>
                    <UiButton variant="secondary" :disabled="busy" @click="loadResumes">{{ t('common.retry') }}</UiButton>
                </div>
                <UiButton v-else-if="page > 0 && page < lastPage" class="justify-self-start" variant="secondary" :disabled="busy || loading" @click="loadResumes">
                    {{ t('jobs.search.next') }}
                </UiButton>
                <FormField v-if="showUpload" :id="fileId" name="resume_file" :label="t('jobs.application.resumeRequirements')"
                    :required="requireResume && !resumes.length" :error="errors.resume_file ?? errors.resume" :disabled="busy">
                    <FormFileUpload v-model="resumeFile" accept=".pdf,.docx" :max-size="MAX_FILE_SIZE" />
                </FormField>
                <UiButton v-if="!allowUpload && page > 0 && !resumes.length" :to="{ name: 'candidate.resumes' }" variant="secondary" class="justify-self-start">
                    {{ t('jobs.application.manageResumes') }}
                </UiButton>
            </section>

            <FormField :id="letterId" name="cover_letter" :label="t(requireLetter ? 'editor.coverLetter' : 'editor.optionalCoverLetter')"
                :description="t('jobs.application.letterLimit')" :error="errors.cover_letter_document ?? errors.cover_letter" :required="requireLetter" :disabled="busy">
                <FormRichTextEditor v-model="letter" format="json" />
            </FormField>

            <fieldset v-if="questions.length" class="grid gap-3">
                <legend class="mb-2 font-semibold">{{ t('common.ui.screening-questions') }}</legend>
                <FormField v-for="(question, index) in questions" :id="questionId(index)" :key="question.id" :label="question.label"
                    :name="`screening_answers.${question.id}`" :error="errors[`screening_answers.${question.id}`]" :required="question.required" :disabled="busy">
                    <component :is="controls[question.type] ?? FormInput" v-model="answers[question.id]"
                        v-bind="[ScreeningQuestionType.Boolean, ScreeningQuestionType.Single, ScreeningQuestionType.Multiple].includes(question.type)
                            ? { options: choices(question), ...(question.type !== ScreeningQuestionType.Multiple ? { placeholder: t('jobs.ui.choose-an-answer') } : {}) }
                            : question.type === ScreeningQuestionType.Number ? { min: question.min, max: question.max } : { maxlength: question.max_length ?? 2000 }" />
                </FormField>
            </fieldset>

            <FormField :id="confirmationId" name="confirmation" :error="errors.confirmation" required :disabled="busy">
                <FormCheckbox v-model="confirmed" :label="t('jobs.application.confirmation')" />
            </FormField>
            <div class="flex flex-wrap justify-end gap-3">
                <UiButton variant="secondary" :disabled="busy" @click="open = false">{{ t('editor.cancel') }}</UiButton>
                <UiButton type="submit" :disabled="busy" data-test="send-application">{{ t(busy ? 'jobs.ui.submitting' : 'jobs.ui.submit-application') }}</UiButton>
            </div>
        </form>
    </UiModal>
</template>

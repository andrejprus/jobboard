<script setup lang="ts">
import { useCandidateEditor } from '@/modules/candidate-profile/useCandidateEditor';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, ref, useId, useTemplateRef } from 'vue';
import { validationErrors } from '@/components/forms/validationErrors';
import UiModal from '@/components/overlays/UiModal.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useUploadProgress } from '@/composables/useUploadProgress';
import UiButton from '@/components/ui/UiButton.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormFileUpload from '@/components/forms/FormFileUpload.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLanguageSelect from '@/components/forms/FormLanguageSelect.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import { useOccupationSelection } from '@/components/forms/useOccupationSelection';
import EnumSelect from '@/components/forms/EnumSelect.vue';
import { PublicEnumGroup, ResumeTemplate, ResumeVisibility } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { updateResume, uploadResume } from '@/modules/resumes/api';
import { resumeOccupationFields, resumeVisibilityLabels, type ResumeOccupation } from '@/modules/resumes/presentation';
import { useLanguageStore } from '@/stores/language';
import type { CandidateResume, PublicReferenceEntry, ResumeBuilderContent, ResumeDraftPreview, ResumeMetadata } from '@/types/openapi.generated';

const props = defineProps<{ type: 'create' | 'metadata' | 'version'; resume?: CandidateResume | null }>();
const emit = defineEmits<{ close: []; saved: [] }>();
const ResumeBuilder = defineAsyncComponent(() => import('@/components/resumes/ResumeBuilder.vue'));
const { text: t } = useLanguageStore();
const formId = useId();
const label = computed(() => t({ create: 'resumes.ui.add-resume', metadata: 'resumes.ui.edit-details', version: 'resumes.ui.new-version' }[props.type]));
const latest = props.resume?.versions[0];
const mode = ref(props.type === 'version' && latest?.content ? 'build' : 'upload');
const step = ref('identity');
const content = ref<Partial<ResumeBuilderContent>>({ ...latest?.content });
const occupation = ref<ResumeOccupation>({
    category_key: latest?.category_key ?? null,
    subcategory_code: latest?.subcategory_code ?? null,
    profession_code: latest?.profession_code ?? null,
});
const selection = useOccupationSelection(occupation);
const template = ref<ResumeDraftPreview['template']>(latest?.template ?? ResumeTemplate.Classic);
const title = ref(props.resume?.title ?? '');
const language = ref(props.resume?.language ?? 'en');
const languageSelect = useTemplateRef('languageSelect');
const visibility = ref(props.resume?.visibility ?? ResumeVisibility.Private);
const defaultResume = ref(false);
const file = ref<File | null>(null);
const pending = ref(false);
const uploadProgress = useUploadProgress();
const errors = ref<Record<string, string[]>>({});
const issue = ref('');
const canceled = ref(false);
const fileUpload = computed(() => props.type !== 'metadata' && mode.value === 'upload');
const saveAvailable = computed(() => props.type === 'metadata' || mode.value === 'upload' || step.value === 'preview');
const fieldIds = computed(() => Object.fromEntries(Object.keys(errors.value).map((field) => [field, `candidate-resume-${field.split('.').at(-1)}`])));
const fingerprint = () => JSON.stringify([title.value, language.value, visibility.value, defaultResume.value,
    occupation.value, content.value, template.value]);
const initial = fingerprint();
const { confirmation, canLeave, ask } = useCandidateEditor(() => Boolean(file.value) || fingerprint() !== initial, () => pending.value);
const revokesAccess = computed(() => props.type === 'metadata' && visibility.value !== ResumeVisibility.Discoverable
    && Boolean(props.resume?.grants?.length));

async function close() {
    if (await canLeave()) emit('close');
}

let transfer: AbortController | undefined;
let attempt: { key: string; fingerprint: string; file: File | null } | undefined;

function idempotencyKey(fingerprint: string, document: File | null) {
    if (!attempt || attempt.fingerprint !== fingerprint || attempt.file !== document) {
        const key = crypto.randomUUID?.()
            ?? Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
        attempt = { key, fingerprint, file: document };
    }
    return attempt.key;
}

function cancelUpload() {
    transfer?.abort();
    canceled.value = true;
}

onBeforeUnmount(() => transfer?.abort());

function focusError(path: string) {
    const field = path.split('.').at(-1);
    if (['name', 'headline', 'contacts'].includes(field ?? '') || resumeOccupationFields.some((item) => item.field === field)) step.value = 'identity';
    else if (['summary', 'experience'].includes(field ?? '')) step.value = 'experience';
    else if (['education', 'certifications'].includes(field ?? '')) step.value = 'education';
    else if (['skills', 'languages'].includes(field ?? '')) step.value = 'skills';
    else if (field === 'template') step.value = 'preview';
}

function clearOccupationErrors() {
    for (const item of resumeOccupationFields) delete errors.value[item.field];
}

function selectOccupation(field: keyof ResumeOccupation, entry?: PublicReferenceEntry) {
    selection.select(field, entry);
    clearOccupationErrors();
}

async function save() {
    if (!saveAvailable.value || pending.value || languageSelect.value?.optionsLoading) return;
    if (revokesAccess.value && !await ask(() => ({
        title: t('resumes.ui.save-resume'), description: [t('confirmation.account.revokeGrants'),
            props.resume?.grants.map((grant) => grant.company?.name).filter(Boolean).join(', ')].filter(Boolean).join(' · '),
        confirmLabel: t('resumes.ui.save-resume'), confirmIcon: 'save',
    }))) return;
    pending.value = true;
    canceled.value = false;
    errors.value = {};
    issue.value = '';
    const metadata: ResumeMetadata = { title: title.value, language: language.value, visibility: visibility.value };
    try {
        if (props.type === 'metadata' && props.resume) {
            await updateResume(props.resume.id, metadata);
        } else {
            const resumeId = props.type === 'create' ? null : props.resume?.id ?? null;
            const fields = {
                ...(props.type === 'create' ? { ...metadata, ...(defaultResume.value ? { is_default: true } : {}) } : {}),
                ...occupation.value,
            };
            if (mode.value === 'build') {
                const input = { ...fields, content: content.value, template: template.value };
                await uploadResume(resumeId, input, { headers: { 'Idempotency-Key': idempotencyKey(JSON.stringify(input), null) } });
            } else if (file.value) {
                const document = file.value;
                const input = new FormData();
                for (const [key, value] of Object.entries(fields)) input.set(key, value === true ? '1' : String(value ?? ''));
                input.set('file', document);
                const controller = new AbortController();
                transfer = controller;
                await uploadProgress.send((onUploadProgress) => uploadResume(resumeId, input, {
                    headers: { 'Idempotency-Key': idempotencyKey(JSON.stringify(fields), document) },
                    signal: controller.signal,
                    onUploadProgress,
                }));
                if (controller.signal.aborted) return;
            } else {
                return;
            }
        }
        emit('saved');
    } catch (reason) {
        if (!transfer?.signal.aborted) {
            const issues = validationErrors(reason);
            focusError(Object.keys(issues)[0] ?? '');
            await nextTick();
            errors.value = issues;
            if (!Object.keys(issues).length) issue.value = errorMessage(reason, t('errors.saveFailed'));
        }
    } finally {
        pending.value = false;
        transfer = undefined;
    }
}
</script>

<template>
    <UiModal open size="lg" scrollable editor-icon="resume" :title="label" :busy="pending" @close="close">
        <UiForm :id="formId" :validation-route="type === 'metadata' ? 'audience.candidate.resumes.update' : type === 'version' ? 'audience.candidate.resumes.versions.store' : 'audience.candidate.resumes.store'" class="ui-editor-form" @submit="save">
            <FormErrorSummary :errors="errors" :field-ids="fieldIds" focus-on-error />
            <template v-if="type !== 'version'">
                <UiRegion class="ui-editor-grid">
                    <FormField class="ui-editor-wide" icon="resume" id="candidate-resume-title" name="title" :label="t('resumes.library.title')" :error="errors.title" required :disabled="pending">
                        <FormInput v-model.trim="title" maxlength="150" data-autofocus />
                    </FormField>
                    <FormField icon="view" id="candidate-resume-visibility" name="visibility" :label="t('resumes.library.visibility')" :error="errors.visibility" required :disabled="pending">
                        <EnumSelect v-model="visibility" :group="PublicEnumGroup.ResumeVisibility" :fallback-keys="resumeVisibilityLabels" />
                    </FormField>
                    <FormField icon="languages" id="candidate-resume-language" name="language" :label="t('resumes.language')" :error="errors.language" required :disabled="pending">
                        <FormLanguageSelect ref="languageSelect" v-model="language" :allow-legacy="type === 'metadata'" />
                    </FormField>
                </UiRegion>
                <FormField v-if="type === 'create'" id="candidate-resume-is_default" name="is_default" :error="errors.is_default" :disabled="pending">
                    <FormCheckbox icon="resume" v-model="defaultResume" :label="t('resumes.ui.make-primary')" />
                </FormField>
            </template>
            <template v-if="type !== 'metadata'">
                <UiRegion class="ui-editor-grid">
                    <UiButton icon="upload" type="button" :variant="mode === 'upload' ? 'primary' : 'secondary'" :aria-pressed="mode === 'upload'" :disabled="pending" @click="mode = 'upload'">{{ t('common.ui.upload-a-file') }}</UiButton>
                    <UiButton icon="add" type="button" :variant="mode === 'build' ? 'primary' : 'secondary'" :aria-pressed="mode === 'build'" :disabled="pending" @click="mode = 'build'">{{ t('resumes.ui.build-a-resume') }}</UiButton>
                </UiRegion>
                <UiRegion v-if="fileUpload || step === 'identity'" class="ui-editor-grid">
                    <FormField v-for="item in resumeOccupationFields" :key="item.field" :id="`candidate-resume-${item.field}`"
                        :class="{ 'ui-editor-wide': item.field === 'profession_code' }" class="min-w-0"
                        :name="item.field" :icon="item.icon" :label="t(item.label)" :error="errors[item.field]" :disabled="pending">
                        <OccupationPicker v-if="item.field !== 'profession_code'" v-bind="selection.picker(item.field)" @apply="clearOccupationErrors" />
                        <FormReferenceLookup v-else :kind="item.kind" value-key="code" preserve-legacy
                            :model-value="occupation[item.field]" :parent-id="selection.parent(item.field)"
                            @resolved="selection.resolved(item.field, $event)" @selection="selectOccupation(item.field, $event)" />
                    </FormField>
                </UiRegion>
                <FormField icon="upload" v-if="mode === 'upload'" id="candidate-resume-file" name="file" :label="t('resumes.library.file')" :error="errors.file" required :disabled="pending">
                    <FormFileUpload v-model="file" accept=".pdf,.docx" :max-size="10485760" dropzone />
                </FormField>
                <ResumeBuilder v-else v-model="content" v-model:template="template" v-model:step="step" :occupation="occupation"
                    :language="language" :errors="errors" :disabled="pending" />
            </template>
            <UiProgress v-if="uploadProgress.active.value" :value="uploadProgress.percent.value" :label="t('resumes.library.uploading')" show-value />
            <p v-if="canceled" role="status" class="text-sm text-secondary">{{ t('resumes.library.uploadCanceled') }}</p>
            <p v-if="issue && !Object.keys(errors).length" role="alert" class="text-sm text-danger">{{ issue }}</p>
        </UiForm>
        <template #footer>
            <UiButton v-if="pending && fileUpload" icon="close" variant="secondary" :disabled="canceled" @click="cancelUpload">{{ t('resumes.library.cancelUpload') }}</UiButton>
            <UiButton v-else icon="close" variant="secondary" :disabled="pending" @click="close">{{ t('editor.cancel') }}</UiButton>
            <UiButton v-if="saveAvailable" icon="save" type="submit" :aria-haspopup="revokesAccess ? 'dialog' : undefined" :form="formId" :disabled="(pending && fileUpload) || languageSelect?.optionsLoading" :loading="pending && !fileUpload"
                :loading-label="t('common.saving')">{{ t(pending && !fileUpload ? 'common.saving' : 'resumes.ui.save-resume') }}</UiButton>
        </template>
    </UiModal>
    <UiConfirmDialog v-bind="confirmation" />
</template>

<script setup lang="ts">
import { defineAsyncComponent, computed, onBeforeUnmount, ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormStepper from '@/components/forms/FormStepper.vue';
import EnumSelect from '@/components/forms/EnumSelect.vue';
import { PublicEnumGroup, ResumeTemplate } from '@/generated/enums';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { richTextPlain } from '@/components/forms/richTextContent';
import UiButton from '@/components/ui/UiButton.vue';
import { previewResume } from '@/modules/resumes/api';
import type { ResumeOccupation } from '@/modules/resumes/presentation';
import type { ResumeBuilderContent, ResumeDraftPreview } from '@/types/openapi.generated';

const ResumePreview = defineAsyncComponent(() => import('./ResumePreview.vue'));

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const props = defineProps<{
    errors: Record<string, string[]>;
    occupation: ResumeOccupation;
    language: string;
    disabled?: boolean;
}>();
const content = defineModel<Partial<ResumeBuilderContent>>({ required: true });
const template = defineModel<ResumeDraftPreview['template']>('template', { required: true });
const step = defineModel<string>('step', { required: true });
const { text: t } = useLanguageStore();
const stepLabels = {
    identity: 'candidate.profile.section.identity',
    experience: 'resumes.builder.experience',
    education: 'resumes.builder.education',
    skills: 'common.ui.skills',
    preview: 'common.ui.preview',
};
const steps = computed(() => Object.entries(stepLabels).map(([value, key]) => ({ value, label: t(key) })));
const fallbackKeys = {
    [ResumeTemplate.Classic]: 'resumes.builder.classic',
    [ResumeTemplate.Modern]: 'resumes.builder.modern',
    [ResumeTemplate.Compact]: 'resumes.builder.compact',
};
const narratives = {
    experience: ['summary', 'experience'],
    education: ['education', 'certifications'],
    skills: ['skills', 'languages'],
} as const;
const fieldLabels = {
    summary: 'candidate.profile.summary', experience: 'resumes.builder.experience',
    education: 'candidate.records.section.education', certifications: 'candidate.records.section.certificates',
    skills: 'common.ui.skills', languages: 'candidate.records.section.languages',
};
type Narrative = keyof typeof fieldLabels;
const fields = computed<readonly Narrative[]>(() => narratives[step.value as keyof typeof narratives] ?? []);
const pending = ref(false);
const issue = ref('');
const url = ref('');
let request: AbortController | undefined;

function updateNarrative(field: Narrative, document: unknown) {
    content.value = {
        ...content.value,
        [field]: richTextPlain(document),
        formatted: { ...content.value.formatted, [field]: document },
    };
}

function clearPreview() {
    request?.abort();
    request = undefined;
    if (url.value) URL.revokeObjectURL(url.value);
    url.value = '';
    issue.value = '';
    pending.value = false;
}

watch([content, () => content.value.name, () => content.value.headline, () => content.value.contacts,
    template, () => props.language, () => props.occupation], clearPreview);
onBeforeUnmount(clearPreview);

function requireName(target: string) {
    if (target === 'identity' || content.value.name?.trim()) return true;
    const name = document.getElementById('candidate-resume-name');
    if (name instanceof HTMLInputElement) name.reportValidity();
    return false;
}

async function preview() {
    const name = content.value.name?.trim();
    if (!name || pending.value) return;
    clearPreview();
    const controller = new AbortController();
    request = controller;
    pending.value = true;
    try {
        const data = await previewResume({ ...props.occupation, language: props.language, template: template.value, content: { ...content.value, name } }, controller.signal);
        if (controller.signal.aborted) return;
        if (!(data instanceof Blob) || data.type !== 'application/pdf') throw new Error(t('resumes.builder.previewError'));
        url.value = URL.createObjectURL(data);
    } catch {
        if (!controller.signal.aborted) issue.value = t('resumes.builder.previewError');
    } finally {
        if (!controller.signal.aborted) pending.value = false;
    }
}
</script>

<template>
    <FormStepper v-model="step" :steps="steps" :label="t('resumes.ui.build-a-resume')" :disabled="disabled" :before-change="requireName" focus-on-change>
        <div v-if="step === 'identity'" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField icon="resume" id="candidate-resume-name" name="content.name" :label="t('resumes.builder.name')" :error="errors['content.name']" required :disabled="disabled">
                    <FormInput v-model.trim="content.name" maxlength="150" autocomplete="name" />
                </FormField>
                <FormField id="candidate-resume-headline" name="content.headline" :label="t('resumes.builder.headline')" :error="errors['content.headline']" :disabled="disabled">
                    <FormInput :model-value="content.headline ?? ''" maxlength="150" @update:model-value="content.headline = $event" />
                </FormField>
            </div>
            <FormField icon="messages" id="candidate-resume-contacts" name="content.contacts" :label="t('resumes.builder.contacts')" :error="errors['content.contacts']" :disabled="disabled">
                <FormTextarea :model-value="content.contacts ?? ''" maxlength="2000" @update:model-value="content.contacts = $event" />
            </FormField>
        </div>
        <div v-else-if="step === 'preview'" class="space-y-4">
            <FormField icon="layout" id="candidate-resume-template" name="template" :label="t('resumes.ui.layout-template')" :error="errors.template" required :disabled="disabled || pending">
                <EnumSelect v-model="template" :group="PublicEnumGroup.ResumeTemplate" :fallback-keys="fallbackKeys" />
            </FormField>
            <UiButton icon="view" type="button" variant="secondary" :loading="pending" :disabled="disabled || pending" @click="preview">{{ t('resumes.builder.previewPdf') }}</UiButton>
            <p v-if="issue" role="alert" class="text-sm text-danger">{{ issue }}</p>
            <ResumePreview v-if="url" :url="url" :label="t('resumes.builder.previewPdf')" draft />
        </div>
        <div v-else class="space-y-4">
            <FormField icon="resume" v-for="field in fields" :id="`candidate-resume-${field}`" :key="field" :label="t(fieldLabels[field])" :disabled="disabled"
                :error="errors[`content.formatted.${field}`] ?? errors[`content.${field}`]">
                <FormRichTextEditor format="json" :model-value="content.formatted?.[field] ?? content[field] ?? ''"
                    @update:model-value="updateNarrative(field, $event)" />
            </FormField>
        </div>
    </FormStepper>
</template>

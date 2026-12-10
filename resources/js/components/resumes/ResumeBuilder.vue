<script setup>
import { useLanguageStore } from '@/stores/language';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import EnumSelect from '@/components/forms/EnumSelect.vue';
import { PublicEnumGroup, ResumeTemplate } from '@/generated/enums';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { richTextPlain } from '@/components/forms/richTextContent';

defineProps({
    errors: { type: Object, default: () => ({}) },
    disabled: Boolean,
});
const content = defineModel({ type: Object, required: true });
const template = defineModel('template', { type: String, required: true });
const fallbackKeys = {
    [ResumeTemplate.Classic]: 'resumes.builder.classic',
    [ResumeTemplate.Modern]: 'resumes.builder.modern',
    [ResumeTemplate.Compact]: 'resumes.builder.compact',
};
const narrativeFields = [
    { key: 'summary', labelKey: 'candidate.profile.summary' },
    { key: 'experience', labelKey: 'resumes.builder.experience' },
    { key: 'education', labelKey: 'resumes.builder.education' },
    { key: 'skills', labelKey: 'common.ui.skills' },
];

function updateNarrative(field, document) {
    content.value = {
        ...content.value,
        [field]: richTextPlain(document),
        formatted: { ...content.value.formatted, [field]: document },
    };
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <div class="space-y-4">
    <FormField id="candidate-resume-template" name="template" :label="uiText('resumes.ui.layout-template')" :error="errors.template" required :disabled="disabled">
      <EnumSelect v-model="template" :group="PublicEnumGroup.ResumeTemplate" :fallback-keys="fallbackKeys" />
    </FormField>
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField id="candidate-resume-name" name="content.name" :label="uiText('resumes.builder.name')" :error="errors['content.name']" required :disabled="disabled">
        <FormInput v-model.trim="content.name" maxlength="150" autocomplete="name" />
      </FormField>
      <FormField id="candidate-resume-headline" name="content.headline" :label="uiText('resumes.builder.headline')" :error="errors['content.headline']" :disabled="disabled">
        <FormInput v-model.trim="content.headline" maxlength="150" />
      </FormField>
    </div>
    <FormField id="candidate-resume-contacts" name="content.contacts" :label="uiText('resumes.builder.contacts')" :error="errors['content.contacts']" :disabled="disabled">
      <FormTextarea v-model="content.contacts" maxlength="2000" />
    </FormField>
    <FormField v-for="field in narrativeFields" :id="`candidate-resume-${field.key}`" :key="field.key" :label="uiText(field.labelKey)" :disabled="disabled"
      :error="errors[`content.formatted.${field.key}`] ?? errors[`content.${field.key}`]">
      <FormRichTextEditor format="json"
        :model-value="content.formatted?.[field.key] ?? content[field.key] ?? ''"
        @update:model-value="updateNarrative(field.key, $event)" />
    </FormField>
  </div>
</template>

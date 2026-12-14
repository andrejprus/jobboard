<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { ApplicationMethod, ScreeningQuestionType } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { FormCheckbox, FormEmailInput, FormNumberInput, FormPhoneInput, FormSelect } from '@/components/forms';
import { UiButton, UiHeading } from '@/components/ui';
import JobField from '@/components/jobs/JobField.vue';
import FormTextList from '@/components/forms/FormTextList.vue';
import { enumRows } from '../../schemas/jobFormFields';

const props = defineProps({ form: Object, options: Object, errors: Object });

function addQuestion() {
    const id = globalThis.crypto?.randomUUID?.() ?? 'q-' + Date.now();
    props.form.screening_questions.push({ id, label: '', type: ScreeningQuestionType.Text, required: false, choices: [], min: null, max: null, max_length: null });
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <div class="ui-editor-form">
    <section class="ui-editor-form">
      <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="send" decorative />{{ uiText('jobForm.ui.application-method') }}</UiHeading>
      <JobField v-model="form.application.method" name="application.method" :label="uiText('jobForm.ui.how-candidates-apply')" :errors="errors"
        :control="FormSelect" :options="enumRows(Object.values(ApplicationMethod), uiText, 'jobForm.method.')" required />
      <JobField v-if="form.application.method === ApplicationMethod.External" v-model="form.application.external_url" name="application.external_url"
        :label="uiText('jobForm.ui.application-page-url')" :errors="errors" type="url" required />
      <div v-else class="flex flex-wrap gap-4">
        <FormCheckbox icon="resume" v-model="form.application.resume_required" :label="uiText('jobForm.ui.require-a-r-sum')" />
        <FormCheckbox icon="file" v-model="form.application.resume_upload_allowed" :label="uiText('jobForm.application.allowResumeUpload')" />
        <FormCheckbox icon="document" v-model="form.application.cover_letter_required" :label="uiText('jobForm.ui.require-a-cover-letter')" />
      </div>
    </section>

    <section class="ui-editor-form">
      <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="phone" decorative />{{ uiText('jobForm.ui.recruitment-contact') }}</UiHeading>
      <UiRegion class="ui-editor-grid">
        <JobField v-model="form.contact.visibility" name="contact.visibility" :label="uiText('jobForm.ui.contact-visibility')" :errors="errors"
          :control="FormSelect" :options="enumRows(options.contact_visibilities, uiText)" />
        <JobField v-model="form.contact.name" name="contact.name" :label="uiText('jobForm.ui.contact-name')" :errors="errors" :maxlength="150" />
        <JobField v-model="form.contact.email" name="contact.email" :label="uiText('jobForm.ui.contact-email')" :errors="errors" :control="FormEmailInput" />
        <JobField v-model="form.contact.phone" name="contact.phone" :label="uiText('jobForm.ui.contact-phone')" :errors="errors" :control="FormPhoneInput" :maxlength="35" />
      </UiRegion>
    </section>

    <FormGroup v-if="form.application.method !== ApplicationMethod.External || form.screening_questions.length" class="ui-editor-group grid gap-3" icon="document" :legend="uiText('common.ui.screening-questions')">
      <p v-if="form.application.method === ApplicationMethod.External" class="text-sm text-secondary">{{ uiText('jobForm.application.internalScreeningHint') }}</p>
      <div v-for="(item, index) in form.screening_questions" :key="item.id ?? index" class="grid min-w-0 gap-3 rounded-lg bg-surface-muted p-3 sm:p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <UiHeading as="h3" class="font-semibold">{{ uiText('common.ui.question-value1', undefined, { value1: (index + 1) }) }}</UiHeading>
          <UiButton icon="delete" variant="ghost" size="sm" :aria-label="uiText('jobForm.questions.remove', undefined, { number: index + 1 })" @click="form.screening_questions.splice(index, 1)">{{ uiText('common.ui.remove') }}</UiButton>
        </div>
        <JobField v-model="item.label" :name="`screening_questions.${index}.label`" :label="uiText('jobForm.ui.question-text')" :errors="errors" :maxlength="500" required />
        <JobField v-model="item.type" :name="`screening_questions.${index}.type`" :label="uiText('jobForm.ui.answer-type')" :errors="errors" :control="FormSelect"
          :options="enumRows(options.question_types, uiText)" />
        <JobField v-if="[ScreeningQuestionType.Single, ScreeningQuestionType.Multiple].includes(item.type)" :name="`screening_questions.${index}.choices`" :label="uiText('jobForm.ui.answer-choices')"
          :description="uiText('jobForm.application.choiceRequirements')" :errors="errors"><FormTextList v-model="item.choices" /></JobField>
        <UiRegion v-if="item.type === ScreeningQuestionType.Number" class="ui-editor-grid">
          <JobField v-model="item.min" :name="`screening_questions.${index}.min`" :label="uiText('jobForm.ui.minimum-answer')" :errors="errors" :control="FormNumberInput" step="any" />
          <JobField v-model="item.max" :name="`screening_questions.${index}.max`" :label="uiText('jobForm.ui.maximum-answer')" :errors="errors" :control="FormNumberInput" step="any" />
        </UiRegion>
        <JobField v-if="[ScreeningQuestionType.Text, ScreeningQuestionType.Textarea].includes(item.type)" v-model="item.max_length" :name="`screening_questions.${index}.max_length`"
          :label="uiText('jobForm.ui.maximum-answer-length')" :errors="errors" :control="FormNumberInput" :min="1" :max="2000" :step="1" />
        <FormCheckbox icon="document" v-model="item.required" :label="uiText('jobForm.ui.require-an-answer')" />
      </div>
      <UiButton icon="add" v-if="form.application.method !== ApplicationMethod.External" variant="secondary" class="justify-self-start" @click="addQuestion">{{ uiText('jobForm.ui.add-screening-question') }}</UiButton>
    </FormGroup>
  </div>
</template>

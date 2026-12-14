<script setup lang="ts">
import FormGroup from '@/components/forms/FormGroup.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { useLanguageStore } from '@/stores/language';
import type { TermInput } from '../api/terminology';

type TermDraft = Omit<TermInput, 'alternatives' | 'forbidden'> & { alternatives: string; forbidden: string };
type LocaleOption = { value: string; label: string };

const form = defineModel<TermDraft>({ required: true });
const props = defineProps<{
    sourceOptions: LocaleOption[];
    targetOptions: LocaleOption[];
    busy: boolean;
    fieldErrors: Record<string, string[]>;
}>();
const { text: t } = useLanguageStore();
const label = (key: string) => t(`translations.settings.terminology.${key}`);
const listErrors = (list: string) => Object.entries(props.fieldErrors)
    .filter(([name]) => name === list || name.startsWith(`${list}.`)).flatMap(([, errors]) => errors);
</script>

<template>
  <FormGroup :disabled="busy" class="ui-editor-group ui-editor-grid" icon="languages" :legend="label('glossary')">
    <FormField name="source_locale" icon="languages" :label="label('source_locale')" :error="fieldErrors.source_locale" required><FormSelect v-model="form.source_locale" flag-kind="language" :options="sourceOptions" /></FormField>
    <FormField name="target_locale" icon="languages" :label="label('target_locale')" :error="fieldErrors.target_locale" required><FormSelect v-model="form.target_locale" flag-kind="language" :options="targetOptions" /></FormField>
    <FormField name="source_term" icon="languages" :label="label('source_term')" :error="fieldErrors.source_term" required><FormInput v-model.trim="form.source_term" maxlength="200" dir="auto" data-autofocus /></FormField>
    <FormField name="preferred_translation" icon="languages" :label="label('preferred_translation')" :error="fieldErrors.preferred_translation" required><FormInput v-model.trim="form.preferred_translation" maxlength="200" dir="auto" /></FormField>
    <FormField name="alternatives" icon="document" :label="label('alternatives')" :error="listErrors('alternatives')"><FormTextarea v-model="form.alternatives" rows="3" dir="auto" /></FormField>
    <FormField name="forbidden" icon="document" :label="label('forbidden')" :error="listErrors('forbidden')"><FormTextarea v-model="form.forbidden" rows="3" dir="auto" /></FormField>
    <FormField name="context" icon="document" :label="label('context')" :error="fieldErrors.context"><FormInput v-model.trim="form.context" maxlength="160" dir="auto" /></FormField>
    <FormField name="notes" icon="document" :label="label('notes')" :error="fieldErrors.notes"><FormTextarea v-model.trim="form.notes" rows="2" maxlength="1000" dir="auto" /></FormField>
    <FormCheckbox icon="confirm" v-model="form.is_required" :label="label('required')" />
  </FormGroup>
</template>

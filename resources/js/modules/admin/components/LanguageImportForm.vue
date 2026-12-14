<script setup lang="ts">
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import { computed } from 'vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { FormErrorSummary, FormFileUpload, FormTextarea } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

const importText = defineModel<string>({ required: true });
const props = defineProps<{
    translation: { version: number; versions: { version: number }[] };
    missing?: string[];
    busy: boolean;
    errors: Record<string, string[]>;
    submit: () => void;
    readVersion: (version: number) => Promise<void>;
}>();
defineEmits<{ export: []; pick: [file: File] }>();
const { text: uiText } = useLanguageStore();
const importValidation = useFieldValidation(() => props.errors);
const versionOptions = computed(() => props.translation.versions.length
    ? props.translation.versions.map(({ version }) => ({ value: version, label: uiText('common.ui.version-value1', undefined, { value1: version }) }))
    : [{ value: 0, label: uiText('admin.ui.no-versions') }]);
</script>

<template>
  <UiForm validation-route="audience.admin.translations.import" class="ui-editor-form border-t border-subtle pt-4 text-sm" @submit="submit">
    <FormErrorSummary :errors="errors" focus-on-error />
    <div class="flex flex-wrap items-end gap-3">
      <FormField name="version" icon="history" :label="uiText('offers.version')">
        <FormSelect :model-value="translation.version" :options="versionOptions" :disabled="busy" @update:model-value="readVersion" />
      </FormField>
      <UiButton icon="export" type="button" variant="secondary" @click="$emit('export')">{{ uiText('admin.ui.export-json') }}</UiButton>
      <FormField icon="languages" class="max-w-72" :label="uiText('admin.ui.load-translation-file')" :loading="busy">
        <FormFileUpload accept=".json,application/json" picker @pick="$emit('pick', $event)" />
      </FormField>
    </div>
    <FormField icon="languages" name="entries" :label="uiText('admin.ui.translations-json')" :error="importValidation.messages('entries')" :loading="busy" required>
      <FormTextarea v-model="importText" spellcheck="false" rows="9" />
    </FormField>
    <UiDisclosure v-if="missing?.length" class="rounded-md bg-canvas p-3" summary-class="cursor-pointer font-medium" :summary="uiText('admin.ui.value1-missing-keys', undefined, { value1: (missing.length) })">
      <ul class="mt-2 max-h-56 overflow-y-auto font-mono text-xs"><li v-for="key in missing" :key="key">{{ key }}</li></ul>
    </UiDisclosure>
    <UiRegion class="ui-editor-actions">
      <UiButton icon="import" :disabled="busy" type="submit" aria-haspopup="dialog">{{ uiText('admin.ui.import-as-new-version') }}</UiButton>
    </UiRegion>
  </UiForm>
</template>

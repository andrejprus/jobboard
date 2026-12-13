<script setup lang="ts">
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { useLanguageStore } from '@/stores/language';

const labels = defineModel<Record<string, string>>({ required: true });
defineProps<{
    languages: { code: string; name: string; native_name?: string | null }[];
    errors: Record<string, string[]>;
    busy: boolean;
}>();
const { text: uiText } = useLanguageStore();
</script>

<template>
  <details :open="Object.keys(errors).some((key) => key.startsWith('labels')) || undefined">
    <summary class="cursor-pointer font-medium">{{ uiText('translations.fields.localized_names') }}</summary>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <FormField v-for="row in languages" :key="row.code" :name="`labels.${row.code}`"
        :label="row.native_name ?? row.name" :error="errors[`labels.${row.code}`]" :loading="busy">
        <template #label><UiFlagLabel :locale="row.code" :label="row.native_name ?? row.name" /></template>
        <FormInput v-model.trim="labels[row.code]" maxlength="80" />
      </FormField>
    </div>
  </details>
</template>

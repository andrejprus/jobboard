<script setup lang="ts">
import { nextTick } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobDetailSectionLayout } from '@/types/openapi.generated';

defineProps<{
    sections: JobDetailSectionLayout['sections'];
    saving: boolean;
    errors: Record<string, string[]>;
}>();
const emit = defineEmits<{ move: [index: number, direction: -1 | 1]; toggle: [index: number, visible: boolean] }>();
const { text: t } = useLanguageStore();

const labels: Readonly<Record<string, string>> = {
    responsibilities: 'jobs.detail.responsibilities',
    requirements: 'jobs.detail.requirements',
    preferred: 'jobs.detail.preferred',
    certificates: 'jobs.detail.certificates',
    skills: 'common.ui.skills',
    education: 'jobForm.ui.education-level',
    languages: 'candidate.records.section.languages',
    conditions: 'jobs.detail.workConditions',
    benefits: 'company.public.field.benefits',
    schedule: 'jobForm.ui.work-schedule',
    'work-format': 'jobForm.ui.work-format',
    location: 'jobs.detail.workplace',
    'hiring-process': 'editor.hiringProcess',
    contacts: 'jobs.detail.contacts',
    company: 'platform_sections.company',
};

function label(key: string) {
    return t(labels[key] ?? 'platform_sections.fields.section');
}

function moveWithFocus(index: number, direction: -1 | 1, event: MouseEvent) {
    const control = event.currentTarget;
    emit('move', index, direction);
    // UiButton блокирует фокус на время выполнения асинхронного обработчика.
    if (control instanceof HTMLElement) void nextTick(() => control.focus({ preventScroll: true }));
}
</script>

<template>
  <ol class="divide-y divide-subtle" role="list">
    <li v-for="(section, index) in sections" :key="section.key"
      class="flex flex-wrap items-center justify-between gap-2 py-2" :data-section-key="section.key">
      <FormField class="min-w-0" :name="`sections.${index}.visible`" :disabled="saving"
        :error="errors[`sections.${index}.visible`] ?? errors[`sections.${index}.key`] ?? errors[`sections.${index}`]">
        <FormCheckbox icon="view" :model-value="section.visible" :label="label(section.key)" @update:model-value="emit('toggle', index, $event)" />
      </FormField>
      <div class="flex gap-2">
        <UiIconButton variant="ghost" :aria-disabled="saving || index === 0"
          :label="t('navigation.order.up', undefined, { item: label(section.key) })" @click="moveWithFocus(index, -1, $event)">
          <UiIcon name="collapse" />
        </UiIconButton>
        <UiIconButton variant="ghost" :aria-disabled="saving || index === sections.length - 1"
          :label="t('navigation.order.down', undefined, { item: label(section.key) })" @click="moveWithFocus(index, 1, $event)">
          <UiIcon name="expand" />
        </UiIconButton>
      </div>
    </li>
  </ol>
</template>

<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import { nextTick } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { useLanguageStore } from '@/stores/language';
import { useJobDetailSectionsEditor } from '../sections/useJobDetailSectionsEditor';

const { text: t } = useLanguageStore();
const { sections, loaded, loading, saving, published, conflict, changed, error, errors, load, publish, move, toggle, restore }
    = useJobDetailSectionsEditor();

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

async function moveWithFocus(index: number, direction: -1 | 1, event: MouseEvent) {
    const control = event.currentTarget;
    move(index, direction);
    await nextTick();
    if (control instanceof HTMLElement) control.focus({ preventScroll: true });
}
</script>

<template>
  <section class="space-y-5">
    <PageHeader :title="t('platform_sections.title')" :description="t('platform_sections.description')" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="!loaded" state="error" :message="error" :action-label="t('common.retry')" @action="load" />
    <UiForm validation-route="audience.admin.page-sections.job-details.update" v-else class="space-y-4" @submit="publish">
      <UiAlert v-if="error && !Object.keys(errors).length" variant="danger" announce :message="error">
        <template v-if="conflict" #actions>
          <UiButton icon="refresh" class="mt-2" variant="secondary" @click="load">{{ t('admin.ui.reload-settings') }}</UiButton>
        </template>
      </UiAlert>
      <UiAlert v-if="published" variant="success" announce :message="t('platform_sections.published')" />
      <FormErrorSummary :errors="errors" focus-on-error />
      <SettingsSection :title="t('platform_sections.fields.sections')">
        <ol class="divide-y divide-subtle" role="list">
          <li v-for="(section, index) in sections" :key="section.key"
            class="flex flex-wrap items-center justify-between gap-2 py-2" :data-section-key="section.key">
            <FormField class="min-w-0" :name="`sections.${index}.visible`" :disabled="saving"
              :error="errors[`sections.${index}.visible`] ?? errors[`sections.${index}.key`] ?? errors[`sections.${index}`]">
              <FormCheckbox icon="view" :model-value="section.visible" :label="label(section.key)" @update:model-value="toggle(index, $event)" />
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
        <template #footer>
          <div class="flex flex-wrap justify-end gap-3">
            <UiButton icon="restore" variant="secondary" :disabled="saving" @click="restore">{{ t('platform_sections.restore') }}</UiButton>
            <UiButton icon="save" type="submit" :loading="saving" :aria-disabled="!changed || conflict">{{ t('common.ui.save-settings') }}</UiButton>
          </div>
        </template>
      </SettingsSection>
    </UiForm>
  </section>
</template>

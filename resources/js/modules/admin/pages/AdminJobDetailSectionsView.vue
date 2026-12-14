<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import JobSectionOrderEditor from '@/modules/settings/components/JobSectionOrderEditor.vue';
import UiForm from '@/components/forms/UiForm.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { useJobDetailSectionsEditor } from '@/modules/settings/sections/useJobDetailSectionsEditor';

const { text: t } = useLanguageStore();
const { sections, loaded, loading, saving, published, conflict, changed, error, errors, load, publish, move, toggle, restore }
    = useJobDetailSectionsEditor();
</script>

<template>
  <UiRegion as="section" class="space-y-5">
    <AdminPageHeader :title="t('platform_sections.title')" :description="t('platform_sections.description')" />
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
        <JobSectionOrderEditor :sections="sections" :errors="errors" :saving="saving" @move="move" @toggle="toggle" />
        <template #footer>
          <UiRegion class="flex flex-wrap justify-end gap-3">
            <UiButton icon="restore" variant="secondary" :disabled="saving" @click="restore">{{ t('platform_sections.restore') }}</UiButton>
            <UiButton icon="save" type="submit" :loading="saving" :aria-disabled="!changed || conflict">{{ t('common.ui.save-settings') }}</UiButton>
          </UiRegion>
        </template>
      </SettingsSection>
    </UiForm>
  </UiRegion>
</template>

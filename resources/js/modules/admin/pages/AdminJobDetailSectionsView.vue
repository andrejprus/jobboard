<script setup lang="ts">
import { useTemplateRef } from 'vue';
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
import SectionPreview from '@/modules/settings/sections/SectionPreview.vue';
import SettingsGuard from '../settings/SettingsGuard.vue';
import SettingsActions from '../settings/SettingsActions.vue';
import SettingsNavigator from '../settings/SettingsNavigator.vue';

const { text: t } = useLanguageStore();
const editor = useTemplateRef('editor');
const groups = [
    { id: 'section-order', label: 'platform_sections.fields.sections', icon: 'sort' },
    { id: 'section-preview', label: 'common.ui.preview', icon: 'view' },
];
const { sections, loaded, loading, saving, published, conflict, changed, error, errors, load, publish, move, toggle, restore, atDefaults, undo }
    = useJobDetailSectionsEditor();
</script>

<template>
  <UiRegion as="section" class="admin-settings space-y-5">
    <SettingsGuard :changed="changed" :busy="saving" />
    <AdminPageHeader :title="t('platform_sections.title')" :description="t('platform_sections.description')" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="!loaded" state="error" :message="error" :action-label="t('common.retry')" @action="load" />
    <UiForm validation-route="audience.admin.page-sections.job-details.update" v-else :validation-values="{ sections }" class="ui-editor-form" @submit="publish">
      <UiAlert v-if="error && !Object.keys(errors).length" variant="danger" announce :message="error">
        <template v-if="conflict" #actions>
          <UiButton icon="refresh" class="mt-2" variant="secondary" @click="load">{{ t('admin.ui.reload-settings') }}</UiButton>
        </template>
      </UiAlert>
      <FormErrorSummary :errors="errors" focus-on-error />
      <SettingsNavigator :items="groups" />
      <UiRegion class="settings-sections">
        <SettingsSection id="section-order" icon="sort" tabindex="-1" :title="t('platform_sections.fields.sections')">
          <JobSectionOrderEditor ref="editor" :sections="sections" :errors="errors" :saving="saving" @move="move" @toggle="toggle" />
          <SettingsActions :changed="changed" :busy="saving" :saving="saving" :blocked="conflict"
            :notice="published ? t('platform_sections.published') : ''" @undo="undo">
            <template #before>
              <UiButton icon="history" variant="secondary" :disabled="saving || atDefaults" @click="restore">{{ t('platform_sections.restore') }}</UiButton>
            </template>
          </SettingsActions>
        </SettingsSection>
        <SectionPreview id="section-preview" tabindex="-1" :sections="sections" :saving="saving"
          @select="editor?.focusSection($event)" @restore="restore" />
      </UiRegion>
    </UiForm>
  </UiRegion>
</template>

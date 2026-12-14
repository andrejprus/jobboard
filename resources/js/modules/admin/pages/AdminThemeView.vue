<script setup lang="ts">
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import ThemeDraftFields from '@/modules/settings/components/ThemeDraftFields.vue';
import ThemePreviewPanel from '@/modules/settings/components/ThemePreviewPanel.vue';
import ThemePublicationHistory from '@/modules/settings/components/ThemePublicationHistory.vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { useThemeStudio } from '@/modules/settings/theme/useThemeStudio';
import SettingsNavigator from '../settings/SettingsNavigator.vue';
import SettingsActions from '../settings/SettingsActions.vue';
import SettingsGuard from '../settings/SettingsGuard.vue';

const { text: t } = useLanguageStore();
const {
    workspace, draft, typographyDraft, previewSample, previewId, selected, clipboardStatus,
    changed, loading, busy, error, errors, issues, notice, conflict,
    load, undo, write, restoreSelected, navigateHistory,
} = useThemeStudio();
const groups = [
    { id: 'theme-draft', label: 'platform_theme.draft', icon: 'palette' },
    { id: 'theme-preview-panel', label: 'platform_theme.preview', icon: 'view' },
    { id: 'theme-history', label: 'platform_theme.history', icon: 'history' },
];
</script>

<template>
  <UiRegion as="section" class="admin-settings space-y-5">
    <SettingsGuard :changed="changed" :busy="Boolean(busy)" />
    <AdminPageHeader :title="t('platform_theme.title')" :description="t('platform_theme.description')" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="!workspace || !draft" state="error" :message="error" :action-label="t('platform_theme.reload')" @action="load" />
    <template v-else>
      <UiAlert v-if="conflict" variant="danger" :message="t('platform_theme.conflict')" announce>
        <template #actions><UiButton icon="refresh" variant="secondary" size="sm" @click="load">{{ t('platform_theme.reload') }}</UiButton></template>
      </UiAlert>
      <UiAlert v-else-if="error" variant="danger" :message="error" announce />
      <UiAlert v-if="clipboardStatus" :variant="clipboardStatus.variant" :message="t(clipboardStatus.key)" announce />

      <SettingsNavigator :items="groups" />
      <UiRegion class="settings-theme" :class="{ 'settings-theme-expanded': previewSample === 'components' }">
        <UiForm validation-route="audience.admin.themes.update" class="min-w-0 space-y-4"
          :validation-issues="issues" :validation-values="{ tokens: draft, typography: typographyDraft }"
          @submit="write({ operation: 'save' })">
          <FormErrorSummary :errors="errors" focus-on-error />
          <SettingsSection id="theme-draft" tabindex="-1" :title="t('platform_theme.draft')" :description="t('platform_theme.draft_help')">
            <ThemeDraftFields v-model:tokens="draft" v-model:typography="typographyDraft" :errors="errors"
              :disabled="busy !== undefined" @clipboard="clipboardStatus = $event" />
            <UiText inherit v-if="changed" class="text-sm text-secondary">{{ t('platform_theme.save_first') }}</UiText>
          </SettingsSection>
          <SettingsActions :changed="changed" :busy="Boolean(busy)" :blocked="conflict" :saving="busy === 'save'"
            :notice="notice" :label="t('platform_theme.save')" @undo="undo">
            <UiButton icon="send" :variant="changed ? 'secondary' : 'primary'" :disabled="changed || Boolean(busy) || conflict"
              :loading="busy === 'publish'" @click="write({ operation: 'publish' })">
              {{ t('platform_theme.publish') }}
            </UiButton>
          </SettingsActions>
        </UiForm>
        <ThemePreviewPanel id="theme-preview-panel" tabindex="-1" v-model:sample="previewSample" :preview-id="previewId" />
      </UiRegion>

      <ThemePublicationHistory id="theme-history" tabindex="-1" :workspace="workspace" :disabled="Boolean(busy) || conflict || changed"
        @restore="selected = $event" @navigate="navigateHistory" />

      <UiConfirmDialog :open="selected !== undefined" :title="t('platform_theme.restore_title')"
        :description="t('platform_theme.restore_help')" :confirm-label="t('platform_theme.restore')"
        variant="primary" @cancel="selected = undefined" @update:open="selected = undefined"
        @confirm="restoreSelected" />
    </template>
  </UiRegion>
</template>

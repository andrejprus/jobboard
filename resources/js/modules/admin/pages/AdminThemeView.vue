<script setup lang="ts">
import { useConfirmation } from '@/composables/useConfirmation';
import type { PlatformThemePublication } from '@/types/openapi.generated';
import { useTemplateRef } from 'vue';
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
    workspace, draft, typographyDraft, previewSample, previewId, clipboardStatus,
    changed, loading, busy, error, errors, issues, notice, conflict,
    load, undo, write, navigateHistory,
} = useThemeStudio();
const groups = [
    { id: 'theme-draft', label: 'platform_theme.draft', icon: 'palette' },
    { id: 'theme-preview-panel', label: 'platform_theme.preview', icon: 'view' },
    { id: 'theme-history', label: 'platform_theme.history', icon: 'history' },
];
const guard = useTemplateRef('guard');
const { confirmation, runConfirmed, dismiss } = useConfirmation();

function confirmPublication(entry?: PlatformThemePublication) {
    if (busy.value || conflict.value || changed.value || !workspace.value) return;
    const revision = workspace.value.revision;
    void runConfirmed(() => ({
        title: t(entry ? 'platform_theme.restore_title' : 'platform_theme.publish'),
        description: entry
            ? [t('platform_theme.publication_number', undefined, { number: entry.id }), t('platform_theme.restore_help')].join(' · ')
            : [t('common.ui.version-value1', undefined, { value1: revision }), t('confirmation.admin.theme')].join(' · '),
        confirmLabel: t(entry ? 'platform_theme.restore' : 'platform_theme.publish'), confirmIcon: entry ? 'restore' : 'send',
        variant: 'primary', disabled: conflict.value || changed.value || workspace.value?.revision !== revision,
    }), async () => {
        await write(entry ? { operation: 'restore', publicationId: entry.id } : { operation: 'publish' });
        if (conflict.value || Object.keys(errors.value).length) dismiss();
        return error.value || Boolean(notice.value);
    });
}
</script>

<template>
  <UiRegion as="section" class="admin-settings space-y-5">
    <SettingsGuard ref="guard" :changed="changed" :busy="Boolean(busy)" />
    <AdminPageHeader :title="t('platform_theme.title')" :description="t('platform_theme.description')" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="!workspace || !draft" state="error" :message="error" :action-label="t('platform_theme.reload')" @action="load" />
    <template v-else>
      <UiAlert v-if="conflict" variant="danger" :message="t('platform_theme.conflict')" announce>
        <template #actions><UiButton icon="refresh" variant="secondary" size="sm" :aria-haspopup="changed ? 'dialog' : undefined" @click="guard?.reload(load)">{{ t('platform_theme.reload') }}</UiButton></template>
      </UiAlert>
      <UiAlert v-else-if="error" variant="danger" :message="error" announce />
      <UiAlert v-if="clipboardStatus" :variant="clipboardStatus.variant" :message="t(clipboardStatus.key)" announce />

      <SettingsNavigator :items="groups" />
      <UiRegion class="settings-theme" :class="{ 'settings-theme-expanded': previewSample === 'components' }">
        <UiForm validation-route="audience.admin.themes.update" class="ui-editor-form"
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
              :loading="busy === 'publish'" aria-haspopup="dialog" @click="confirmPublication()">
              {{ t('platform_theme.publish') }}
            </UiButton>
          </SettingsActions>
        </UiForm>
        <ThemePreviewPanel id="theme-preview-panel" tabindex="-1" v-model:sample="previewSample" :preview-id="previewId" />
      </UiRegion>

      <ThemePublicationHistory id="theme-history" tabindex="-1" :workspace="workspace" :disabled="Boolean(busy) || conflict || changed"
        @restore="confirmPublication" @navigate="navigateHistory" />
    </template>
    <UiConfirmDialog v-bind="confirmation" />
  </UiRegion>
</template>

<script setup lang="ts">
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import ThemeDraftFields from '@/modules/settings/components/ThemeDraftFields.vue';
import ThemePreviewPanel from '@/modules/settings/components/ThemePreviewPanel.vue';
import ThemePublicationHistory from '@/modules/settings/components/ThemePublicationHistory.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, onMounted, onUnmounted, ref, shallowRef, useId, watchEffect } from 'vue';
import { ApiError, apiValidationErrors } from '@/api/errors';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { PlatformThemePublication, PlatformThemeResponse, PlatformThemeTokens, PlatformThemeTypography } from '@/types/openapi.generated';
import { loadPlatformTheme, publishPlatformTheme, restorePlatformTheme, savePlatformTheme } from '@/modules/settings/theme/api';
import { defaultTypography, roles, typographyFields, typographyRoles, validColor, validTypeSize } from '@/modules/settings/components/themeFields';

const language = useLanguageStore();
const { text: t } = language;

const workspace = ref<PlatformThemeResponse['data']>();
const draft = ref<PlatformThemeTokens>();
const typographyDraft = ref<Record<keyof PlatformThemeTypography, number | null>>({ ...defaultTypography });
const loading = ref(true);
const error = ref('');
const errors = ref<Record<string, string[]>>({});
const conflict = ref(false);
const notice = ref('');
const clipboardStatus = ref<{ variant: 'success' | 'warning'; key: string }>();
const busy = ref<'save' | 'publish' | 'restore' | 'history'>();
const selected = ref<PlatformThemePublication>();
const previewId = useId();
const previewSample = ref('search');
const previewSheet = shallowRef<CSSStyleSheet>();
const changed = computed(() => roles.some((role) => draft.value?.[role] !== workspace.value?.tokens[role])
    || typographyRoles.some((role) => typographyDraft.value[role] !== (workspace.value?.typography?.[role] ?? defaultTypography[role])));

watchEffect(() => {
    if (!previewSheet.value) return;
    const declarations = roles.flatMap((role) => {
        const value = draft.value?.[role];
        return validColor(value) ? [`--ui-color-${role}: ${value};`] : [];
    });
    for (const role of typographyRoles) {
        const { property } = typographyFields[role];
        const value = typographyDraft.value[role];
        if (validTypeSize(value)) declarations.push(`${property}: calc(var(${property}-default) * ${value / 100});`);
    }
    previewSheet.value.replaceSync(`#${CSS.escape(previewId)} { ${declarations.join(' ')} }`);
});

function apply(data: PlatformThemeResponse['data']) {
    workspace.value = data;
    draft.value = { ...data.tokens };
    typographyDraft.value = { ...defaultTypography, ...data.typography };
}

function clearFeedback() {
    error.value = '';
    errors.value = {};
    notice.value = '';
    clipboardStatus.value = undefined;
}

async function load() {
    loading.value = true;
    clearFeedback();
    try {
        apply((await loadPlatformTheme()).data);
        conflict.value = false;
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        loading.value = false;
    }
}

async function navigateHistory(page: number) {
    if (!workspace.value || busy.value || conflict.value) return;
    busy.value = 'history';
    clearFeedback();
    try {
        const { data } = await loadPlatformTheme(page);
        if (data.revision !== workspace.value.revision) {
            conflict.value = true;
        } else {
            workspace.value = data;
        }
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = undefined;
    }
}

function refreshStylesheet(publicationId: number) {
    const stylesheet = document.querySelector<HTMLLinkElement>('#platform-theme-stylesheet');
    if (!stylesheet) return;
    const url = new URL(stylesheet.href);
    url.searchParams.set('v', String(publicationId));
    stylesheet.href = url.href;
}

async function write(command: { operation: 'save' | 'publish' } | { operation: 'restore'; publicationId: number }) {
    if (!workspace.value || !draft.value || busy.value || conflict.value) return;
    const { operation } = command;
    if (operation === 'publish' && changed.value) return;
    busy.value = operation;
    clearFeedback();
    const revision = workspace.value.revision;
    try {
        let response;
        if (operation === 'save') {
            const { page_heading, section_heading, card_heading, body_text } = typographyDraft.value;
            if (!validTypeSize(page_heading) || !validTypeSize(section_heading) || !validTypeSize(card_heading) || !validTypeSize(body_text)) return;
            response = await savePlatformTheme({
                revision,
                tokens: draft.value,
                typography: { page_heading, section_heading, card_heading, body_text },
            });
            notice.value = t('platform_theme.saved');
        } else if (operation === 'restore') {
            response = await restorePlatformTheme({ revision, publication_id: command.publicationId });
            notice.value = t('platform_theme.restored');
        } else {
            response = await publishPlatformTheme({ revision });
            notice.value = t('platform_theme.published');
        }
        apply(response.data);
        if (response.data.publication && operation !== 'save') refreshStylesheet(response.data.publication.id);
    } catch (failure) {
        errors.value = apiValidationErrors(failure);
        conflict.value = failure instanceof ApiError && failure.status === 409;
        if (!conflict.value && Object.keys(errors.value).length === 0) error.value = errorMessage(failure);
    } finally {
        busy.value = undefined;
    }
}

function restoreSelected() {
    if (selected.value) void write({ operation: 'restore', publicationId: selected.value.id });
}

onMounted(() => {
    previewSheet.value = new CSSStyleSheet();
    document.adoptedStyleSheets = [...document.adoptedStyleSheets, previewSheet.value];
    void load();
});
onUnmounted(() => {
    document.adoptedStyleSheets = document.adoptedStyleSheets.filter((sheet) => sheet !== previewSheet.value);
});
</script>

<template>
  <UiRegion as="section" class="space-y-5">
    <AdminPageHeader :title="t('platform_theme.title')" :description="t('platform_theme.description')" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="!workspace || !draft" state="error" :message="error" :action-label="t('platform_theme.reload')" @action="load" />
    <template v-else>
      <UiAlert v-if="conflict" variant="danger" :message="t('platform_theme.conflict')" announce>
        <template #actions><UiButton icon="refresh" variant="secondary" size="sm" @click="load">{{ t('platform_theme.reload') }}</UiButton></template>
      </UiAlert>
      <UiAlert v-else-if="error" variant="danger" :message="error" announce />
      <UiAlert v-else-if="notice" variant="success" :message="notice" announce />
      <UiAlert v-if="clipboardStatus" :variant="clipboardStatus.variant" :message="t(clipboardStatus.key)" announce />

      <UiRegion class="grid items-start gap-5 xl:grid-cols-2" :class="{ '2xl:grid-cols-3': previewSample === 'components' }">
        <UiForm validation-route="audience.admin.themes.update" class="min-w-0 space-y-4" @submit="write({ operation: 'save' })">
          <FormErrorSummary :errors="errors" focus-on-error />
          <SettingsSection :title="t('platform_theme.draft')" :description="t('platform_theme.draft_help')">
            <ThemeDraftFields v-model:tokens="draft" v-model:typography="typographyDraft" :errors="errors"
              :disabled="busy !== undefined" @clipboard="clipboardStatus = $event" />
            <template #footer>
              <UiRegion class="w-full space-y-2">
                <UiRegion class="flex flex-wrap gap-3">
                  <UiButton icon="save" type="submit" :variant="changed ? 'primary' : 'secondary'" :disabled="!changed || Boolean(busy) || conflict" :loading="busy === 'save'">
                    {{ t('platform_theme.save') }}
                  </UiButton>
                  <UiButton icon="send" :variant="changed ? 'secondary' : 'primary'" :disabled="changed || Boolean(busy) || conflict"
                    :loading="busy === 'publish'" @click="write({ operation: 'publish' })">
                    {{ t('platform_theme.publish') }}
                  </UiButton>
                </UiRegion>
                <UiText inherit v-if="changed" class="text-sm text-secondary">{{ t('platform_theme.save_first') }}</UiText>
              </UiRegion>
            </template>
          </SettingsSection>
        </UiForm>

        <ThemePreviewPanel v-model:sample="previewSample" :preview-id="previewId" />
      </UiRegion>

      <ThemePublicationHistory :workspace="workspace" :disabled="Boolean(busy) || conflict"
        @restore="selected = $event" @navigate="navigateHistory" />

      <UiConfirmDialog :open="selected !== undefined" :title="t('platform_theme.restore_title')"
        :description="t('platform_theme.restore_help')" :confirm-label="t('platform_theme.restore')"
        variant="primary" @cancel="selected = undefined" @update:open="selected = undefined"
        @confirm="restoreSelected" />
    </template>
  </UiRegion>
</template>

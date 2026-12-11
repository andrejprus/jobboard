<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, defineAsyncComponent, onMounted, onUnmounted, ref, shallowRef, useId, watch, watchEffect } from 'vue';
import { ApiError, apiValidationErrors } from '@/api/errors';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import InputActionButton from '@/components/forms/InputActionButton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useComponentCopy } from '@/components/copy';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate as localizedDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { PlatformThemePublication, PlatformThemeResponse, PlatformThemeTokens, PlatformThemeTypography } from '@/types/openapi.generated';
import lightTheme from '../../../../../database/data/design/light-theme.json';
import { loadPlatformTheme, publishPlatformTheme, restorePlatformTheme, savePlatformTheme } from '../theme/api';
import ThemePreview from '../theme/ThemePreview.vue';

const ThemePlayground = defineAsyncComponent(() => import('../theme/ThemePlayground.vue'));
const language = useLanguageStore();
const { text: t } = language;
const sharedCopy = useComponentCopy();
const tokenLabels = {
    primary: 'platform_theme.colors.primary',
    'primary-hover': 'platform_theme.colors.primary-hover',
    'primary-active': 'platform_theme.colors.primary-active',
    'on-primary': 'platform_theme.colors.on-primary',
    canvas: 'platform_theme.colors.canvas',
    surface: 'platform_theme.colors.surface',
    'surface-muted': 'platform_theme.colors.surface-muted',
    text: 'platform_theme.colors.text',
    'text-secondary': 'platform_theme.colors.text-secondary',
    'text-muted': 'platform_theme.colors.text-muted',
    'input-border': 'platform_theme.colors.input-border',
} as const satisfies Record<keyof PlatformThemeTokens, string>;
const roles = Object.keys(tokenLabels) as Array<keyof PlatformThemeTokens>;
const colorGroups = [
    { label: 'platform_theme.groups.actions', roles: ['primary', 'primary-hover', 'primary-active', 'on-primary'] },
    { label: 'platform_theme.groups.surfaces', roles: ['canvas', 'surface', 'surface-muted'] },
    { label: 'platform_theme.groups.content', roles: ['text', 'text-secondary', 'text-muted', 'input-border'] },
] as const satisfies readonly { label: string; roles: readonly (keyof PlatformThemeTokens)[] }[];
const typographyFields = {
    page_heading: { label: 'platform_theme.typography.page_heading', property: '--ui-font-page' },
    section_heading: { label: 'platform_theme.typography.section_heading', property: '--ui-font-section' },
    card_heading: { label: 'platform_theme.typography.card_heading', property: '--ui-font-card' },
    body_text: { label: 'platform_theme.typography.body_text', property: '--ui-font-body' },
} as const satisfies Record<keyof PlatformThemeTypography, { label: string; property: string }>;
const typographyRoles = Object.keys(typographyFields) as Array<keyof PlatformThemeTypography>;
const minimumTypeSize = 100;
const maximumTypeSize = 125;
const defaultTypography = {
    page_heading: minimumTypeSize,
    section_heading: minimumTypeSize,
    card_heading: minimumTypeSize,
    body_text: minimumTypeSize,
};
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
const publishedPreviewId = useId();
const previews = [{ id: previewId, published: false }, { id: publishedPreviewId, published: true }];
const previewSheet = shallowRef<CSSStyleSheet>();
const compare = ref(false);
const previewKeyword = ref('');
const previewSample = ref('search');
const previewSize = ref<'desktop' | 'tablet' | 'phone'>('desktop');
const previewState = ref<'ready' | 'loading' | 'empty' | 'error' | 'disabled' | 'selected'>('ready');
const playgroundKeyword = ref('');
const playgroundStatus = ref('');
const playgroundSelection = ref<number[] | null>(null);
watch(previewState, () => { playgroundSelection.value = null; });
const sampleOptions = computed(() => [
    { value: 'search', label: t('platform_theme.playground.search') },
    { value: 'components', label: t('platform_theme.playground.components') },
]);
const sizeOptions = computed(() => [
    { value: 'desktop', label: t('jobs.editor.preview.desktop') },
    { value: 'tablet', label: t('jobs.editor.preview.tablet') },
    { value: 'phone', label: t('jobs.editor.preview.phone') },
]);
const stateOptions = computed(() => [
    { value: 'ready', label: t('platform_theme.playground.ready') },
    { value: 'loading', label: t('platform_theme.playground.loading') },
    { value: 'empty', label: t('platform_theme.playground.empty') },
    { value: 'error', label: t('platform_theme.playground.error') },
    { value: 'disabled', label: t('platform_theme.playground.disabled') },
    { value: 'selected', label: t('platform_theme.playground.selected') },
]);
const changed = computed(() => roles.some((role) => draft.value?.[role] !== workspace.value?.tokens[role])
    || typographyRoles.some((role) => typographyDraft.value[role] !== (workspace.value?.typography?.[role] ?? defaultTypography[role])));

function validTypeSize(value: number | null): value is number {
    return typeof value === 'number' && Number.isInteger(value) && value >= minimumTypeSize && value <= maximumTypeSize;
}

function validColor(value: string | undefined): value is string {
    return typeof value === 'string' && /^#[0-9a-f]{6}$/iu.test(value);
}

function pickerValue(role: keyof PlatformThemeTokens) {
    const value = draft.value?.[role];
    return validColor(value) ? value.toLowerCase() : lightTheme[role].toLowerCase();
}

function pickColor(role: keyof PlatformThemeTokens, value: unknown) {
    if (draft.value && typeof value === 'string' && validColor(value)) draft.value[role] = value.toUpperCase();
}

function resetColors(group: readonly (keyof PlatformThemeTokens)[]) {
    if (!draft.value) return;
    for (const role of group) draft.value[role] = lightTheme[role];
}

function resetColor(role: keyof PlatformThemeTokens, id: string) {
    resetColors([role]);
    document.getElementById(id)?.focus({ preventScroll: true });
}

function resetTypeSize(role: keyof PlatformThemeTypography, id: string) {
    typographyDraft.value[role] = defaultTypography[role];
    document.getElementById(id)?.focus({ preventScroll: true });
}

async function copyColor(role: keyof PlatformThemeTokens, id: string) {
    const color = draft.value?.[role];
    if (!validColor(color)) return;
    clipboardStatus.value = undefined;
    try {
        await navigator.clipboard.writeText(color);
        clipboardStatus.value = { variant: 'success', key: 'components.inputActions.copied' };
    } catch {
        clipboardStatus.value = { variant: 'warning', key: 'components.inputActions.copyFailed' };
        const field = document.getElementById(id);
        if (field instanceof HTMLInputElement) {
            field.focus({ preventScroll: true });
            field.select();
        }
    }
}

watchEffect(() => {
    if (!previewSheet.value) return;
    const declarations = roles.flatMap((role) => {
        const value = draft.value?.[role];
        return validColor(value) ? [`--ui-color-${role}: ${value};`] : [];
    });
    declarations.push(
        '--ui-color-focus: var(--ui-color-primary);',
        '--ui-color-hover: var(--ui-color-surface-muted);',
        '--ui-color-disabled: var(--ui-color-text-muted);',
        '--ui-color-disabled-bg: var(--ui-color-surface-muted);',
    );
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

function formatDate(value: string) {
    return localizedDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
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
  <section class="space-y-5">
    <PageHeader :title="t('platform_theme.title')" :description="t('platform_theme.description')" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="!workspace || !draft" state="error" :message="error" :action-label="t('platform_theme.reload')" @action="load" />
    <template v-else>
      <UiAlert v-if="conflict" variant="danger" :message="t('platform_theme.conflict')" announce>
        <template #actions><UiButton icon="refresh" variant="secondary" size="sm" @click="load">{{ t('platform_theme.reload') }}</UiButton></template>
      </UiAlert>
      <UiAlert v-else-if="error" variant="danger" :message="error" announce />
      <UiAlert v-else-if="notice" variant="success" :message="notice" announce />
      <UiAlert v-if="clipboardStatus" :variant="clipboardStatus.variant" :message="t(clipboardStatus.key)" announce />

      <div class="grid items-start gap-5 xl:grid-cols-2" :class="{ '2xl:grid-cols-3': previewSample === 'components' }">
        <UiForm validation-route="audience.admin.themes.update" class="min-w-0 space-y-4" @submit="write({ operation: 'save' })">
          <FormErrorSummary :errors="errors" focus-on-error />
          <SettingsSection :title="t('platform_theme.draft')" :description="t('platform_theme.draft_help')">
            <fieldset v-for="group in colorGroups" :key="group.label" class="min-w-0 space-y-3 border-b border-subtle pb-4">
              <legend class="text-card-title"><UiIcon name="document" class="me-1" decorative /> {{ t(group.label) }}</legend>
              <div class="grid gap-3 sm:grid-cols-2">
                <FormField v-for="role in group.roles" :key="role" v-slot="{ id }" class="min-w-0"
                  :name="'tokens.' + role" :label="t(tokenLabels[role])" :error="errors['tokens.' + role]"
                  :disabled="busy !== undefined" required>
                  <FormInput v-model="draft[role]" pattern="#[0-9A-Fa-f]{6}" maxlength="7"
                    spellcheck="false" autocomplete="off" :clearable="false">
                    <template #actions>
                      <div class="w-11 shrink-0">
                        <FormInput :id="id + '-picker'" name="" type="color" :model-value="pickerValue(role)" :clearable="false"
                          :aria-label="t('platform_theme.color_picker', undefined, { role: t(tokenLabels[role]) })"
                          class="p-1" @update:model-value="pickColor(role, $event)" />
                      </div>
                      <InputActionButton action="copy" :label="t('platform_theme.copy_token', undefined, { role: t(tokenLabels[role]) })"
                        :disabled="busy !== undefined || !validColor(draft[role])" :aria-controls="id" @click="copyColor(role, id)" />
                      <InputActionButton v-if="draft[role] !== lightTheme[role]" action="reset"
                        :label="t('platform_theme.reset_token', undefined, { role: t(tokenLabels[role]) })"
                        :disabled="busy !== undefined" :aria-controls="id" @click="resetColor(role, id)" />
                    </template>
                  </FormInput>
                </FormField>
              </div>
              <UiButton type="button" variant="ghost" size="sm" icon="restore" :disabled="busy !== undefined" @click="resetColors(group.roles)">
                {{ t('platform_theme.reset_group', undefined, { group: t(group.label) }) }}
              </UiButton>
            </fieldset>
            <fieldset class="min-w-0 space-y-3">
              <legend class="text-card-title"><UiIcon name="document" class="me-1" decorative /> {{ t('platform_theme.typography.title') }}</legend>
              <p class="text-sm text-secondary">
                {{ t('platform_theme.typography.help', undefined, { minimum: minimumTypeSize, maximum: maximumTypeSize }) }}
              </p>
              <div class="grid gap-4 sm:grid-cols-2">
                <FormField icon="document" v-for="role in typographyRoles" :key="role" v-slot="{ id }" :name="'typography.' + role" :label="t(typographyFields[role].label)"
                  :error="errors['typography.' + role]" :disabled="busy !== undefined" required>
                  <FormInput v-model="typographyDraft[role]" type="number" :min="minimumTypeSize" :max="maximumTypeSize"
                    step="1" :clearable="false">
                    <template #suffix>%</template>
                    <template #actions>
                      <InputActionButton v-if="typographyDraft[role] !== defaultTypography[role]" action="reset"
                        :label="t('platform_theme.reset_token', undefined, { role: t(typographyFields[role].label) })"
                        :disabled="busy !== undefined" :aria-controls="id" @click="resetTypeSize(role, id)" />
                    </template>
                  </FormInput>
                </FormField>
              </div>
              <UiButton type="button" variant="ghost" size="sm" icon="restore" :disabled="busy !== undefined" @click="typographyDraft = { ...defaultTypography }">
                {{ t('platform_theme.reset_group', undefined, { group: t('platform_theme.typography.title') }) }}
              </UiButton>
            </fieldset>
            <template #footer>
              <div class="w-full space-y-2">
                <div class="flex flex-wrap gap-3">
                  <UiButton icon="save" type="submit" :variant="changed ? 'primary' : 'secondary'" :disabled="!changed || Boolean(busy) || conflict" :loading="busy === 'save'">
                    {{ t('platform_theme.save') }}
                  </UiButton>
                  <UiButton icon="send" :variant="changed ? 'secondary' : 'primary'" :disabled="changed || Boolean(busy) || conflict"
                    :loading="busy === 'publish'" @click="write({ operation: 'publish' })">
                    {{ t('platform_theme.publish') }}
                  </UiButton>
                </div>
                <p v-if="changed" class="text-sm text-secondary">{{ t('platform_theme.save_first') }}</p>
              </div>
            </template>
          </SettingsSection>
        </UiForm>

        <SettingsSection class="min-w-0" :class="{ '2xl:col-span-2': previewSample === 'components' }" :title="t('platform_theme.preview')">
          <div class="grid gap-3 sm:grid-cols-2">
            <FormField icon="edit" :label="t('platform_theme.playground.sample')">
              <FormSelect v-model="previewSample" :options="sampleOptions" :clearable="false" />
            </FormField>
            <UiButton class="justify-self-start self-end" type="button" variant="secondary" icon="comparison"
              :aria-expanded="compare" :aria-controls="publishedPreviewId" @click="compare = !compare">
              {{ t('platform_theme.compare_published') }}
            </UiButton>
            <template v-if="previewSample === 'components'">
              <FormField icon="layout" :label="t('jobs.editor.preview.width')">
                <FormSelect v-model="previewSize" :options="sizeOptions" :clearable="false" />
              </FormField>
              <FormField icon="verification" :label="t('platform_theme.playground.state')">
                <FormSelect v-model="previewState" :options="stateOptions" :clearable="false" />
              </FormField>
            </template>
          </div>
          <ThemePreview v-for="preview in previews" v-show="!preview.published || compare" :id="preview.id" :key="preview.id"
            v-model="previewKeyword" :published="preview.published" :size="previewSample === 'components' ? previewSize : 'desktop'">
            <template v-if="previewSample === 'components'" #default>
              <ThemePlayground v-model:keyword="playgroundKeyword" v-model:status="playgroundStatus"
                v-model:selection="playgroundSelection" :size="previewSize" :state="previewState" @retry="previewState = 'ready'" />
            </template>
          </ThemePreview>
        </SettingsSection>
      </div>

      <SettingsSection :title="t('platform_theme.history')" :description="t('platform_theme.history_help')">
        <StateBlock v-if="!workspace.history.length" state="empty" :title="t('platform_theme.history_empty')" />
        <ul v-else class="divide-y divide-subtle">
          <li v-for="entry in workspace.history" :key="entry.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
            <div>
              <p class="font-semibold">{{ t('platform_theme.publication_number', undefined, { number: entry.id }) }}</p>
              <time class="text-sm text-secondary" :datetime="entry.published_at">{{ formatDate(entry.published_at) }}</time>
              <p v-if="entry.restored_from_id !== null" class="text-sm text-secondary">
                {{ t('platform_theme.restored_from', undefined, { number: entry.restored_from_id }) }}
              </p>
            </div>
            <span v-if="entry.id === workspace.publication?.id" class="text-sm font-semibold text-strong">{{ t('platform_theme.current') }}</span>
            <UiButton icon="restore" v-else variant="secondary" size="sm" :disabled="Boolean(busy) || conflict"
              :aria-label="t('platform_theme.restore_number', undefined, { number: entry.id })" @click="selected = entry">
              {{ t('platform_theme.restore') }}
            </UiButton>
          </li>
        </ul>
        <nav v-if="workspace.history_page > 1 || workspace.history_has_next" class="flex flex-wrap gap-3" :aria-label="t('platform_theme.history')">
          <UiButton icon="back" variant="secondary" size="sm" :disabled="workspace.history_page <= 1 || Boolean(busy) || conflict"
            @click="navigateHistory(workspace.history_page - 1)">{{ sharedCopy.table.previous }}</UiButton>
          <UiButton icon="forward" variant="secondary" size="sm" :disabled="!workspace.history_has_next || Boolean(busy) || conflict"
            @click="navigateHistory(workspace.history_page + 1)">{{ sharedCopy.table.next }}</UiButton>
        </nav>
      </SettingsSection>

      <UiConfirmDialog :open="selected !== undefined" :title="t('platform_theme.restore_title')"
        :description="t('platform_theme.restore_help')" :confirm-label="t('platform_theme.restore')"
        variant="primary" @cancel="selected = undefined" @update:open="selected = undefined"
        @confirm="restoreSelected" />
    </template>
  </section>
</template>

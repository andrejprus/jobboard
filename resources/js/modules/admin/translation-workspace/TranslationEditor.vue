<script setup lang="ts">
import { useRevisionEditor } from '../composables/useRevisionEditor';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, defineAsyncComponent, nextTick, onScopeDispose, ref, useTemplateRef, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import { TranslationPermission, TranslationTransition, translationTransitions } from '@/generated/enums';
import type { TranslationStatus } from '@/generated/enums';
import { formatDate } from '@/localization/format';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import InputActionButton from '@/components/forms/InputActionButton.vue';
import FormCopyAction from '@/components/forms/FormCopyAction.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { workspaceApi } from './api';
import type { EditRequest, Transition, TranslationLanguage, TranslationRevision, TranslationRow } from './api';
import type { TranslationEditorAdapter } from './dictionaries';
import { eligible, statusTone } from './presentation';

const TranslationPreview = defineAsyncComponent(() => import('./TranslationPreview.vue'));
const TranslationSuggestions = defineAsyncComponent(() => import('./TranslationSuggestions.vue'));

const props = defineProps<{ row: TranslationRow; languages?: TranslationLanguage[]; adapter?: TranslationEditorAdapter }>();
const emit = defineEmits<{ close: []; updated: [publicChanged: boolean]; next: [] }>();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const record = ref<TranslationRow>(props.row);
const sourceLocale = computed(() => record.value.source_locale ?? (props.adapter ? undefined : 'en'));
const value = ref(props.row.text ?? '');
const comment = ref('');
const editor = useTemplateRef<HTMLElement>('editor');
const suggestionsOpen = ref(false);
const previewOpen = ref(false);
const busy = ref(false);
const errors = ref<Record<string, string[]>>({});
const problem = ref('');
const message = ref('');
const tab = ref('edit');
const comparisonLocale = ref('');
const historyPage = ref(1);
const cancellation = new AbortController();
const changedText = computed(() => value.value !== (record.value.text ?? ''));
const dirty = computed(() => changedText.value || comment.value !== '');
const mayEdit = computed(() => auth.can(TranslationPermission.Edit));
const canReview = computed(() => auth.can(translationTransitions[TranslationTransition.Review].permission) && eligible(record.value, TranslationTransition.Review));
const canApprove = computed(() => auth.can(translationTransitions[TranslationTransition.Approve].permission) && eligible(record.value, TranslationTransition.Approve));
const canReject = computed(() => auth.can(translationTransitions[TranslationTransition.Reject].permission) && eligible(record.value, TranslationTransition.Reject));
const canPublish = computed(() => auth.can(translationTransitions[TranslationTransition.Publish].permission) && eligible(record.value, TranslationTransition.Publish));
const canReset = computed(() => !props.adapter && auth.can(translationTransitions[TranslationTransition.Reset].permission) && eligible(record.value, TranslationTransition.Reset));
const canRestore = computed(() => auth.can(translationTransitions[TranslationTransition.Restore].permission));
const mayComment = computed(() => mayEdit.value || canApprove.value || canReject.value || canPublish.value || canReset.value || canRestore.value);
const allowSave = computed(() => mayEdit.value && value.value.trim() !== '' && !busy.value && dirty.value);
const renderedPlaceholders = computed(() => [...new Set(record.value.source_text.match(/(?<![\w/]):[A-Za-z][\w-]*|\{[\w-]+\}/gu) ?? [])]);
const views = computed(() => [
    { id: 'edit', icon: 'edit', label: t('common.ui.edit') },
    { id: 'history', icon: 'history', label: t('admin.translations.history') },
    ...(!props.adapter ? [{ id: 'compare', icon: 'comparison', label: t('admin.translations.compareLanguages') }] : []),
]);
const statusLabel = (status: TranslationStatus) => t(`enums.translation_status.${status}.label`, status);
const compareOptions = computed(() => [
    { value: '', label: t('admin.translations.chooseLanguage') },
    ...(props.languages ?? []).filter(({ code }) => code !== record.value.locale).map(({ code, name }) => ({ value: code, label: name })),
]);

const history = useQuery({
    queryKey: computed(() => ['admin', (auth.user as { id: number } | null)?.id, language.current, props.adapter ? 'dictionary-translation-history' : 'translation-history', record.value.locale, record.value.key, historyPage.value] as const),
    queryFn: ({ signal, queryKey: [, , , , locale, key, page] }) => (props.adapter ?? workspaceApi).history(locale, key, page, signal),
    enabled: computed(() => tab.value === 'history'),
    gcTime: 0,
    retry: false,
});
const comparison = useQuery({
    queryKey: computed(() => ['admin', (auth.user as { id: number } | null)?.id, language.current, 'translation-comparison', record.value.key, comparisonLocale.value] as const),
    queryFn: ({ signal, queryKey: [, , , , key, locale] }) => workspaceApi.rows({ locale, q: key, per_page: 30 }, signal),
    enabled: computed(() => !props.adapter && tab.value === 'compare' && Boolean(comparisonLocale.value)),
    gcTime: 0,
    retry: false,
});
const compared = computed(() => comparison.data.value?.data.find(({ key }) => key === record.value.key));
const date = (value: string | null) => value ? formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current) : '';

const { confirmation, canLeave, restore, runConfirmed, cancel } = useRevisionEditor({
    dirty: () => dirty.value,
    busy: () => busy.value,
    subject: () => [props.languages?.find(row => row.code === record.value.locale)?.name ?? record.value.locale, record.value.key].join(' · '),
    error: () => problem.value,
    discardHint: 'admin.translations.discardDescription',
});
async function requestClose() {
    if (await canLeave()) emit('close');
}

function requestPayload(): EditRequest {
    return {
        locale: record.value.locale,
        key: record.value.key,
        expected_revision: record.value.revision,
        ...(comment.value.trim() ? { comment: comment.value.trim() } : {}),
    };
}
async function run(operation: () => Promise<{ data: TranslationRevision | TranslationRow }>, successKey: string, next = false, publicChanged = false) {
    if (busy.value) return;
    busy.value = true;
    errors.value = {};
    problem.value = '';
    message.value = '';
    try {
        const { data } = await operation();
        if (cancellation.signal.aborted) return;
        record.value = 'published_text' in data ? data : {
            ...record.value,
            ...data,
            published_text: publicChanged ? data.text : record.value.published_text,
        };
        value.value = data.text ?? '';
        comment.value = '';
        message.value = t(successKey);
        emit('updated', publicChanged);
        if (tab.value === 'history') await history.refetch();
        if (next) emit('next');
    } catch (failure) {
        if (cancellation.signal.aborted) return;
        errors.value = validationErrors(failure);
        problem.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}
function save(next = false) {
    if (!allowSave.value) return;
    return run(() => (props.adapter ?? workspaceApi).save({ ...requestPayload(), text: value.value }, { signal: cancellation.signal }), 'admin.translations.draftSaved', next);
}
function transition(action: Transition, restore?: number) {
    if (changedText.value) return;
    return run(() => (props.adapter ?? workspaceApi).transition(action, { ...requestPayload(), ...(restore ? { restore_revision: restore } : {}) },
        { signal: cancellation.signal }), 'admin.translations.changeSaved', false, action === TranslationTransition.Publish || action === TranslationTransition.Reset);
}
function requestTransition(action: typeof TranslationTransition.Publish | typeof TranslationTransition.Reset) {
    const publishing = action === TranslationTransition.Publish;
    problem.value = '';
    void runConfirmed(() => ({
        title: t(publishing ? 'admin.translations.publish' : 'admin.translations.reset'),
        description: [props.languages?.find(row => row.code === record.value.locale)?.name ?? record.value.locale, record.value.key,
            t(publishing ? 'admin.translations.publishDescription' : 'admin.translations.resetDescription')].join(' · '),
        variant: publishing ? 'primary' : 'danger', confirmIcon: publishing ? 'send' : 'restore',
        confirmLabel: t('offers.confirm'),
    }), async () => {
        if (changedText.value || !(publishing ? canPublish.value : canReset.value)) return false;
        await transition(action);
        return problem.value || true;
    });
}

function restoreRevision(version: number) {
    if (!canRestore.value || changedText.value || busy.value) return;
    void restore(version, async () => {
        if (!canRestore.value || changedText.value) throw new Error(t('admin.translations.unsaved'));
        await transition(TranslationTransition.Restore, version);
    });
}

function shortcuts(event: KeyboardEvent) {
    if (tab.value !== 'edit' || !(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 's') return;
    event.preventDefault();
    void save(event.shiftKey && !props.adapter);
}
function targetField() {
    return editor.value?.querySelector<HTMLTextAreaElement>('#translation-text');
}
function replaceDraftText(text: string) {
    if (!mayEdit.value || busy.value) return;
    value.value = text;
    void nextTick(() => targetField()?.focus());
}
function insertTerm(term: string) {
    if (!mayEdit.value || busy.value) return;
    const field = targetField();
    const start = field?.selectionStart ?? value.value.length;
    const end = field?.selectionEnd ?? start;
    const before = value.value.slice(0, start);
    const after = value.value.slice(end);
    const leading = start === end && /[\p{L}\p{M}\p{N}]$/u.test(before) ? ' ' : '';
    const trailing = start === end && /^[\p{L}\p{M}\p{N}]/u.test(after) ? ' ' : '';
    const inserted = leading + term + trailing;
    value.value = before + inserted + after;
    void nextTick(() => {
        field?.focus();
        field?.setSelectionRange(start + inserted.length, start + inserted.length);
    });
}

onScopeDispose(() => cancellation.abort());
watch(() => props.row, (row) => {
    cancel();
    record.value = row;
    value.value = row.text ?? '';
    comment.value = '';
    suggestionsOpen.value = false;
    previewOpen.value = false;
    historyPage.value = 1;
    message.value = '';
    errors.value = {};
    problem.value = '';
});
</script>

<template>
  <UiModal open scrollable editor-icon="languages" size="lg" :title="t('admin.translations.editor')" :busy="busy" :close-on-backdrop="false" @close="requestClose">
    <div ref="editor" class="space-y-4" data-test="translation-editor" @keydown="shortcuts">
      <div class="ui-cluster gap-3">
        <bdi class="min-w-0 break-all text-sm text-secondary">{{ record.key }}</bdi>
        <UiBadge :variant="statusTone(record.status)">{{ statusLabel(record.status) }}</UiBadge>
        <UiFlagLabel class="text-sm text-secondary" :locale="record.locale"><bdi>{{ record.locale }}</bdi></UiFlagLabel>
      </div>
      <UiAlert v-if="message" variant="success" :message="message" announce />
      <UiAlert v-if="problem" variant="danger" :message="problem" announce />
      <UiTabs v-model="tab" :items="views" :label="t('admin.translations.editor')">
        <template #edit>
          <div class="space-y-4">
            <section class="space-y-1">
              <UiHeading as="h3" size="sm">{{ t('admin.translations.source') }}</UiHeading>
              <p :lang="sourceLocale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ record.source_text }}</p>
              <p v-if="renderedPlaceholders.length" class="text-sm text-secondary">
                {{ t('admin.translations.parameters') }} <bdi>{{ renderedPlaceholders.join(', ') }}</bdi>
              </p>
              <UiDisclosure v-if="!adapter" class="space-y-2 text-sm text-secondary" data-test="translation-usage" summary-class="cursor-pointer font-medium" :summary="t('admin.translations.sourceDetails')">
                <dl class="ui-wrap gap-3">
                  <UiDescriptionItem icon="languages" :label="t('admin.translations.sourceLanguage')">
                      <bdi>{{ sourceLocale }}</bdi>
                  </UiDescriptionItem>
                  <UiDescriptionItem v-if="record.message_format" icon="messages" :label="t('admin.translations.messageFormat')">
                      <bdi>{{ record.message_format }}</bdi>
                  </UiDescriptionItem>
                  <UiDescriptionItem v-if="record.namespace" icon="settings" :label="t('admin.translations.namespace')">
                      <bdi>{{ record.namespace }}</bdi>
                  </UiDescriptionItem>
                </dl>
                <p class="font-medium">{{ t('admin.translations.usageLocations') }}</p>
                <ul v-if="record.usage_locations?.length" class="space-y-1">
                  <li v-for="location in record.usage_locations" :key="`${location.file}:${location.line}:${location.kind}`">
                    <bdi class="break-all">{{ location.file }}:{{ location.line }}</bdi>
                    <span v-if="location.kind === 'dynamic'" class="ms-2">{{ t('admin.translations.dynamicUsage') }}</span>
                  </li>
                </ul>
                <p v-else>{{ t('admin.translations.noUsageLocations') }}</p>
              </UiDisclosure>
            </section>
            <UiForm validation-route="audience.admin.translation-workspace.draft" class="ui-editor-form" @submit="save()">
              <FormErrorSummary :errors="errors" focus-on-error />
              <FormField id="translation-text" name="text" icon="languages" :label="t('admin.translations.target')" :error="errors.text" :disabled="busy" :readonly="!mayEdit"
                data-test="translation-text-group">
                <FormTextarea v-model="value" dir="auto" rows="5" :maxlength="adapter ? undefined : 4000">
                  <template #actions>
                    <FormCopyAction :value="value" :disabled="busy" />
                    <InputActionButton v-if="mayEdit && record.source_text" action="paste" :label="t('admin.translations.copySource')"
                      :disabled="busy || value === record.source_text" aria-controls="translation-text" @click="replaceDraftText(record.source_text)" />
                    <InputActionButton v-if="!adapter" action="translate" :label="t('admin.translations.suggestions')"
                      :aria-expanded="suggestionsOpen" aria-controls="translation-suggestions" data-test="translation-suggestions-open"
                      @click="suggestionsOpen = !suggestionsOpen" />
                  </template>
                </FormTextarea>
              </FormField>
              <FormField v-if="mayComment" id="translation-comment" name="comment" icon="document" :label="t('editor.scorecardComment')" :error="errors.comment" :disabled="busy">
                <FormTextarea v-model="comment" rows="2" maxlength="2000" dir="auto" />
              </FormField>
              <UiRegion v-if="mayEdit" class="ui-editor-actions">
                <UiButton icon="save" type="submit" :disabled="!allowSave" data-test="translation-save">
                  {{ t('offers.save') }}
                </UiButton>
                <UiButton icon="save" v-if="!adapter" variant="secondary" :disabled="!allowSave" aria-keyshortcuts="Control+Shift+S Meta+Shift+S" @click="save(true)">
                  {{ t('admin.translations.saveNext') }}
                </UiButton>
              </UiRegion>
            </UiForm>
            <p v-if="dirty" class="text-sm text-warning" role="status">{{ t('admin.translations.unsaved') }}</p>
            <section v-if="!adapter" v-show="suggestionsOpen" id="translation-suggestions">
                <TranslationSuggestions v-if="suggestionsOpen" :row="record" :editable="mayEdit" :busy="busy" @use="replaceDraftText" @insert="insertTerm" />
            </section>
            <section v-if="value.trim()" class="space-y-2 rounded-lg border border-subtle bg-canvas p-4">
              <UiHeading as="h3" size="sm">{{ t('common.ui.preview') }}</UiHeading>
              <p :lang="record.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ value }}</p>
              <UiButton icon="view" variant="secondary" :aria-expanded="previewOpen" aria-controls="translation-context-preview"
                data-test="translation-preview-open" @click="previewOpen = !previewOpen">
                {{ t('admin.translations.previewContext') }}
              </UiButton>
              <div v-show="previewOpen" id="translation-context-preview">
                <TranslationPreview v-if="previewOpen" :row="record" :text="value" />
              </div>
            </section>
            <section v-if="record.published_text && record.published_text !== value" class="space-y-2 rounded-lg border border-subtle p-4">
              <UiHeading as="h3" size="sm">{{ t('admin.translations.publishedText') }}</UiHeading>
              <p :lang="record.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ record.published_text }}</p>
            </section>
          </div>
        </template>
        <template #history>
          <StateBlock v-if="history.isPending.value && tab === 'history'" state="loading" />
          <StateBlock v-else-if="history.error.value" state="error" :message="errorMessage(history.error.value)"
            :action-label="t('common.retry')" @action="history.refetch()" />
          <StateBlock v-else-if="!history.data.value?.data.length" :title="t('admin.translations.noHistory')" />
          <div v-else class="space-y-4">
            <ol class="space-y-4">
              <li v-for="revision in history.data.value.data" :key="revision.revision" class="space-y-2 rounded-lg border border-subtle p-4">
                <div class="ui-cluster gap-3">
                  <UiHeading as="h3" size="sm">{{ t('admin.translations.revision', undefined, { number: revision.revision }) }}</UiHeading>
                  <UiBadge :variant="statusTone(revision.status)">{{ statusLabel(revision.status) }}</UiBadge>
                  <span v-if="revision.author" class="inline-flex min-w-0 items-center gap-2 text-sm text-secondary">
                    <UiAvatar :name="revision.author.name" :src="revision.author.avatar_url" :size="24" decorative />
                    <span class="min-w-0 wrap-anywhere">{{ revision.author.name }}</span>
                  </span>
                  <time v-if="revision.updated_at" class="text-sm text-secondary" :datetime="revision.updated_at">{{ date(revision.updated_at) }}</time>
                </div>
                <div v-if="revision.previous_text !== null || revision.text !== null" class="grid gap-3"
                  :class="{ 'sm:grid-cols-2': revision.previous_text !== null && revision.text !== null }">
                  <UiRegion v-if="revision.previous_text !== null" layout="flow">
                    <p class="text-sm font-medium">{{ t('offers.previous') }}</p>
                    <del :lang="record.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ revision.previous_text }}</del>
                  </UiRegion>
                  <UiRegion v-if="revision.text !== null" layout="flow">
                    <p class="text-sm font-medium">{{ t('admin.translations.target') }}</p>
                    <ins :lang="record.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ revision.text }}</ins>
                  </UiRegion>
                </div>
                <p v-if="revision.comment" class="text-sm text-secondary wrap-anywhere">{{ revision.comment }}</p>
                <UiButton icon="restore" v-if="canRestore && revision.revision !== record.revision && revision.text"
                  variant="secondary" :disabled="changedText || busy" aria-haspopup="dialog" @click="restoreRevision(revision.revision)">
                  {{ t('admin.translations.restoreDraft') }}
                </UiButton>
              </li>
            </ol>
            <UiPagination v-model:page="historyPage" :last-page="history.data.value.meta.last_page" :loading="history.isFetching.value" compact />
          </div>
        </template>
        <template #compare>
          <div class="space-y-4">
            <FormField icon="languages" id="translation-compare-locale" :label="t('admin.translations.chooseLanguage')">
              <FormSelect v-model="comparisonLocale" flag-kind="language" :options="compareOptions" />
            </FormField>
            <StateBlock v-if="comparisonLocale && comparison.isPending.value" state="loading" />
            <StateBlock v-else-if="comparison.error.value" state="error" :message="errorMessage(comparison.error.value)"
              :action-label="t('common.retry')" @action="comparison.refetch()" />
            <div v-else-if="compared" class="space-y-2">
              <UiBadge :variant="statusTone(compared.status)">{{ statusLabel(compared.status) }}</UiBadge>
              <p :lang="compared.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ compared.text ?? t('admin.translations.noValue') }}</p>
            </div>
          </div>
        </template>
      </UiTabs>
    </div>
    <template #footer>
      <UiButton icon="close" variant="secondary" :disabled="busy" @click="requestClose">{{ t('components.dialog.close') }}</UiButton>
      <UiButton icon="tasks" v-if="canReview" variant="secondary" :disabled="changedText || busy" data-test="translation-review" @click="transition(TranslationTransition.Review)">
        {{ t('admin.translations.requestReview') }}
      </UiButton>
      <UiButton icon="reject" v-if="canReject" variant="secondary" :disabled="changedText || busy" data-test="translation-reject" @click="transition(TranslationTransition.Reject)">
        {{ t('admin.ui.reject') }}
      </UiButton>
      <UiButton icon="confirm" v-if="canApprove" :disabled="changedText || busy" data-test="translation-approve" @click="transition(TranslationTransition.Approve)">
        {{ t('admin.ui.approve') }}
      </UiButton>
      <UiButton icon="send" v-if="canPublish" :disabled="changedText || busy" data-test="translation-publish" aria-haspopup="dialog" @click="requestTransition(TranslationTransition.Publish)">
        {{ t('admin.translations.publish') }}
      </UiButton>
      <UiButton icon="restore" v-if="canReset" variant="secondary" :disabled="changedText || busy" aria-haspopup="dialog" @click="requestTransition(TranslationTransition.Reset)">
        {{ t('admin.translations.reset') }}
      </UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog v-bind="confirmation" />
</template>

<script setup lang="ts">
import { computed, onMounted, onScopeDispose, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import { TranslationPermission, TranslationTransition, translationTransitions } from '@/generated/enums';
import type { TranslationStatus } from '@/generated/enums';
import { formatDate } from '@/localization/format';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { workspaceApi } from './api';
import type { EditRequest, Transition, TranslationLanguage, TranslationRevision, TranslationRow } from './api';
import { eligible, statusTone } from './presentation';

const props = defineProps<{ row: TranslationRow; languages: TranslationLanguage[] }>();
const emit = defineEmits<{ close: []; updated: [publicChanged: boolean]; next: [] }>();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const record = ref<TranslationRow>(props.row);
const value = ref(props.row.text ?? '');
const comment = ref('');
const busy = ref(false);
const errors = ref<Record<string, string[]>>({});
const problem = ref('');
const message = ref('');
const tab = ref('edit');
const comparisonLocale = ref('');
const historyPage = ref(1);
const confirmation = ref<'close' | typeof TranslationTransition.Publish | typeof TranslationTransition.Reset | null>(null);
const cancellation = new AbortController();
const changedText = computed(() => value.value !== (record.value.text ?? ''));
const dirty = computed(() => changedText.value || comment.value !== '');
const mayEdit = computed(() => auth.can(TranslationPermission.Edit));
const canReview = computed(() => auth.can(translationTransitions[TranslationTransition.Review].permission) && eligible(record.value, TranslationTransition.Review));
const canApprove = computed(() => auth.can(translationTransitions[TranslationTransition.Approve].permission) && eligible(record.value, TranslationTransition.Approve));
const canReject = computed(() => auth.can(translationTransitions[TranslationTransition.Reject].permission) && eligible(record.value, TranslationTransition.Reject));
const canPublish = computed(() => auth.can(translationTransitions[TranslationTransition.Publish].permission) && eligible(record.value, TranslationTransition.Publish));
const canReset = computed(() => auth.can(translationTransitions[TranslationTransition.Reset].permission) && eligible(record.value, TranslationTransition.Reset));
const canRestore = computed(() => auth.can(translationTransitions[TranslationTransition.Restore].permission));
const mayComment = computed(() => mayEdit.value || canApprove.value || canReject.value || canPublish.value || canReset.value || canRestore.value);
const allowSave = computed(() => mayEdit.value && value.value.trim() !== '' && !busy.value && dirty.value);
const renderedPlaceholders = computed(() => [...new Set(record.value.source_text.match(/(?<![\w/]):[A-Za-z][\w-]*|\{[\w-]+\}/gu) ?? [])]);
const views = computed(() => [
    { id: 'edit', label: t('common.ui.edit') },
    { id: 'history', label: t('admin.translations.history') },
    { id: 'compare', label: t('admin.translations.compareLanguages') },
]);
const statusLabel = (status: TranslationStatus) => t(`enums.translation_status.${status}.label`, status);
const compareOptions = computed(() => [
    { value: '', label: t('admin.translations.chooseLanguage') },
    ...props.languages.filter(({ code }) => code !== record.value.locale).map(({ code, name }) => ({ value: code, label: `${name} (${code})` })),
]);

const history = useQuery({
    queryKey: computed(() => ['admin', (auth.user as { id: number } | null)?.id, language.current, 'translation-history', record.value.locale, record.value.key, historyPage.value] as const),
    queryFn: ({ signal, queryKey: [, , , , locale, key, page] }) => workspaceApi.history(locale, key, page, signal),
    enabled: computed(() => tab.value === 'history'),
    gcTime: 0,
    retry: false,
});
const comparison = useQuery({
    queryKey: computed(() => ['admin', (auth.user as { id: number } | null)?.id, language.current, 'translation-comparison', record.value.key, comparisonLocale.value] as const),
    queryFn: ({ signal, queryKey: [, , , , key, locale] }) => workspaceApi.rows({ locale, q: key, per_page: 30 }, signal),
    enabled: computed(() => tab.value === 'compare' && Boolean(comparisonLocale.value)),
    gcTime: 0,
    retry: false,
});
const compared = computed(() => comparison.data.value?.data.find(({ key }) => key === record.value.key));
const date = (value: string | null) => value ? formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current) : '';

function requestClose() {
    if (busy.value) return;
    if (dirty.value) confirmation.value = 'close';
    else emit('close');
}

function beforeUnload(event: BeforeUnloadEvent) {
    if (!dirty.value) return;
    event.preventDefault();
    event.returnValue = '';
}
function requestPayload(): EditRequest {
    return {
        locale: record.value.locale,
        key: record.value.key,
        expected_revision: record.value.revision,
        ...(comment.value.trim() ? { comment: comment.value.trim() } : {}),
    };
}
async function run(operation: () => Promise<{ data: TranslationRevision }>, successKey: string, next = false, publicChanged = false) {
    if (busy.value) return;
    busy.value = true;
    errors.value = {};
    problem.value = '';
    message.value = '';
    try {
        const { data } = await operation();
        if (cancellation.signal.aborted) return;
        record.value = {
            ...record.value,
            ...data,
            published_text: publicChanged ? data.text : record.value.published_text,
        };
        value.value = data.text ?? '';
        comment.value = '';
        confirmation.value = null;
        message.value = t(successKey);
        emit('updated', publicChanged);
        if (tab.value === 'history') await history.refetch();
        if (next) emit('next');
    } catch (failure) {
        if (cancellation.signal.aborted) return;
        errors.value = validationErrors(failure);
        problem.value = errorMessage(failure);
        confirmation.value = null;
    } finally {
        busy.value = false;
    }
}
function save(next = false) {
    if (!allowSave.value) return;
    return run(() => workspaceApi.save({ ...requestPayload(), text: value.value }, { signal: cancellation.signal }), 'admin.translations.draftSaved', next);
}
function transition(action: Transition, restore?: number) {
    if (changedText.value) return;
    return run(() => workspaceApi.transition(action, { ...requestPayload(), ...(restore ? { restore_revision: restore } : {}) },
        { signal: cancellation.signal }), 'admin.translations.changeSaved', false, action === TranslationTransition.Publish || action === TranslationTransition.Reset);
}
function confirm() {
    if (confirmation.value === 'close') emit('close');
    else if (confirmation.value) void transition(confirmation.value);
}
function shortcuts(event: KeyboardEvent) {
    if (tab.value !== 'edit' || !(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 's') return;
    event.preventDefault();
    void save(event.shiftKey);
}

onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onScopeDispose(() => {
    cancellation.abort();
    window.removeEventListener('beforeunload', beforeUnload);
});
watch(() => props.row, (row) => {
    record.value = row;
    value.value = row.text ?? '';
    comment.value = '';
    historyPage.value = 1;
    message.value = '';
    errors.value = {};
    problem.value = '';
});
</script>

<template>
  <UiModal open size="lg" :title="t('admin.translations.editor')" :busy="busy" :close-on-backdrop="false" @close="requestClose">
    <div class="space-y-4" data-test="translation-editor" @keydown="shortcuts">
      <div class="flex flex-wrap items-center gap-3">
        <bdi class="min-w-0 break-all text-sm text-secondary">{{ record.key }}</bdi>
        <UiBadge :variant="statusTone(record.status)">{{ statusLabel(record.status) }}</UiBadge>
        <bdi class="text-sm text-secondary">{{ record.locale }}</bdi>
      </div>
      <UiAlert v-if="message" variant="success" :message="message" announce />
      <UiAlert v-if="problem" variant="danger" :message="problem" announce />
      <UiTabs v-model="tab" :items="views" :label="t('admin.translations.editor')">
        <template #edit>
          <div class="space-y-4">
            <section class="space-y-1">
              <UiHeading as="h3" size="sm">{{ t('admin.translations.source') }}</UiHeading>
              <p lang="en" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ record.source_text }}</p>
              <p v-if="renderedPlaceholders.length" class="text-sm text-secondary">
                {{ t('admin.translations.parameters') }} <bdi>{{ renderedPlaceholders.join(', ') }}</bdi>
              </p>
            </section>
            <form class="space-y-4" @submit.prevent="save()">
              <FormField id="translation-text" name="text" :label="t('admin.translations.target')" :error="errors.text" :disabled="busy" :readonly="!mayEdit">
                <FormTextarea v-model="value" dir="auto" rows="5" maxlength="4000" />
              </FormField>
              <FormField v-if="mayComment" id="translation-comment" name="comment" :label="t('editor.scorecardComment')" :error="errors.comment" :disabled="busy">
                <FormTextarea v-model="comment" rows="2" maxlength="2000" dir="auto" />
              </FormField>
              <div v-if="mayEdit" class="flex flex-wrap gap-2">
                <UiButton type="submit" :disabled="!allowSave" data-test="translation-save">
                  {{ t('offers.save') }}
                </UiButton>
                <UiButton variant="secondary" :disabled="!allowSave" aria-keyshortcuts="Control+Shift+S Meta+Shift+S" @click="save(true)">
                  {{ t('admin.translations.saveNext') }}
                </UiButton>
                <UiButton variant="secondary" :disabled="busy || value === record.source_text" @click="value = record.source_text">
                  {{ t('admin.translations.copySource') }}
                </UiButton>
              </div>
            </form>
            <p v-if="dirty" class="text-sm text-warning" role="status">{{ t('admin.translations.unsaved') }}</p>
            <section v-if="value" class="space-y-2 rounded-lg border border-subtle bg-canvas p-4">
              <UiHeading as="h3" size="sm">{{ t('common.ui.preview') }}</UiHeading>
              <p :lang="record.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ value }}</p>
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
                <div class="flex flex-wrap items-center gap-3">
                  <UiHeading as="h3" size="sm">{{ t('admin.translations.revision', undefined, { number: revision.revision }) }}</UiHeading>
                  <UiBadge :variant="statusTone(revision.status)">{{ statusLabel(revision.status) }}</UiBadge>
                  <time v-if="revision.updated_at" class="text-sm text-secondary" :datetime="revision.updated_at">{{ date(revision.updated_at) }}</time>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                  <div v-if="revision.previous_text !== null">
                    <p class="text-sm font-medium">{{ t('offers.previous') }}</p>
                    <del :lang="record.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ revision.previous_text }}</del>
                  </div>
                  <div v-if="revision.text !== null">
                    <p class="text-sm font-medium">{{ t('admin.translations.target') }}</p>
                    <ins :lang="record.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ revision.text }}</ins>
                  </div>
                </div>
                <p v-if="revision.comment" class="text-sm text-secondary wrap-anywhere">{{ revision.comment }}</p>
                <UiButton v-if="canRestore && revision.revision !== record.revision && revision.text"
                  variant="secondary" :disabled="changedText || busy" @click="transition(TranslationTransition.Restore, revision.revision)">
                  {{ t('admin.translations.restoreDraft') }}
                </UiButton>
              </li>
            </ol>
            <UiPagination v-model:page="historyPage" :last-page="history.data.value.meta.last_page" :loading="history.isFetching.value" compact />
          </div>
        </template>
        <template #compare>
          <div class="space-y-4">
            <FormField id="translation-compare-locale" :label="t('admin.translations.chooseLanguage')">
              <FormSelect v-model="comparisonLocale" :options="compareOptions" />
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
      <UiButton variant="secondary" :disabled="busy" @click="requestClose">{{ t('components.dialog.close') }}</UiButton>
      <UiButton v-if="canReview" variant="secondary" :disabled="changedText || busy" data-test="translation-review" @click="transition(TranslationTransition.Review)">
        {{ t('admin.translations.requestReview') }}
      </UiButton>
      <UiButton v-if="canReject" variant="secondary" :disabled="changedText || busy" data-test="translation-reject" @click="transition(TranslationTransition.Reject)">
        {{ t('admin.ui.reject') }}
      </UiButton>
      <UiButton v-if="canApprove" :disabled="changedText || busy" data-test="translation-approve" @click="transition(TranslationTransition.Approve)">
        {{ t('admin.ui.approve') }}
      </UiButton>
      <UiButton v-if="canPublish" :disabled="changedText || busy" data-test="translation-publish" @click="confirmation = TranslationTransition.Publish">
        {{ t('admin.translations.publish') }}
      </UiButton>
      <UiButton v-if="canReset" variant="secondary" :disabled="changedText || busy" @click="confirmation = TranslationTransition.Reset">
        {{ t('admin.translations.reset') }}
      </UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog :open="confirmation !== null" :title="t(confirmation === 'close' ? 'admin.translations.discard' : confirmation === TranslationTransition.Reset ? 'admin.translations.reset' : 'admin.translations.publish')"
    :description="t(confirmation === 'close' ? 'admin.translations.discardDescription' : confirmation === TranslationTransition.Reset ? 'admin.translations.resetDescription' : 'admin.translations.publishDescription')"
    :confirm-label="t('offers.confirm')" :loading="busy" :close-on-confirm="false"
    @confirm="confirm" @cancel="confirmation = null" />
</template>

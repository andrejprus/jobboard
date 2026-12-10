<script setup lang="ts">
import { computed, onMounted, onScopeDispose, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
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
import type { EditRequest, Transition, TranslationLanguage, TranslationRow } from './api';
import { statusTone } from './presentation';

const props = defineProps<{ row: TranslationRow; languages: TranslationLanguage[] }>();
const emit = defineEmits<{ close: []; updated: [row: TranslationRow]; next: [] }>();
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
const compareLocales = ref(['']);
const historyPage = ref(1);
const confirmation = ref<'close' | 'publish' | 'reset' | null>(null);
const cancellation = new AbortController();
const dirty = computed(() => value.value !== (record.value.text ?? '') || comment.value !== '');
const mayEdit = computed(() => auth.can('translations.edit'));
const isDraft = computed(() => ['draft', 'machine_translated'].includes(record.value.status));
const canReview = computed(() => mayEdit.value && isDraft.value);
const canApprove = computed(() => auth.can('translations.approve') && record.value.status === 'needs_review');
const canReject = computed(() => auth.can('translations.review') && record.value.status === 'needs_review');
const canPublish = computed(() => auth.can('translations.publish') && record.value.status === 'approved');
const canReset = computed(() => auth.can('translations.restore') && record.value.source !== 'language_file' && record.value.published_at !== null);
const allowSave = computed(() => mayEdit.value && value.value.trim() !== '' && !busy.value && dirty.value);
const renderedPlaceholders = computed(() => [...new Set(record.value.source_text.match(/(?<![\w/]):[A-Za-z][\w-]*|\{[\w-]+\}/gu) ?? [])]);
const views = computed(() => [
    { id: 'edit', label: t('common.ui.edit') },
    { id: 'history', label: t('admin.translations.history') },
    { id: 'compare', label: t('employer.ui.compare') },
]);
const statusLabel = (status: string) => t(`enums.translation_status.${status}.label`, status);
const compareOptions = computed(() => [
    { value: '', label: t('admin.translations.chooseLanguage') },
    ...props.languages.filter(({ code }) => code !== record.value.locale).map(({ code, name }) => ({ value: code, label: `${name} (${code})` })),
]);

const history = useQuery({
    queryKey: computed(() => ['admin', auth.user?.id, language.current, 'translation-history', record.value.locale, record.value.key, historyPage.value] as const),
    queryFn: ({ signal, queryKey: [, , , , locale, key, page] }) => workspaceApi.history(locale, key, page, signal),
    enabled: computed(() => tab.value === 'history'),
    gcTime: 0,
    retry: false,
});
const comparison = useQuery({
    queryKey: computed(() => ['admin', auth.user?.id, language.current, 'translation-comparison', record.value.key, compareLocales.value[0]] as const),
    queryFn: ({ signal, queryKey: [, , , , key, locale] }) => workspaceApi.rows({ locale, q: key, per_page: 30 }, signal),
    enabled: computed(() => tab.value === 'compare' && Boolean(compareLocales.value[0])),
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
async function run(operation: () => Promise<{ data: TranslationRow }>, successKey: string, next = false) {
    if (busy.value) return;
    busy.value = true;
    errors.value = {};
    problem.value = '';
    message.value = '';
    try {
        const { data } = await operation();
        if (cancellation.signal.aborted) return;
        record.value = data;
        value.value = data.text ?? '';
        comment.value = '';
        confirmation.value = null;
        message.value = t(successKey);
        emit('updated', data);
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
    if (dirty.value) return;
    return run(() => workspaceApi.transition(action, { ...requestPayload(), ...(restore ? { restore_revision: restore } : {}) },
        { signal: cancellation.signal }), 'admin.translations.changeSaved');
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
      <UiTabs v-model="tab" :items="views" :label="t('admin.translations.editor')" :disabled="busy">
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
              <FormField v-if="mayEdit" id="translation-comment" name="comment" :label="t('editor.scorecardComment')" :error="errors.comment" :disabled="busy">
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
                <UiButton v-if="auth.can('translations.restore') && revision.revision !== record.revision && revision.text"
                  variant="secondary" :disabled="dirty || busy" @click="transition('restore', revision.revision)">
                  {{ t('admin.translations.restoreDraft') }}
                </UiButton>
              </li>
            </ol>
            <UiPagination v-model:page="historyPage" :last-page="history.data.value.meta.last_page" :loading="history.isFetching.value" compact />
          </div>
        </template>
        <template #compare>
          <div class="space-y-4">
            <FormField id="translation-compare-locale" :label="t('employer.ui.compare')">
              <FormSelect v-model="compareLocales[0]" :options="compareOptions" />
            </FormField>
            <StateBlock v-if="compareLocales[0] && comparison.isPending.value" state="loading" />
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
      <UiButton v-if="canReview" variant="secondary" :disabled="dirty || busy" data-test="translation-review" @click="transition('review')">
        {{ t('admin.translations.requestReview') }}
      </UiButton>
      <UiButton v-if="canReject" variant="secondary" :disabled="dirty || busy" data-test="translation-reject" @click="transition('reject')">
        {{ t('admin.ui.reject') }}
      </UiButton>
      <UiButton v-if="canApprove" :disabled="dirty || busy" data-test="translation-approve" @click="transition('approve')">
        {{ t('admin.ui.approve') }}
      </UiButton>
      <UiButton v-if="canPublish" :disabled="dirty || busy" data-test="translation-publish" @click="confirmation = 'publish'">
        {{ t('admin.translations.publish') }}
      </UiButton>
      <UiButton v-if="canReset" variant="secondary" :disabled="dirty || busy" @click="confirmation = 'reset'">
        {{ t('admin.translations.reset') }}
      </UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog :open="confirmation !== null" :title="t(confirmation === 'close' ? 'admin.translations.discard' : confirmation === 'reset' ? 'admin.translations.reset' : 'admin.translations.publish')"
    :description="t(confirmation === 'close' ? 'admin.translations.discardDescription' : confirmation === 'reset' ? 'admin.translations.resetDescription' : 'admin.translations.publishDescription')"
    :confirm-label="t('offers.confirm')" :loading="busy" :close-on-confirm="false"
    @confirm="confirm" @cancel="confirmation = null" />
</template>

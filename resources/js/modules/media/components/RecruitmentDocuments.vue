<script setup lang="ts">
import { computed, nextTick, onScopeDispose, ref, useTemplateRef, shallowRef, useId, watch } from 'vue';
import FileIcon from '@/components/data-display/FileIcon.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormEditable from '@/components/forms/FormEditable.vue';
import FormField from '@/components/forms/FormField.vue';
import FormFileUpload from '@/components/forms/FormFileUpload.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { RecruitmentDocument } from '@/types/openapi.generated';
import { useRecruitmentDocuments, type DocumentOwner } from '../api/recruitmentDocuments';

const props = defineProps<DocumentOwner>();
const language = useLanguageStore();
const { text: t } = language;
const { context, open, rows, page, purposes, change, rename, renaming, errorState, lastPage, loading, error, retry } = useRecruitmentDocuments(props);
const panelId = useId();
const headingId = useId();
const heading = useTemplateRef<HTMLElement>('heading');
const working = ref(false);
const modal = ref(false);
const name = ref('');
const purpose = ref('');
const file = shallowRef<File | null>(null);
const busy = computed(() => working.value || renaming.value !== undefined);
const deleting = ref<RecruitmentDocument>();
const errors = ref<Record<string, string[]>>({});
const failure = shallowRef<unknown>();
const notice = ref<'saved' | 'removed'>();
const visible = computed(() => !props.public || rows.value.length || (error.value && !['not-found', 'forbidden'].includes(errorState.value)));
const routeParams = computed(() => ({ subject: props.subject, owner: props.owner }));
const publicPurpose = (value: string) => props.subject === 'job' && ['job_description', 'test_assignment'].includes(value);
const typeLabel = (value: string) => t('media.documents.' + value);
const privacy = computed(() => publicPurpose(purpose.value) ? t('media.documents.public') : t('media.documents.private'));
let active = true;
onScopeDispose(() => { active = false; });

function displaySize(bytes: number) {
    if (bytes < 1024) return formatNumber(bytes, { style: 'unit', unit: 'byte' });
    const large = bytes >= 1024 ** 2;
    return formatNumber(bytes / (large ? 1024 ** 2 : 1024), {
        style: 'unit', unit: large ? 'megabyte' : 'kilobyte', maximumFractionDigits: 1,
    });
}

function clear() {
    modal.value = false;
    deleting.value = undefined;
    errors.value = {};
    failure.value = undefined;
    file.value = null;
    name.value = '';
    purpose.value = '';
}

watch(context, () => {
    clear();
    working.value = false;
    notice.value = undefined;
}, { flush: 'sync' });

function prepareDialog(event: MouseEvent) {
    // WebKit does not always focus a button when it was clicked with a pointer.
    // UiModal restores focus to the active element captured before opening.
    if (event.currentTarget instanceof HTMLElement) event.currentTarget.focus({ preventScroll: true });
    clear();
    notice.value = undefined;
}

function requestRemoval(event: MouseEvent, row: RecruitmentDocument) {
    prepareDialog(event);
    deleting.value = row;
}

function prepareUpload(event: MouseEvent) {
    prepareDialog(event);
    purpose.value = purposes.value.find((value) => !publicPurpose(value)) ?? purposes.value[0] ?? '';
    modal.value = true;
}

function toggleRename(id: number, editing: boolean) {
    if (editing) {
        notice.value = undefined;
        renaming.value = id;
    } else if (renaming.value === id) renaming.value = undefined;
}

async function submit() {
    if (busy.value) return;
    const before = context.value;
    const removed = deleting.value;
    working.value = true;
    errors.value = {};
    failure.value = undefined;
    notice.value = undefined;
    try {
        const current = removed ? await change({ action: 'remove', id: removed.id })
            : file.value && await change({ action: 'upload', name: name.value, purpose: purpose.value, file: file.value });
        if (!active || !current) return;
        working.value = false;
        clear();
        notice.value = removed ? 'removed' : 'saved';
        await nextTick();
        if (removed) heading.value?.focus({ preventScroll: true });
    } catch (issue) {
        if (!active || before !== context.value) return;
        errors.value = validationErrors(issue);
        if (removed || !errors.value.name && !errors.value.file && !errors.value.purpose) failure.value = issue;
    } finally {
        if (active && before === context.value) working.value = false;
    }
}
</script>

<template>
  <div v-if="visible" class="min-w-0 space-y-3" data-test="recruitment-documents" :data-subject="subject" :data-owner="owner">
    <UiButton v-if="!props.public" variant="secondary" size="sm" icon="document" :aria-expanded="open" :aria-controls="panelId"
      :disabled="busy" @click="open = !open; notice = undefined">
      {{ open ? t('media.documents.close') : t('media.documents.open') }}
    </UiButton>
    <section v-show="open" :id="panelId" class="min-w-0 space-y-3" :aria-labelledby="headingId" :aria-busy="loading || undefined">
      <div class="ui-split">
        <div ref="heading" tabindex="-1">
          <UiHeading as="h3" :id="headingId">{{ t('media.documents.title') }}</UiHeading>
        </div>
        <UiButton v-if="purposes.length" icon="upload" size="sm" :disabled="busy" @click="prepareUpload">{{ t('media.documents.add') }}</UiButton>
      </div>
      <UiAlert v-if="notice" variant="success" :message="notice === 'saved' ? t('media.documents.saved') : t('media.documents.removed')"
        announce dismissible @dismiss="notice = undefined" />
      <StateBlock v-if="error" :state="errorState" :message="errorMessage(error)" :action-label="t('common.retry')" @action="retry()" />
      <StateBlock v-else-if="loading && !rows.length" state="loading" />
      <p v-else-if="!rows.length" class="text-sm text-secondary">{{ t('media.documents.empty') }}</p>
      <ul v-else class="min-w-0 divide-y divide-control">
        <li v-for="row in rows" :key="row.id" :data-document="row.id" class="flex min-w-0 flex-wrap items-center justify-between gap-3 py-3">
          <div class="min-w-0 flex-1 basis-52 space-y-1">
            <FormEditable v-if="!props.public && row.can_update" :key="`${subject}:${owner}:${companyId}:${row.id}`"
              :model-value="row.name" icon="document" name="name" :label="t('media.documents.name')" :maxlength="120" required
              validation-route="auth.recruitment-documents.update" :validation-route-params="{ ...routeParams, document: row.id }"
              :edit-label="t('media.documents.rename')" :save-label="t('media.save')" :save="(value: string) => rename(row.id, value)"
              :disabled="(loading || busy) && renaming !== row.id" @editing="toggleRename(row.id, $event)" @saved="notice = 'saved'">
              <template #preview="{ value }">
                <FileIcon :mime="row.mime" size="button" />
                <span class="min-w-0 wrap-anywhere text-sm font-semibold text-strong">{{ value }}</span>
              </template>
            </FormEditable>
            <div v-else class="flex items-center gap-2 text-sm font-semibold text-strong">
              <FileIcon :mime="row.mime" size="button" />
              <span class="min-w-0 wrap-anywhere">{{ row.name }}</span>
            </div>
            <p class="wrap-anywhere text-sm text-secondary">{{ typeLabel(row.purpose) }} · {{ displaySize(row.size_bytes) }}</p>
            <p v-if="!props.public && publicPurpose(row.purpose)" class="text-sm text-secondary">{{ t('media.documents.public') }}</p>
          </div>
          <div class="flex min-w-0 flex-wrap gap-2">
            <UiButton :href="row.download_url" icon="download" variant="secondary" size="sm" :aria-label="t('common.ui.download') + ' · ' + row.name">
              {{ t('common.ui.download') }}
            </UiButton>
            <UiButton v-if="!props.public && row.can_delete" icon="delete" aria-haspopup="dialog" variant="ghost" size="sm" :aria-label="t('media.documents.remove') + ' · ' + row.name"
              :disabled="busy" @click="requestRemoval($event, row)">{{ t('media.documents.remove') }}</UiButton>
          </div>
        </li>
      </ul>
      <UiPagination v-if="lastPage > 1" v-model:page="page" :last-page="lastPage" :loading="loading" :disabled="busy" compact />
    </section>

    <UiModal v-if="modal" open :title="t('media.documents.add')" :busy="working" @close="clear">
      <UiForm validation-route="auth.recruitment-documents.store"
        :validation-route-params="routeParams" :validation-values="{ name, purpose, file }" class="space-y-4" @submit="submit">
        <UiAlert v-if="failure" variant="danger" :message="errorMessage(failure)" announce />
        <FormField name="name" icon="document" :label="t('media.documents.name')" :error="errors.name" :disabled="working" required>
          <FormInput v-model="name" maxlength="120" data-autofocus @update:model-value="errors.name = []" />
        </FormField>
        <FormField name="purpose" icon="category" :label="t('media.documents.purpose')" :description="privacy"
          :error="errors.purpose" :disabled="working" required>
          <FormSelect v-model="purpose" @update:model-value="errors.purpose = []">
            <template #options>
              <option v-for="option in purposes" :key="option" :value="option">{{ typeLabel(option) }}</option>
            </template>
          </FormSelect>
        </FormField>
        <FormField name="file" icon="upload" :label="t('media.documents.file')" :description="t('media.documents.help')"
          :error="errors.file" :disabled="working" required>
          <FormFileUpload v-model="file" accept=".pdf" :max-size="5 * 1024 * 1024" dropzone @update:model-value="errors.file = []" />
        </FormField>
        <div class="flex flex-wrap justify-end gap-2">
          <UiButton icon="close" variant="secondary" :disabled="working" @click="clear">{{ t('editor.cancel') }}</UiButton>
          <UiButton icon="save" type="submit" :loading="working">{{ t('media.save') }}</UiButton>
        </div>
      </UiForm>
    </UiModal>
    <UiConfirmDialog v-if="deleting" open :title="t('media.documents.remove')" confirm-icon="delete"
      :description="[deleting.name, t('media.documents.confirm')].join(' · ')" :error="failure ? errorMessage(failure) : undefined"
      :confirm-label="t('media.documents.remove')" :loading="working" :close-on-confirm="false" @cancel="clear" @confirm="submit" />
  </div>
</template>

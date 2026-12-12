<script setup>
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormInput, FormSelect } from '@/components/forms';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { createTalentPool, removeTalentPoolMember, saveTalentPoolMember } from '@/modules/talent-pool/api';
import { defineAsyncComponent, reactive, ref } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormField from '@/components/forms/FormField.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { formatDate, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const page = ref(1);
const entryPage = ref(1);
const list = ref(null);
const language = useLanguageStore();
const { data: lists, meta, loading, error, errorState, load, params, scoped } = useWorkspaceData(apiRoutes.audienceEmployerTalentPoolIndex(), { filters: () => ({ page: page.value }) });
const { data: entries, meta: entryMeta, loading: entriesLoading, error: entriesError, load: loadEntries } = useWorkspaceData(
    () => list.value ? apiRoutes.audienceEmployerTalentPoolEntries(list.value) : null, { filters: () => ({ page: entryPage.value }) },
);
const { data: applications } = useWorkspaceData(apiRoutes.audienceEmployerApplicationsIndex(), { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const listDraft = reactive({ name: '', category: '' });
const emptyEntry = { application_id: '', tags: '', note: '', retain_until: '', remind_at: '' };
const entryDraft = reactive({ ...emptyEntry });
let storedFieldsShown = false;

function create() {
    submit(async () => {
        const result = await createTalentPool(listDraft, { params: params.value });
        Object.assign(listDraft, { name: '', category: '' });
        await load();
        selectList(result.data.id);
    }, uiText('employer.ui.candidate-list-created'));
}

function add() {
    submit(async () => {
        const { application_id, note, ...entry } = entryDraft;
        if (typeof note !== 'string') entry.note_document = note;
        else if (note) entry.note = note;
        entry.tags = entry.tags.split(',').map((tag) => tag.trim()).filter(Boolean);
        entry.remind_at = entry.remind_at ? new Date(entry.remind_at).toISOString() : null;
        await saveTalentPoolMember(list.value, application_id, entry, { params: params.value });
        resetEntry();
        await loadEntries();
    }, uiText('employer.talentPool.candidateAdded'));
}

function resetEntry() {
    Object.assign(entryDraft, emptyEntry);
    storedFieldsShown = false;
}

function localDateTime(value) {
    const date = new Date(value);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

function selectList(id) {
    if (list.value !== id) resetEntry();
    list.value = id;
    entryPage.value = 1;
}

function selectApplication() {
    const entry = entries.value?.find((item) => item.application_id === entryDraft.application_id);
    // Saving replaces the whole entry, so a listed applicant starts from the stored values. A past reminder is not offered again.
    if (entry || storedFieldsShown) {
        entryDraft.tags = entry?.tags.join(', ') ?? '';
        entryDraft.retain_until = entry?.retain_until.slice(0, 10) ?? '';
        entryDraft.remind_at = entry?.remind_at && new Date(entry.remind_at) > new Date() ? localDateTime(entry.remind_at) : '';
    }
    storedFieldsShown = Boolean(entry);
    entryDraft.note = entry?.note_document ?? entry?.note ?? '';
}

function remove(application) {
    submit(async () => {
        await removeTalentPoolMember(list.value, application, { params: params.value });
        await loadEntries();
    }, uiText('employer.talentPool.candidateRemoved'));
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('navigation.employer.talent-pool')" :description="uiText('employer.talentPool.intro')" />
  <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
    <div v-if="lists" class="grid items-start gap-5 lg:layout-talent-lists">
      <section :class="panel" class="space-y-5">
        <UiHeading as="h2" class="font-semibold">{{ uiText('employer.ui.candidate-lists') }}</UiHeading>
        <ul class="space-y-1">
          <li v-for="item in lists" :key="item.id">
            <UiButton unstyled type="button" class="w-full rounded-md px-3 py-2 text-left text-sm hover:bg-canvas"
              :class="list === item.id ? 'bg-info-surface font-semibold text-info' : 'text-secondary'" :aria-pressed="list === item.id"
              @click="selectList(item.id)">
              <UiIcon name="list-details" size="inline" /> {{ item.name }} <span v-if="item.category" class="block text-xs text-muted">{{ item.category }}</span>
            </UiButton>
          </li>
        </ul>
        <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
        <UiForm validation-route="audience.employer.talent-pool.store" :validation-values="listDraft" class="space-y-2 border-t border-subtle pt-4" @submit="create">
          <FormErrorSummary :errors="validation.pick('name', 'category')" focus-on-error />
          <UiHeading as="h3" class="text-card-title">{{ uiText('employer.ui.create-a-list') }}</UiHeading>
          <FormField :label="uiText('candidate.search.listName')" required name="name" :error="validation.messages('name')">
            <FormInput v-model="listDraft.name" maxlength="150" />
          </FormField>
          <FormField icon="jobs" :label="uiText('common.ui.professional-category')" name="category" :error="validation.messages('category')">
            <FormInput v-model="listDraft.category" maxlength="150" />
          </FormField>
          <UiButton type="submit" :class="primaryButton" :disabled="saving"><UiIcon name="add" size="inline" /> {{ uiText('employer.ui.create-list') }}</UiButton>
        </UiForm>
      </section>

      <div v-if="list" class="space-y-5">
        <WorkspaceStatus :loading="entriesLoading" :error="entriesError" @retry="loadEntries">
          <section :class="panel">
            <UiHeading as="h2" class="font-semibold">{{ lists.find((item) => item.id === list)?.name ?? uiText('employer.ui.selected-list') }}</UiHeading>
            <p v-if="!entries?.length" class="mt-2 text-sm text-secondary">{{ uiText('employer.ui.no-eligible-candidates-saved') }}</p>
            <ul v-else class="mt-2 divide-y divide-subtle">
              <li v-for="entry in entries" :key="entry.id" class="flex flex-wrap justify-between gap-3 py-3 text-sm">
                <div class="flex min-w-0 items-center gap-3">
                  <UiAvatar :name="entry.candidate_name" :src="entry.candidate_avatar_url" :size="40" decorative />
                  <div class="min-w-0 wrap-anywhere">
                    <UiLink :to="scoped(pagePath('employer.applications.show', { id: entry.application_id }))" purpose="record" class="font-semibold">{{ entry.candidate_name }}</UiLink>
                    <p v-if="entry.tags.length" class="text-secondary">{{ entry.tags.join(' · ') }}</p>
                    <RichTextContent v-if="entry.note" :value="entry.note_document ?? entry.note" class="text-secondary" />
                    <p class="mt-1 text-xs text-muted">{{ uiText('employer.talentPool.retentionDescription', undefined, { value1: (formatDate(entry.retain_until)) }) }}</p>
                    <p v-if="entry.remind_at" class="mt-1 text-xs text-muted">{{ uiText('employer.ui.reminder-value1', undefined, { value1: (formatDate(entry.remind_at)) }) }}</p>
                  </div>
                </div>
                <UiButton variant="secondary" type="button" :class="secondaryButton" :disabled="saving" @click="remove(entry.application_id)"><UiIcon name="delete" size="inline" /> {{ uiText('common.ui.remove') }}</UiButton>
                <RecruitmentDocuments class="w-full" subject="talent_entry" :owner="entry.id" :company-id="params.company_id" />
              </li>
            </ul>
            <UiPagination class="mt-4" :page="entryMeta.current_page ?? entryPage" :last-page="entryMeta.last_page" size="md" compact @update:page="entryPage = $event" />
          </section>
        </WorkspaceStatus>

        <UiForm validation-route="audience.employer.talent-pool.entries.save" :class="panel" class="space-y-3" @submit="add">
          <FormErrorSummary :errors="validation.pick('application_id', 'tags', 'note_document', 'note', 'retain_until', 'remind_at')" focus-on-error />
          <UiHeading as="h2" class="font-semibold">{{ uiText('employer.ui.save-an-applicant') }}</UiHeading>
          <FormField :label="uiText('common.ui.application')" required name="application_id" :error="validation.messages('application_id')">
            <FormSelect v-model="entryDraft.application_id" @change="selectApplication">
              <template #options>
                <option value="">{{ uiText('employer.ui.choose-an-application') }}</option>
                <option v-for="item in applications ?? []" :key="item.id" :value="item.id">{{ item.candidate.name }} · {{ item.job.title }}</option>
              </template>
            </FormSelect>
          </FormField>
          <FormField :label="uiText('employer.ui.tags-comma-separated')" name="tags" :error="validation.messages('tags')">
            <FormInput v-model="entryDraft.tags" maxlength="500" />
          </FormField>
          <FormField id="talent-pool-note" name="note_document" :error="errors.note_document ?? errors.note" :label="language.text('editor.recruitmentNote')" :disabled="saving">
            <FormRichTextEditor v-model="entryDraft.note" format="json" />
          </FormField>
          <div class="grid gap-3 sm:grid-cols-2">
            <FormField icon="calendar" :label="uiText('employer.ui.retain-through')" required name="retain_until" :error="validation.messages('retain_until')">
              <FormInput v-model="entryDraft.retain_until" type="date" />
            </FormField>
            <FormField :label="uiText('employer.ui.reminder')" name="remind_at" :error="validation.messages('remind_at')">
              <FormInput v-model="entryDraft.remind_at" type="datetime-local" />
            </FormField>
          </div>
          <UiButton type="submit" :class="primaryButton" :disabled="saving"><UiIcon name="save" size="inline" /> {{ uiText('employer.ui.save-applicant') }}</UiButton>
        </UiForm>
      </div>
      <StateBlock v-else :title="uiText('employer.ui.select-a-list')" :message="uiText('employer.talentPool.selectListHint')" />
    </div>
  </WorkspaceStatus>
</template>

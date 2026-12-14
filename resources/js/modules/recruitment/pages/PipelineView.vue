<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useCompanyChanges } from '@/components/companies/useCompanyChanges';
import { stageConfirmation } from '../components/stageConfirmation';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { ApplicationStatusPipeline } from '@/generated/enums';
import { loadRecruitmentPipeline, replacePipelineStages } from '@/modules/recruitment/api';
import { ApiError } from '@/api/errors';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, reactive, ref, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { FormField, FormSelect } from '@/components/forms';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { loadEmployerApplication, moveApplication } from '@/modules/applications/api';
import ApplicationReviewEvidence from '@/modules/applications/components/ApplicationReviewEvidence.vue';
import ApplicationReviewHistory from '@/modules/applications/components/ApplicationReviewHistory.vue';
import ApplicationStageBadge from '@/modules/applications/components/ApplicationStageBadge.vue';
import PipelineResults from '../components/PipelineResults.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { endpoint, formatDate, panel, useWorkspaceData } from '../../../composables/employerWorkspace';
import PipelineStageFields from '../components/PipelineStageFields.vue';

const route = useRoute();
const router = useRouter();
const language = useLanguageStore();
const { text: uiText } = language;
const positiveInt = (value) => typeof value === 'string' && /^[1-9]\d*$/.test(value) && Number.isSafeInteger(Number(value));
const setQuery = (changes) => router.replace({ query: { ...route.query, ...changes } });
const page = computed({
    get: () => positiveInt(route.query.page) && Number(route.query.page) <= 1000000 ? Number(route.query.page) : 1,
    set: (value) => { void setQuery({ page: value > 1 ? String(value) : undefined }); },
});
const job = computed({
    get: () => positiveInt(route.query.job_id) ? route.query.job_id : '',
    set: (value) => { void setQuery({ job_id: value ? String(value) : undefined, page: undefined }); },
});
const view = computed({
    get: () => ['table', 'list'].includes(route.query.view) ? route.query.view : 'board',
    set: (value) => { void setQuery({ view: value === 'board' ? undefined : value }); },
});
const selectedApplication = ref(null);
const { data, meta, loading, refreshing, stale, error, errorState, load, refresh, params, scoped } = useWorkspaceData(null, {
    request: loadRecruitmentPipeline,
    locale: () => language.current,
    filters: () => ({ page: page.value, job_id: job.value || undefined }),
});
const { data: jobs } = useWorkspaceData(apiRoutes.audienceEmployerJobsIndex(), { filters: () => ({ per_page: 50 }) });
const preview = useWorkspaceData(() => selectedApplication.value ? apiRoutes.audienceEmployerApplicationsShow(selectedApplication.value.id) : null, {
    request: (options) => selectedApplication.value ? loadEmployerApplication(selectedApplication.value.id, options) : Promise.resolve({ data: null }),
    locale: () => language.current,
});
const { saving, notice, problem, submitChange, confirmation, dialog } = useCompanyChanges();
watch([job, page], dialog.cancel);
const stageDraft = reactive([]);
const editing = ref(false);
const editorHeading = ref(null);
const editorButton = useTemplateRef('editorButton');
watch(() => params.value.company_id, () => {
    selectedApplication.value = null;
    editing.value = false;
    notice.value = '';
    problem.value = '';
});

function editStages() {
    stageDraft.splice(0, stageDraft.length, ...data.value.filter(({ status_key }) => status_key !== 'withdrawn')
        .map(({ key, name, public_status }) => ({ key, name, public_status })));
    editing.value = true;
    void nextTick(() => editorHeading.value?.focus());
}

function closeEditor() {
    editing.value = false;
    void nextTick(() => editorButton.value?.$el?.focus());
}

function addStage() {
    stageDraft.push({ key: '', name: '', public_status: null });
}

function removeStage(index) {
    stageDraft.splice(index, 1);
}

function reorder(index, step) {
    const next = index + step;
    if (next < 0 || next >= stageDraft.length) return;
    const [stage] = stageDraft.splice(index, 1);
    stageDraft.splice(next, 0, stage);
}

const removedStages = computed(() => {
    const remaining = new Set(stageDraft.map(({ key }) => key));
    return (data.value ?? []).filter(({ status_key, key }) => status_key !== 'withdrawn' && !remaining.has(key));
});

function saveStages() {
    if (stale.value || loading.value) return;
    const prompt = removedStages.value.length ? () => ({
        title: uiText('employer.ui.save-stages'),
        description: uiText('confirmation.hiring.removeRows') + ' ' + removedStages.value.map(({ name }) => name).join(', '),
        confirmLabel: uiText('employer.ui.save-stages'),
        confirmIcon: 'save',
    }) : null;
    submitChange(prompt, async () => {
        await replacePipelineStages({ stages: stageDraft }, { params: params.value });
        await load();
        closeEditor();
    }, uiText('employer.ui.pipeline-stages-saved'));
}

function move(application, stage) {
    if (!application || !stage || saving.value || stale.value || loading.value || !meta.value.can_move_cards) return;
    const target = data.value?.find(({ key }) => key === stage);
    const card = data.value?.flatMap(({ applications }) => applications).find(({ id }) => id === application);
    if (!target || !card?.allowed_stage_keys?.includes(stage)) return;
    const prompt = stageConfirmation(uiText, card, target);
    let conflict = false;
    submitChange(prompt && (() => ({ ...prompt(), disabled: conflict })), async () => {
        const company = params.value.company_id;
        try {
            await moveApplication(application, { stage_key: stage }, { params: params.value });
        } catch (issue) {
            if (issue instanceof ApiError && issue.status === 409 && company === params.value.company_id) {
                conflict = true;
                await refresh();
            }
            throw issue;
        }
        if (company === params.value.company_id) await refresh();
    }, uiText('employer.ui.applicant-moved'));
}

const statusOptions = computed(() => ApplicationStatusPipeline.map(value => ({ value, label: uiText(`enums.application_status.${value}.label`) })));
</script>

<template>
  <PageHeader :title="uiText('employer.ui.recruitment-pipeline')" :description="uiText('employer.pipeline.intro')">
    <template v-if="meta.can_manage_stages" #actions>
      <UiButton ref="editorButton" variant="secondary" :disabled="!editing && (loading || stale)" :aria-expanded="editing" :aria-controls="editing ? 'pipeline-stage-editor' : undefined"
        @click="editing ? closeEditor() : editStages()">
        <UiIcon :name="editing ? 'close' : 'settings'" size="button" />
        {{ editing ? uiText('employer.ui.close-stage-editor') : uiText('employer.ui.configure-stages') }}
      </UiButton>
    </template>
  </PageHeader>
  <WorkspaceStatus layout="cards" :loading="loading" :refreshing="refreshing" :stale="stale" :error="error" :error-state="errorState" @retry="refresh">
    <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
    <UiForm validation-route="audience.employer.pipeline.stages.update" v-if="editing" id="pipeline-stage-editor" :class="panel" class="mb-5 ui-editor-form" @submit="saveStages">
      <UiHeading as="h2" :ref="el => { editorHeading = el && '$el' in el ? el.$el : null }" tabindex="-1" class="text-section-title font-semibold">{{ uiText('employer.ui.company-stages') }}</UiHeading>
      <PipelineStageFields :stage-draft="stageDraft" :status-options="statusOptions" @move="reorder" @remove="removeStage" />
      <UiRegion class="ui-editor-actions">
        <UiButton icon="add" variant="secondary" @click="addStage">{{ uiText('employer.ui.add-stage') }}</UiButton>
        <UiButton icon="save" type="submit" :aria-haspopup="removedStages.length ? 'dialog' : undefined" :loading="saving" :disabled="loading || stale">{{ uiText('employer.ui.save-stages') }}</UiButton>
      </UiRegion>
    </UiForm>

    <UiRegion :class="panel" class="mb-4">
      <FormField icon="jobs" id="pipeline-vacancy" class="max-w-sm" :label="uiText('common.ui.vacancy')">
        <FormSelect v-model="job" :options="(jobs ?? []).map(({ id, title }) => ({ value: String(id), label: title }))"
          :placeholder="uiText('employer.ui.all-vacancies')" />
      </FormField>
    </UiRegion>

    <PipelineResults v-if="data" v-model="view" :columns="data" :allow-moves="meta.can_move_cards === true"
      :disabled="saving || loading || stale" @inspect="selectedApplication = $event" @move="move" />
    <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
  </WorkspaceStatus>
  <UiModal scrollable size="lg" v-if="selectedApplication" open :title="selectedApplication.candidate.name" :description="selectedApplication.job.title"
    @close="selectedApplication = null">
    <WorkspaceStatus layout="detail" :loading="preview.loading.value" :error="preview.error.value" :error-state="preview.errorState.value" @retry="preview.load">
      <UiRegion v-if="preview.data.value" class="space-y-3">
        <ApplicationStageBadge :name="preview.data.value.current_stage.name" :status-key="preview.data.value.current_stage.status_key" />
        <ApplicationReviewEvidence :application="preview.data.value" :resume-url="endpoint(apiRoutes.audienceEmployerApplicationResume(selectedApplication.id), params)"
          :calendar="scoped(pagePath('employer.calendar'), { application_id: selectedApplication.id })" />
        <ApplicationReviewHistory :application="preview.data.value" />
        <UiRegion as="section" v-if="preview.data.value.notes.length" :class="panel" class="min-w-0 wrap-anywhere">
          <UiHeading as="h3" class="font-semibold">{{ uiText('employer.ui.internal-notes') }}</UiHeading>
          <UiRecordList class="mt-2 divide-y divide-subtle" :items="preview.data.value.notes" item-class="py-2 text-sm" v-slot="{ item: entry }">
            <UiRegion v-if="entry.author" class="mb-1 flex items-center gap-2">
                <UiAvatar :src="entry.author.avatar_url" :name="entry.author.name" :size="24" decorative />
                <UiText as="span" inherit>{{ entry.author.name }}</UiText>
              </UiRegion>
              <RichTextContent :value="entry.body_document ?? entry.body" />
            <UiText inherit class="text-xs text-muted">{{ formatDate(entry.created_at) }}</UiText>
          </UiRecordList>
        </UiRegion>
      </UiRegion>
    </WorkspaceStatus>
    <template #footer>
      <UiButton icon="resume" :to="scoped(pagePath('employer.applications.show', { id: selectedApplication.id }))">{{ uiText('common.ui.application-details') }}</UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog v-bind="confirmation" />
</template>

<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { ApplicationStatusPipeline } from '@/generated/enums';
import { loadRecruitmentPipeline, replacePipelineStages } from '@/modules/recruitment/api';
import { ApiError } from '@/api/errors';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { FormField, FormInput, FormSelect } from '@/components/forms';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import { loadEmployerApplication, moveApplication } from '@/modules/applications/api';
import ApplicationReviewEvidence from '@/modules/applications/components/ApplicationReviewEvidence.vue';
import ApplicationReviewHistory from '@/modules/applications/components/ApplicationReviewHistory.vue';
import ApplicationStageBadge from '@/modules/applications/components/ApplicationStageBadge.vue';
import PipelineResults from '../components/PipelineResults.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { endpoint, formatDate, panel, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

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
const { saving, notice, problem, submit } = useOperation();
const stageDraft = reactive([]);
const editing = ref(false);
const editorHeading = ref(null);
const editorButton = ref(null);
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

function saveStages() {
    if (stale.value || loading.value) return;
    submit(async () => {
        await replacePipelineStages({ stages: stageDraft }, { params: params.value });
        await load();
        closeEditor();
    }, uiText('employer.ui.pipeline-stages-saved'));
}

function move(application, stage) {
    if (!application || !stage) return;
    submit(async () => {
        const company = params.value.company_id;
        try {
            await moveApplication(application, { stage_key: stage }, { params: params.value });
        } catch (issue) {
            if (issue instanceof ApiError && issue.status === 409 && company === params.value.company_id) await refresh();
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
    <UiForm validation-route="audience.employer.pipeline.stages.update" v-if="editing" id="pipeline-stage-editor" :class="panel" class="mb-5 space-y-4" @submit="saveStages">
      <UiHeading as="h2" :ref="el => { editorHeading = el && '$el' in el ? el.$el : null }" tabindex="-1" class="text-section-title font-semibold">{{ uiText('employer.ui.company-stages') }}</UiHeading>
      <ul class="space-y-3">
        <li v-for="(stage, index) in stageDraft" :key="index" class="grid gap-2 rounded-lg border border-subtle p-3 lg:layout-stage-fields">
          <FormField :name="`stages.${index}.key`" icon="category" :label="uiText('employer.ui.stage-key')" required>
            <FormInput v-model="stage.key" pattern="[a-z][a-z0-9-]*" maxlength="40" :clearable="false" />
          </FormField>
          <FormField :name="`stages.${index}.name`" icon="edit" :label="uiText('employer.ui.display-name')" required>
            <FormInput v-model="stage.name" maxlength="60" :clearable="false" />
          </FormField>
          <FormField :name="`stages.${index}.public_status`" icon="profile" :label="uiText('employer.ui.candidate-status')">
            <FormSelect v-model="stage.public_status" :options="statusOptions" :placeholder="uiText('employer.ui.keep-previous-status')" :empty-value="null" />
          </FormField>
          <div class="self-end flex flex-wrap gap-1">
            <UiButton icon="trend-up" variant="secondary" size="sm" :disabled="index === 0" @click="reorder(index, -1)">{{ uiText('employer.ui.up') }}</UiButton>
            <UiButton icon="trend-down" variant="secondary" size="sm" :disabled="index === stageDraft.length - 1" @click="reorder(index, 1)">{{ uiText('employer.ui.down') }}</UiButton>
            <UiButton icon="delete" variant="secondary" size="sm" :disabled="stageDraft.length <= 2" @click="removeStage(index)">{{ uiText('common.ui.remove') }}</UiButton>
          </div>
        </li>
      </ul>
      <div class="flex flex-wrap gap-2">
        <UiButton icon="add" variant="secondary" :disabled="stageDraft.length >= 20" @click="addStage">{{ uiText('employer.ui.add-stage') }}</UiButton>
        <UiButton icon="save" type="submit" :loading="saving" :disabled="loading || stale">{{ uiText('employer.ui.save-stages') }}</UiButton>
      </div>
    </UiForm>

    <div :class="panel" class="mb-4">
      <FormField icon="jobs" id="pipeline-vacancy" class="max-w-sm" :label="uiText('common.ui.vacancy')">
        <FormSelect v-model="job" :options="(jobs ?? []).map(({ id, title }) => ({ value: String(id), label: title }))"
          :placeholder="uiText('employer.ui.all-vacancies')" />
      </FormField>
    </div>

    <PipelineResults v-if="data" v-model="view" :columns="data" :allow-moves="meta.can_move_cards === true"
      :disabled="saving || loading || stale" @inspect="selectedApplication = $event" @move="move" />
    <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
  </WorkspaceStatus>
  <UiDrawer v-if="selectedApplication" open :title="selectedApplication.candidate.name" :description="selectedApplication.job.title"
    @update:open="!$event && (selectedApplication = null)">
    <WorkspaceStatus layout="detail" :loading="preview.loading.value" :error="preview.error.value" :error-state="preview.errorState.value" @retry="preview.load">
      <div v-if="preview.data.value" class="space-y-3">
        <ApplicationStageBadge :name="preview.data.value.current_stage.name" :status-key="preview.data.value.current_stage.status_key" />
        <ApplicationReviewEvidence :application="preview.data.value" :resume-url="endpoint(apiRoutes.audienceEmployerApplicationResume(selectedApplication.id), params)"
          :calendar="scoped(pagePath('employer.calendar'), { application_id: selectedApplication.id })" />
        <ApplicationReviewHistory :application="preview.data.value" />
        <section v-if="preview.data.value.notes.length" :class="panel" class="min-w-0 wrap-anywhere">
          <UiHeading as="h3" class="font-semibold">{{ uiText('employer.ui.internal-notes') }}</UiHeading>
          <ul class="mt-2 divide-y divide-subtle">
            <li v-for="entry in preview.data.value.notes" :key="entry.id" class="py-2 text-sm">
              <div v-if="entry.author" class="mb-1 flex items-center gap-2">
                  <UiAvatar :src="entry.author.avatar_url" :name="entry.author.name" :size="24" decorative />
                  <span>{{ entry.author.name }}</span>
                </div>
                <RichTextContent :value="entry.body_document ?? entry.body" />
              <p class="text-xs text-muted">{{ formatDate(entry.created_at) }}</p>
            </li>
          </ul>
        </section>
      </div>
    </WorkspaceStatus>
    <template #footer>
      <UiButton icon="resume" :to="scoped(pagePath('employer.applications.show', { id: selectedApplication.id }))">{{ uiText('common.ui.application-details') }}</UiButton>
    </template>
  </UiDrawer>
</template>

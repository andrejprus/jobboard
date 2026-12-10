<script setup>
import { movePipelineApplication, replacePipelineStages } from '@/modules/recruitment/api';
import { useLanguageStore } from '@/stores/language';
import { reactive, ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import UiKanbanBoard from '@/components/data-display/UiKanbanBoard.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import WorkspacePagination from '../../../components/navigation/WorkspacePagination.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { field, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const statuses = ['pending', 'viewed', 'reviewed', 'shortlisted', 'interview', 'offer', 'offer_accepted', 'hired', 'rejected', 'closed'];
const page = ref(1);
const job = ref('');
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/pipeline', { filters: () => ({ page: page.value, job_id: job.value || undefined }) });
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, submit } = useOperation();
const stageDraft = reactive([]);
const editing = ref(false);

function editStages() {
    stageDraft.splice(0, stageDraft.length, ...data.value.map(({ key, name, public_status }) => ({ key, name, public_status })));
    editing.value = true;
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
    submit(async () => {
        await replacePipelineStages({ stages: stageDraft }, { params: params.value });
        editing.value = false;
        await load();
    }, uiText('employer.ui.pipeline-stages-saved'));
}

function move(application, stage) {
    if (!application || !stage) return;
    submit(async () => {
        await movePipelineApplication(application, { stage_key: stage }, { params: params.value });
        await load();
    }, uiText('employer.ui.applicant-moved'));
}


const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.recruitment-pipeline')" :description="uiText('employer.pipeline.intro')">
    <template v-if="meta.can_manage_stages" #actions>
      <button type="button" :class="secondaryButton" @click="editing ? editing = false : editStages()">{{ editing ? uiText('employer.ui.close-stage-editor') : uiText('employer.ui.configure-stages') }}</button>
    </template>
  </PageHeader>
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
    <form v-if="editing" :class="panel" class="mb-5 space-y-3" @submit.prevent="saveStages">
      <h2 class="font-semibold">{{ uiText('employer.ui.company-stages') }}</h2>
      <ul class="space-y-3">
        <li v-for="(stage, index) in stageDraft" :key="index" class="grid gap-2 rounded-lg border border-subtle p-3 lg:layout-stage-fields">
          <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.stage-key') }}</span><input v-model="stage.key" :class="field" pattern="[a-z][a-z0-9-]*" maxlength="40" required></label>
          <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.display-name') }}</span><input v-model="stage.name" :class="field" maxlength="60" required></label>
          <label class="block space-y-1 text-sm">
            <span>{{ uiText('employer.ui.candidate-status') }}</span>
            <select v-model="stage.public_status" :class="field">
              <option :value="null">{{ uiText('employer.ui.keep-previous-status') }}</option>
              <option v-for="status in statuses" :key="status" :value="status">{{ humanize(status) }}</option>
            </select>
          </label>
          <div class="self-end flex flex-wrap gap-1">
            <button type="button" :class="secondaryButton" :disabled="index === 0" @click="reorder(index, -1)">{{ uiText('employer.ui.up') }}</button>
            <button type="button" :class="secondaryButton" :disabled="index === stageDraft.length - 1" @click="reorder(index, 1)">{{ uiText('employer.ui.down') }}</button>
            <button type="button" :class="secondaryButton" :disabled="stageDraft.length <= 2" @click="removeStage(index)">{{ uiText('common.ui.remove') }}</button>
          </div>
        </li>
      </ul>
      <div class="flex flex-wrap gap-2">
        <button type="button" :class="secondaryButton" :disabled="stageDraft.length >= 20" @click="addStage">{{ uiText('employer.ui.add-stage') }}</button>
        <button type="submit" :class="primaryButton" :disabled="saving">{{ uiText('employer.ui.save-stages') }}</button>
      </div>
    </form>

    <label class="mb-4 block max-w-xs space-y-1 text-sm">
      <span>{{ uiText('common.ui.vacancy') }}</span>
      <select v-model="job" :class="field" @change="page = 1">
        <option value="">{{ uiText('employer.ui.all-vacancies') }}</option><option v-for="vacancy in jobs ?? []" :key="vacancy.id" :value="vacancy.id">{{ vacancy.title }}</option>
      </select>
    </label>

    <UiKanbanBoard v-if="data" :columns="data" :movable="meta.can_move_cards === true" :disabled="saving"
      :label="uiText('employer.ui.recruitment-pipeline')" :move-label="uiText('employer.ui.update-stage')"
      :empty-text="uiText('employer.ui.no-applications-found')" @move="move($event.item.id, $event.to)">
      <template #card="{ item }">
        <RouterLink :to="scoped(`/employer/applications/${item.id}`)" class="wrap-anywhere font-semibold text-info underline">{{ item.candidate.name }}</RouterLink>
        <p class="mt-1 wrap-anywhere text-secondary">{{ item.job.title }}</p>
      </template>
    </UiKanbanBoard>
    <WorkspacePagination :page="meta.current_page ?? page" :last-page="meta.last_page" @page="page = $event" />
  </WorkspaceStatus>
</template>

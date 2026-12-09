<script setup>
import { reactive, ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import OperationNotice from '../components/OperationNotice.vue';
import WorkspacePagination from '../components/WorkspacePagination.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { employerApi } from '../api';
import { field, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const statuses = ['pending', 'viewed', 'reviewed', 'interview', 'offer', 'offer_accepted', 'hired', 'rejected', 'closed'];
const page = ref(1);
const job = ref('');
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/pipeline', { filters: () => ({ page: page.value, job_id: job.value || undefined }) });
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, submit } = useOperation();
const stageDraft = reactive([]);
const editing = ref(false);
const dragging = ref(null);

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
        await employerApi.put('/pipeline/stages', { stages: stageDraft }, { params: params.value });
        editing.value = false;
        await load();
    }, 'Pipeline stages saved.');
}

function move(application, stage) {
    if (!application || !stage) return;
    submit(async () => {
        await employerApi.patch(`/applications/${application}/stage`, { stage_key: stage }, { params: params.value });
        await load();
    }, 'Applicant moved.');
}

function drop(stage) {
    move(dragging.value, stage);
    dragging.value = null;
}
</script>

<template>
  <PageHeader title="Recruitment pipeline" description="Move applications between the stages used by your team.">
    <template v-if="meta.can_manage_stages" #actions>
      <button type="button" :class="secondaryButton" @click="editing ? editing = false : editStages()">{{ editing ? 'Close stage editor' : 'Configure stages' }}</button>
    </template>
  </PageHeader>
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
    <form v-if="editing" :class="panel" class="mb-5 space-y-3" @submit.prevent="saveStages">
      <h2 class="font-semibold">Company stages</h2>
      <ul class="space-y-3">
        <li v-for="(stage, index) in stageDraft" :key="index" class="grid gap-2 rounded-lg border border-gray-200 p-3 lg:grid-cols-[1fr_1fr_1fr_auto]">
          <label class="block space-y-1 text-sm"><span>Stage key</span><input v-model="stage.key" :class="field" pattern="[a-z][a-z0-9-]*" maxlength="40" required></label>
          <label class="block space-y-1 text-sm"><span>Display name</span><input v-model="stage.name" :class="field" maxlength="60" required></label>
          <label class="block space-y-1 text-sm">
            <span>Candidate status</span>
            <select v-model="stage.public_status" :class="field">
              <option :value="null">Keep previous status</option>
              <option v-for="status in statuses" :key="status" :value="status">{{ humanize(status) }}</option>
            </select>
          </label>
          <div class="self-end flex flex-wrap gap-1">
            <button type="button" :class="secondaryButton" :disabled="index === 0" @click="reorder(index, -1)">Up</button>
            <button type="button" :class="secondaryButton" :disabled="index === stageDraft.length - 1" @click="reorder(index, 1)">Down</button>
            <button type="button" :class="secondaryButton" :disabled="stageDraft.length <= 2" @click="removeStage(index)">Remove</button>
          </div>
        </li>
      </ul>
      <div class="flex flex-wrap gap-2">
        <button type="button" :class="secondaryButton" :disabled="stageDraft.length >= 20" @click="addStage">Add stage</button>
        <button type="submit" :class="primaryButton" :disabled="saving">Save stages</button>
      </div>
    </form>

    <label class="mb-4 block max-w-xs space-y-1 text-sm">
      <span>Vacancy</span>
      <select v-model="job" :class="field" @change="page = 1">
        <option value="">All vacancies</option><option v-for="vacancy in jobs ?? []" :key="vacancy.id" :value="vacancy.id">{{ vacancy.title }}</option>
      </select>
    </label>

    <div v-if="data" aria-label="Hiring stages" class="flex gap-3 overflow-x-auto rounded-lg pb-4">
      <section v-for="stage in data" :key="stage.key" class="min-h-72 w-60 shrink-0 rounded-xl border border-gray-200 bg-gray-50 p-3"
        @dragover.prevent @drop.prevent="drop(stage.key)">
        <h2 class="mb-3 flex items-center justify-between gap-2 font-semibold text-gray-900">
          {{ stage.name }} <span class="rounded-full bg-white px-2 py-0.5 text-xs text-gray-600">{{ stage.count }}</span>
        </h2>
        <p v-if="!stage.applications.length" class="text-sm text-gray-500">No applicants on this page.</p>
        <ul class="space-y-2">
          <li v-for="application in stage.applications" :key="application.id" class="rounded-lg border border-gray-200 bg-white p-3 text-sm shadow-sm"
            :draggable="meta.can_move_cards && !saving" @dragstart="dragging = application.id" @dragend="dragging = null">
            <RouterLink :to="scoped(`/employer/applications/${application.id}`)" class="font-semibold text-primary-700 hover:underline">{{ application.candidate.name }}</RouterLink>
            <p class="mt-1 text-gray-600">{{ application.job.title }}</p>
            <label v-if="meta.can_move_cards" class="mt-2 block">
              <span class="sr-only">Move {{ application.candidate.name }}</span>
              <select :class="field" value="" :disabled="saving" @change="move(application.id, $event.target.value)">
                <option value="">Move to stage</option>
                <option v-for="target in data.filter((item) => item.key !== stage.key)" :key="target.key" :value="target.key">{{ target.name }}</option>
              </select>
            </label>
          </li>
        </ul>
      </section>
    </div>
    <WorkspacePagination :page="meta.current_page ?? page" :last-page="meta.last_page" @page="page = $event" />
  </WorkspaceStatus>
</template>

<script setup>
import { formatScreeningAnswer } from '@/modules/applications/screening';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import OfferPanel from '../components/OfferPanel.vue';
import OperationNotice from '../components/OperationNotice.vue';
import ScorecardPanel from '../components/ScorecardPanel.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { employerApi } from '../api';
import { endpoint, field, formatDate, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const route = useRoute();
const id = computed(() => route.params.id);
const { data, loading, error, load, params, scoped } = useWorkspaceData(() => `/applications/${id.value}`);
const { data: stages } = useWorkspaceData('/pipeline/stages');
const { data: recruiters } = useWorkspaceData(() => data.value?.job ? '/team/eligible' : null, { filters: () => ({ job_id: data.value?.job.id }) });
const { saving, notice, problem, submit } = useOperation();
const note = ref('');
const stage = ref('');
const assignee = ref(null);
const closingReason = ref('');
const viewed = ref(null);
const selectedStage = computed(() => stages.value?.find((item) => item.key === stage.value));
watch(data, (application) => {
    if (!application) return;
    assignee.value = application.assigned_to;
    stage.value = application.stage_key ?? '';
    if (application.can_manage && application.status === 'pending' && viewed.value !== application.id) {
        viewed.value = application.id;
        submit(() => employerApi.patch(`/applications/${application.id}/viewed`, {}, { params: params.value }));
    }
});

function move() {
    submit(async () => {
        await employerApi.patch(`/applications/${id.value}/stage`, { stage_key: stage.value, closing_reason: closingReason.value || null }, { params: params.value });
        await load();
    }, 'Hiring stage updated.');
}

function assign() {
    submit(async () => {
        await employerApi.patch(`/applications/${id.value}/assignment`, { assigned_to: assignee.value }, { params: params.value });
        await load();
    }, 'Recruiter assignment saved.');
}

function addNote() {
    submit(async () => {
        await employerApi.post(`/applications/${id.value}/notes`, { body: note.value }, { params: params.value });
        note.value = '';
        await load();
    }, 'Internal note added.');
}
</script>

<template>
  <PageHeader :title="data?.candidate.name ?? 'Application details'" :description="data ? `${data.job.title} · ${humanize(data.status)}` : ''">
    <template v-if="data" #actions>
      <RouterLink :to="scoped('/employer/candidates')" :class="secondaryButton">All applicants</RouterLink>
      <a v-if="data.has_resume" :href="endpoint(`/applications/${id}/resume`, params)" :class="secondaryButton">Download submitted CV</a>
      <RouterLink :to="scoped('/employer/calendar', { application_id: id })" :class="primaryButton">Interviews</RouterLink>
    </template>
  </PageHeader>

  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data" class="space-y-5">
      <OperationNotice :notice="notice" :problem="problem" />
      <div class="grid items-start gap-5 xl:grid-cols-2">
        <div class="space-y-5">
          <section :class="panel">
            <h2 class="font-semibold">Application</h2>
            <p class="mt-1 text-sm text-secondary">Received {{ formatDate(data.created_at) }}</p>
            <p v-if="data.cover_letter" class="mt-4 whitespace-pre-line text-sm text-strong">{{ data.cover_letter }}</p>
            <dl v-if="data.answers?.length" class="mt-3 space-y-2 text-sm">
              <div v-for="answer in data.answers" :key="answer.id">
                <dt class="font-semibold">{{ answer.question }}</dt>
                <dd class="whitespace-pre-line text-secondary">{{ formatScreeningAnswer(answer.answer) }}</dd>
              </div>
            </dl>
            <RouterLink :to="scoped(`/employer/candidates/${data.candidate.id}`)" class="mt-4 inline-block text-sm font-semibold text-info">Professional profile</RouterLink>
          </section>

          <section v-if="data.can_manage && data.status !== 'withdrawn'" :class="panel" class="space-y-5">
            <form class="space-y-2" @submit.prevent="move">
              <h2 class="font-semibold">Hiring stage</h2>
              <label class="block space-y-1 text-sm">
                <span>Stage</span>
                <select v-model="stage" required :class="field">
                  <option value="">Select stage</option><option v-for="item in stages ?? []" :key="item.key" :value="item.key">{{ item.name }}</option>
                </select>
              </label>
              <label v-if="['closed', 'rejected'].includes(selectedStage?.public_status)" class="block space-y-1 text-sm">
                <span>Internal closing reason</span><textarea v-model="closingReason" rows="2" maxlength="2000" :class="field" />
              </label>
              <button type="submit" :class="secondaryButton" :disabled="saving || !stage">Update stage</button>
            </form>

            <form class="space-y-2" @submit.prevent="assign">
              <label class="block space-y-1 text-sm font-semibold">
                <span>Responsible recruiter</span>
                <select v-model="assignee" :class="field">
                  <option :value="null">Unassigned</option>
                  <option v-for="recruiter in recruiters ?? []" :key="recruiter.id" :value="recruiter.id">{{ recruiter.name }}</option>
                </select>
              </label>
              <button type="submit" :class="secondaryButton" :disabled="saving">Assign recruiter</button>
            </form>
          </section>

          <section :class="panel">
            <h2 class="font-semibold">Stage history</h2>
            <ul v-if="data.history?.length" class="mt-2 divide-y divide-gray-100">
              <li v-for="step in data.history" :key="step.id" class="py-2 text-sm text-secondary">
                {{ humanize(step.from_stage) }} → {{ humanize(step.to_stage) }}
                <span v-if="step.public_status"> · {{ humanize(step.public_status) }}</span>
                <span class="block text-xs text-muted">{{ formatDate(step.created_at) }}</span>
              </li>
            </ul>
            <p v-else class="mt-2 text-sm text-secondary">No recorded changes.</p>
          </section>
        </div>

        <div class="space-y-5">
          <OfferPanel v-if="data.can_view_offers" :application-id="id" @stage-changed="load" />
          <section v-if="data.can_write_notes || data.notes.length" :class="panel">
            <h2 class="font-semibold">Internal notes</h2>
            <ul v-if="data.notes.length" class="my-3 divide-y divide-gray-100">
              <li v-for="entry in data.notes" :key="entry.id" class="py-2 text-sm">
                <p class="whitespace-pre-line">{{ entry.body }}</p><p class="text-xs text-muted">{{ formatDate(entry.created_at) }}</p>
              </li>
            </ul>
            <form v-if="data.can_write_notes" class="mt-3 space-y-2" @submit.prevent="addNote">
              <label class="block space-y-1 text-sm"><span>New note</span><textarea v-model="note" :class="field" maxlength="6000" rows="3" required /></label>
              <button type="submit" :class="secondaryButton" :disabled="saving">Add note</button>
            </form>
          </section>
          <ScorecardPanel v-if="data.can_score" :application-id="id" />
        </div>
      </div>
    </div>
  </WorkspaceStatus>
</template>

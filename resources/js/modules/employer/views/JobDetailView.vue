<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import RichTextContent from '@/components/ui/RichTextContent.vue';
import StatCard from '@/components/ui/StatCard.vue';
import { useLanguageStore } from '@/stores/language';
import OperationNotice from '../components/OperationNotice.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { employerApi } from '../api';
import { field, formatDate, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const route = useRoute();
const router = useRouter();
const { text: t } = useLanguageStore();
const id = computed(() => route.params.id);
const { data: job, loading, error, load, params, scoped } = useWorkspaceData(() => `/jobs/${id.value}`);
const { data: details, load: loadDetails } = useWorkspaceData(() => `/jobs/${id.value}/recruitment`);
const { data: recruiters } = useWorkspaceData('/team/eligible', { filters: () => ({ job_id: id.value }) });
const { saving, notice, problem, submit } = useOperation();
const form = reactive({ assigned_to: null, priority: 'normal', openings: 1 });
const expiresAt = ref('');
const selectedAction = ref('');

watch(details, (value) => {
    if (value) Object.assign(form, { assigned_to: value.assigned_to, priority: value.priority, openings: value.openings });
});

const actions = computed(() => {
    if (job.value?.lifecycle === 'archived') return ['copy'];
    if (job.value?.lifecycle === 'active') return ['pause', 'extend', 'close', 'archive', 'copy'];
    return ['publish', 'extend', 'archive', 'copy'];
});

function lifecycle() {
    submit(async () => {
        const action = selectedAction.value;
        if (action === 'copy') {
            const result = await employerApi.post(`/job-form/jobs/${id.value}/duplicate`, {}, { params: params.value });
            await router.push(scoped('/employer/jobs/new', { draft_id: result.data.id }));
            return;
        }
        if (action === 'publish') {
            await router.push(scoped(`/employer/jobs/${id.value}/edit`));
            return;
        }
        const values = { action };
        if (action === 'extend') values.expires_at = new Date(expiresAt.value).toISOString();
        await employerApi.post(`/jobs/${id.value}/actions`, values, { params: params.value });
        selectedAction.value = '';
        await load();
    }, 'Vacancy updated.');
}

function saveDetails() {
    submit(async () => {
        await employerApi.patch(`/jobs/${id.value}/recruitment`, form, { params: params.value });
        await loadDetails();
    }, 'Recruitment details saved.');
}
</script>

<template>
  <PageHeader :title="job?.title ?? 'Vacancy details'" :description="job ? `${humanize(job.lifecycle)} · ${job.location ?? 'Location unspecified'}` : ''">
    <template v-if="job" #actions>
      <RouterLink :to="scoped('/employer/jobs')" :class="secondaryButton">All vacancies</RouterLink>
      <RouterLink :to="scoped(`/employer/jobs/${id}/matches`)" :class="secondaryButton">Candidate matches</RouterLink>
      <RouterLink v-if="details?.can_manage" :to="scoped(`/employer/jobs/${id}/edit`)" :class="primaryButton">Edit vacancy</RouterLink>
    </template>
  </PageHeader>
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="job" class="space-y-5">
      <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
        <StatCard label="Views" :value="job.views_count" /><StatCard label="Saved" :value="details?.saves" />
        <StatCard label="Applications" :value="job.applications_count" /><StatCard label="Interviews" :value="details?.interviews" />
        <StatCard label="Offers" :value="details?.offers" /><StatCard label="Hired" :value="details?.hired" />
      </div>
      <OperationNotice :notice="notice" :problem="problem" />
      <div class="grid gap-5 xl:grid-cols-2">
        <section :class="panel" class="space-y-3">
          <h2 class="font-semibold">Vacancy preview</h2>
          <p class="text-sm text-secondary">Published {{ formatDate(job.published_at) }} · Expires {{ formatDate(job.expires_at) }}</p>
          <RichTextContent :value="job.form?.description ?? job.description" class="text-sm text-strong" />
          <div v-if="job.form?.hiring_process_document || job.form?.hiring_process" class="space-y-2">
            <h3 class="text-sm font-semibold">{{ t('editor.hiringProcess') }}</h3>
            <RichTextContent :value="job.form.hiring_process_document ?? job.form.hiring_process" class="text-sm text-strong" />
          </div>
        </section>

        <div class="space-y-5">
          <form v-if="details?.can_manage" :class="panel" class="space-y-3" @submit.prevent="lifecycle">
            <h2 class="font-semibold">Vacancy lifecycle</h2>
            <label class="block space-y-1 text-sm">
              <span>Action</span>
              <select v-model="selectedAction" required :class="field">
                <option value="">Choose an action</option><option v-for="action in actions" :key="action" :value="action">{{ humanize(action) }}</option>
              </select>
            </label>
            <label v-if="selectedAction === 'extend'" class="block space-y-1 text-sm">
              <span>New expiration</span><input v-model="expiresAt" type="datetime-local" required :class="field">
            </label>
            <button type="submit" :class="primaryButton" :disabled="saving || !selectedAction">Apply action</button>
          </form>

          <form v-if="details" :class="panel" class="space-y-3" @submit.prevent="saveDetails">
            <h2 class="font-semibold">Recruitment targets</h2>
            <p v-if="details.remaining !== null" class="text-sm text-secondary">{{ details.remaining }} open positions</p>
            <fieldset :disabled="!details.can_manage" class="grid gap-3 sm:grid-cols-2">
              <label class="block space-y-1 text-sm"><span>Priority</span>
                <select v-model="form.priority" :class="field">
                  <option v-for="priority in ['low', 'normal', 'high', 'urgent']" :key="priority" :value="priority">{{ humanize(priority) }}</option>
                </select>
              </label>
              <label class="block space-y-1 text-sm"><span>Number of openings</span><input v-model.number="form.openings" type="number" min="1" max="10000" :class="field" required></label>
              <label class="block space-y-1 text-sm sm:col-span-2"><span>Responsible recruiter</span>
                <select v-model="form.assigned_to" :class="field">
                  <option :value="null">Unassigned</option><option v-for="recruiter in recruiters ?? []" :key="recruiter.id" :value="recruiter.id">{{ recruiter.name }}</option>
                </select>
              </label>
            </fieldset>
            <button v-if="details.can_manage" type="submit" :class="secondaryButton" :disabled="saving">Save recruitment targets</button>
          </form>
        </div>
      </div>
      <section v-if="job.history?.length" :class="panel">
        <h2 class="font-semibold">Change history</h2>
        <ol class="mt-3 divide-y divide-gray-100 text-sm">
          <li v-for="change in job.history" :key="change.id" class="py-2">
            {{ change.action.replaceAll('.', ' ') }} · {{ formatDate(change.created_at) }}
            <span v-if="change.actor_id" class="text-muted"> · Account #{{ change.actor_id }}</span>
            <details v-if="Object.keys(change.meta?.after ?? {}).length" class="mt-1 text-secondary">
              <summary class="cursor-pointer">Changed fields</summary>
              <dl class="mt-2 space-y-2 pl-3">
                <div v-for="(value, key) in change.meta.after" :key="key">
                  <dt class="font-medium">{{ humanize(key) }}</dt>
                  <dd class="break-words whitespace-pre-wrap text-secondary">Previous {{ change.meta.before?.[key] ?? '—' }} · Updated {{ value ?? '—' }}</dd>
                </div>
              </dl>
            </details>
            <p v-else-if="change.meta?.fields?.length" class="mt-1 text-secondary">{{ change.meta.fields.map(humanize).join(', ') }}</p>
          </li>
        </ol>
      </section>
    </div>
  </WorkspaceStatus>
</template>

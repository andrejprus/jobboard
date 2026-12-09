<script setup>
import { reactive, ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import OperationNotice from '../components/OperationNotice.vue';
import WorkspacePagination from '../components/WorkspacePagination.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { employerApi } from '../api';
import { field, formatDate, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const page = ref(1);
const entryPage = ref(1);
const list = ref(null);
const { data: lists, meta, loading, error, load, params, scoped } = useWorkspaceData('/talent-pool', { filters: () => ({ page: page.value }) });
const { data: entries, meta: entryMeta, loading: entriesLoading, error: entriesError, load: loadEntries } = useWorkspaceData(
    () => list.value ? `/talent-pool/${list.value}` : null, { filters: () => ({ page: entryPage.value }) },
);
const { data: applications } = useWorkspaceData('/applications', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, submit } = useOperation();
const listDraft = reactive({ name: '', category: '' });
const entryDraft = reactive({ application_id: '', tags: '', note: '', retain_until: '', remind_at: '' });

function create() {
    submit(async () => {
        const result = await employerApi.post('/talent-pool', listDraft, { params: params.value });
        Object.assign(listDraft, { name: '', category: '' });
        await load();
        list.value = result.data.id;
        entryPage.value = 1;
    }, 'Candidate list created.');
}

function add() {
    submit(async () => {
        const { application_id, ...entry } = entryDraft;
        entry.tags = entry.tags.split(',').map((tag) => tag.trim()).filter(Boolean);
        entry.remind_at = entry.remind_at ? new Date(entry.remind_at).toISOString() : null;
        await employerApi.put(`/talent-pool/${list.value}/applications/${application_id}`, entry, { params: params.value });
        Object.assign(entryDraft, { application_id: '', tags: '', note: '', retain_until: '', remind_at: '' });
        await loadEntries();
    }, 'Candidate saved to this list.');
}

function remove(application) {
    submit(async () => {
        await employerApi.delete(`/talent-pool/${list.value}/applications/${application}`, { params: params.value });
        await loadEntries();
    }, 'Candidate removed from the list.');
}
</script>

<template>
  <PageHeader title="Talent pool" description="Organize eligible applicants for future recruitment and set a retention date." />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
    <div v-if="lists" class="grid items-start gap-5 lg:grid-cols-[17rem_1fr]">
      <section :class="panel" class="space-y-5">
        <h2 class="font-semibold">Candidate lists</h2>
        <ul class="space-y-1">
          <li v-for="item in lists" :key="item.id">
            <button type="button" class="w-full rounded-md px-2.5 py-2 text-left text-sm hover:bg-gray-50"
              :class="list === item.id ? 'bg-primary-50 font-semibold text-primary-800' : 'text-gray-700'" :aria-pressed="list === item.id"
              @click="list = item.id; entryPage = 1">
              {{ item.name }} <span v-if="item.category" class="block text-xs text-gray-500">{{ item.category }}</span>
            </button>
          </li>
        </ul>
        <WorkspacePagination :page="meta.current_page ?? page" :last-page="meta.last_page" @page="page = $event" />
        <form class="space-y-2 border-t border-gray-100 pt-4" @submit.prevent="create">
          <h3 class="text-sm font-semibold">Create a list</h3>
          <label class="block space-y-1 text-sm"><span>Name</span><input v-model="listDraft.name" required maxlength="150" :class="field"></label>
          <label class="block space-y-1 text-sm"><span>Professional category</span><input v-model="listDraft.category" maxlength="150" :class="field"></label>
          <button type="submit" :class="primaryButton" :disabled="saving">Create list</button>
        </form>
      </section>

      <div v-if="list" class="space-y-5">
        <WorkspaceStatus :loading="entriesLoading" :error="entriesError" @retry="loadEntries">
          <section :class="panel">
            <h2 class="font-semibold">{{ lists.find((item) => item.id === list)?.name ?? 'Selected list' }}</h2>
            <p v-if="!entries?.length" class="mt-2 text-sm text-gray-600">No eligible candidates saved.</p>
            <ul v-else class="mt-2 divide-y divide-gray-100">
              <li v-for="entry in entries" :key="entry.id" class="flex flex-wrap justify-between gap-3 py-3 text-sm">
                <div>
                  <RouterLink :to="scoped(`/employer/applications/${entry.application_id}`)" class="font-semibold text-primary-700 hover:underline">{{ entry.candidate_name }}</RouterLink>
                  <p v-if="entry.tags.length" class="text-gray-600">{{ entry.tags.join(' · ') }}</p>
                  <p v-if="entry.note" class="whitespace-pre-line text-gray-700">{{ entry.note }}</p>
                  <p class="mt-1 text-xs text-gray-500">Basis: submitted application · Retain through {{ formatDate(entry.retain_until) }}</p>
                  <p v-if="entry.remind_at" class="mt-1 text-xs text-gray-500">Reminder {{ formatDate(entry.remind_at) }}</p>
                </div>
                <button type="button" :class="secondaryButton" :disabled="saving" @click="remove(entry.application_id)">Remove</button>
              </li>
            </ul>
            <WorkspacePagination :page="entryMeta.current_page ?? entryPage" :last-page="entryMeta.last_page" @page="entryPage = $event" />
          </section>
        </WorkspaceStatus>

        <form :class="panel" class="space-y-3" @submit.prevent="add">
          <h2 class="font-semibold">Save an applicant</h2>
          <label class="block space-y-1 text-sm"><span>Application</span>
            <select v-model="entryDraft.application_id" required :class="field">
              <option value="">Choose an application</option>
              <option v-for="item in applications ?? []" :key="item.id" :value="item.id">{{ item.candidate.name }} · {{ item.job.title }}</option>
            </select>
          </label>
          <label class="block space-y-1 text-sm"><span>Tags (comma separated)</span><input v-model="entryDraft.tags" maxlength="500" :class="field"></label>
          <label class="block space-y-1 text-sm"><span>Recruitment note</span><textarea v-model="entryDraft.note" rows="2" maxlength="4000" :class="field" /></label>
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="block space-y-1 text-sm"><span>Retain through</span><input v-model="entryDraft.retain_until" type="date" required :class="field"></label>
            <label class="block space-y-1 text-sm"><span>Reminder</span><input v-model="entryDraft.remind_at" type="datetime-local" :class="field"></label>
          </div>
          <button type="submit" :class="primaryButton" :disabled="saving">Save applicant</button>
        </form>
      </div>
      <StateBlock v-else title="Select a list" message="Choose a candidate list or create a new one." />
    </div>
  </WorkspaceStatus>
</template>

<script setup>
import { reactive, ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import OperationNotice from '../components/OperationNotice.vue';
import WorkspacePagination from '../components/WorkspacePagination.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { employerApi } from '../api';
import { field, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const page = ref(1);
const { data, meta, response, loading, error, load, params } = useWorkspaceData('/team', { filters: () => ({ page: page.value }) });
const { data: jobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, submit } = useOperation();
const editing = ref(null);
const form = reactive({ email: '', role: 'recruiter', position: '', job_ids: [], permissions: [], active: true });

function edit(member) {
    editing.value = member?.id ?? null;
    Object.assign(form, member
        ? { email: member.user.email, role: member.role, position: member.position, job_ids: member.jobs.map((job) => job.id), permissions: [...member.permissions], active: member.active }
        : { email: '', role: 'recruiter', position: '', job_ids: [], permissions: [], active: true });
}

function save() {
    submit(async () => {
        const { email, ...values } = form;
        if (editing.value) await employerApi.patch(`/team/${editing.value}`, values, { params: params.value });
        else await employerApi.post('/team', { ...values, email }, { params: params.value });
        edit(null);
        await load();
    }, 'Team membership saved.');
}
</script>

<template>
  <PageHeader title="Hiring team" description="Assign vacancies and manage members’ access to this company." />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data" class="grid items-start gap-5 xl:grid-cols-[1.4fr_1fr]">
      <section :class="panel" aria-labelledby="team-members">
        <h2 id="team-members" class="mb-3 font-semibold">Members</h2>
        <p v-if="response.owner" class="mb-2 rounded-lg bg-gray-50 px-3 py-2 text-sm"><strong>{{ response.owner.user.name }}</strong> · Company owner</p>
        <ul class="divide-y divide-gray-100">
          <li v-for="member in data" :key="member.id" class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
            <div>
              <p class="font-semibold">{{ member.user.name }} <span v-if="!member.active" class="ml-1 font-normal text-gray-600">(Inactive)</span></p>
              <p class="text-gray-600">{{ humanize(member.role) }}{{ member.position ? ` · ${member.position}` : '' }}</p>
              <p v-if="member.jobs.length" class="text-gray-500">{{ member.jobs.map((job) => job.title).join(', ') }}</p>
            </div>
            <button type="button" :class="secondaryButton" @click="edit(member)">Edit access</button>
          </li>
        </ul>
        <WorkspacePagination :page="meta.current_page ?? page" :last-page="meta.last_page" @page="page = $event" />
      </section>

      <form :class="panel" class="space-y-4" @submit.prevent="save">
        <h2 class="font-semibold">{{ editing ? 'Edit membership' : 'Add team member' }}</h2>
        <label class="block space-y-1 text-sm"><span>Employer email</span><input v-model="form.email" type="email" required :disabled="Boolean(editing)" :class="field"></label>
        <label class="block space-y-1 text-sm">
          <span>Role</span>
          <select v-model="form.role" :class="field" required>
            <option v-for="role in response.roles" :key="role" :value="role">{{ humanize(role) }}</option>
          </select>
        </label>
        <label class="block space-y-1 text-sm"><span>Position</span><input v-model="form.position" type="text" maxlength="150" :class="field"></label>
        <label class="block space-y-1 text-sm">
          <span>Assigned vacancies</span>
          <select v-model="form.job_ids" multiple :class="field" size="4">
            <option v-for="job in jobs ?? []" :key="job.id" :value="job.id">{{ job.title }}</option>
            <option v-for="job in (data.find((item) => item.id === editing)?.jobs ?? []).filter((item) => !jobs?.some((job) => job.id === item.id))" :key="job.id" :value="job.id">{{ job.title }}</option>
          </select>
        </label>
        <label class="block space-y-1 text-sm">
          <span>Additional permissions</span>
          <select v-model="form.permissions" multiple :class="field" size="4">
            <option v-for="permission in response.permissions" :key="permission" :value="permission">{{ permission.replace('.', ' · ') }}</option>
          </select>
        </label>
        <label class="flex items-center gap-2 text-sm"><input v-model="form.active" type="checkbox"> Active membership</label>
        <OperationNotice :notice="notice" :problem="problem" />
        <div class="flex gap-2">
          <button type="submit" :class="primaryButton" :disabled="saving">Save membership</button>
          <button v-if="editing" type="button" :class="secondaryButton" @click="edit(null)">Cancel</button>
        </div>
      </form>
    </div>
  </WorkspaceStatus>
</template>

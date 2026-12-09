<script setup>
import { computed, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import WorkspacePagination from '../components/WorkspacePagination.vue';
import OperationNotice from '../components/OperationNotice.vue';
import { employerApi } from '../api';
import { field, formatDate, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const route = useRoute();
const auth = useAuthStore();
const language = useLanguageStore();
const page = ref(1);
const mine = ref(false);
const from = ref('');
const to = ref('');
const dates = ref({});
const { data, meta, loading, error, load, params, scoped } = useWorkspaceData('/interviews', {
    filters: () => ({ page: page.value, organizer_id: mine.value ? auth.user?.id : null, ...dates.value }),
});
const { data: applicants } = useWorkspaceData('/applications', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, submit } = useOperation();
const editing = ref(null);
const form = reactive({
    application_id: route.query.application_id ? Number(route.query.application_id) : '',
    starts_at: '', ends_at: '', format: 'remote', location: '', contact: '', instructions: '',
});
const targetApplication = computed(() => Number(route.query.application_id) || null);

function localInput(date) {
    const value = new Date(date);
    return new Date(value.getTime() - value.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

function edit(row) {
    editing.value = row?.id ?? null;
    const start = row?.proposed_at || row?.starts_at;
    const duration = row ? (new Date(row.ends_at) - new Date(row.starts_at)) : 0;
    Object.assign(form, {
        application_id: row?.application_id ?? targetApplication.value ?? '',
        starts_at: start ? localInput(start) : '',
        ends_at: start ? localInput(new Date(new Date(start).getTime() + duration)) : '',
        format: row?.format ?? 'remote',
        location: row?.location ?? '',
        contact: row?.contact ?? '',
        instructions: row?.instructions ?? '',
    });
}

function updateDates() {
    page.value = 1;
    dates.value = { from: from.value || undefined, to: to.value || undefined };
}

function save() {
    submit(async () => {
        const { application_id, ...values } = form;
        values.starts_at = new Date(values.starts_at).toISOString();
        values.ends_at = new Date(values.ends_at).toISOString();
        if (editing.value) await employerApi.patch(`/interviews/${editing.value}`, values, { params: params.value });
        else await employerApi.post('/interviews', { ...values, application_id }, { params: params.value });
        edit(null);
        await load();
    }, editing.value ? 'Interview updated.' : 'Interview invitation created.');
}

function updateStatus(row, status) {
    submit(async () => {
        await employerApi.patch(`/interviews/${row.id}`, { status }, { params: params.value });
        if (editing.value === row.id) edit(null);
        await load();
    }, status === 'completed' ? 'Interview marked completed.' : 'Interview cancelled.');
}
</script>

<template>
  <PageHeader title="Interview calendar" description="Schedule interviews and respond to candidate availability." />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <OperationNotice class="mb-4" :notice="notice" :problem="problem" />
    <div v-if="data" class="grid items-start gap-5 xl:grid-cols-[1.4fr_1fr]">
      <section :class="panel" aria-labelledby="scheduled-interviews">
        <h2 id="scheduled-interviews" class="font-semibold">Scheduled interviews</h2>
        <form class="my-4 flex flex-wrap items-end gap-3" @submit.prevent="updateDates">
          <label class="block space-y-1 text-sm"><span>From</span><input v-model="from" type="date" :class="field"></label>
          <label class="block space-y-1 text-sm"><span>Through</span><input v-model="to" type="date" :class="field"></label>
          <button type="submit" :class="secondaryButton">Apply dates</button>
          <label class="flex items-center gap-2 self-center text-sm"><input v-model="mine" type="checkbox" @change="page = 1"> My calendar</label>
        </form>

        <StateBlock v-if="!data.length" title="No interviews for these filters" />
        <ul v-else class="divide-y divide-gray-100">
          <li v-for="row in data" :key="row.id" class="space-y-2 py-4 text-sm">
            <div class="flex items-start justify-between gap-3">
              <p class="font-semibold">{{ row.job.title }}</p>
              <span class="rounded-full bg-surface-muted px-2 py-1 text-xs">{{ humanize(row.status) }}</span>
            </div>
            <p class="text-secondary"><time :datetime="row.starts_at">{{ formatDate(row.starts_at) }}</time> – <time :datetime="row.ends_at">{{ formatDate(row.ends_at) }}</time></p>
            <p v-if="row.proposed_at" class="font-medium text-info">{{ language.text('interviews.proposedTime') }} <time :datetime="row.proposed_at">{{ formatDate(row.proposed_at) }}</time></p>
            <p class="text-secondary">{{ humanize(row.format) }}<span v-if="row.location"> · {{ row.location }}</span></p>
            <div class="flex flex-wrap gap-2">
              <RouterLink :to="scoped(`/employer/applications/${row.application_id}`)" :class="secondaryButton">Application</RouterLink>
              <template v-if="meta.can_manage && !['cancelled', 'completed'].includes(row.status)">
                <button type="button" :class="secondaryButton" @click="edit(row)">{{ row.proposed_at ? 'Use proposed time' : 'Reschedule' }}</button>
                <button v-if="new Date(row.starts_at) <= new Date()" type="button" :class="secondaryButton" :disabled="saving" @click="updateStatus(row, 'completed')">Mark completed</button>
                <button type="button" :class="secondaryButton" :disabled="saving" @click="updateStatus(row, 'cancelled')">Cancel interview</button>
              </template>
            </div>
          </li>
        </ul>
        <WorkspacePagination :page="meta.current_page ?? page" :last-page="meta.last_page" @page="page = $event" />
      </section>

      <form v-if="meta.can_manage" :class="panel" class="space-y-3" @submit.prevent="save">
        <h2 class="font-semibold">{{ editing ? 'Reschedule interview' : 'Invite to interview' }}</h2>
        <label class="block space-y-1 text-sm">
          <span>Application</span>
          <select v-model="form.application_id" required :disabled="Boolean(editing)" :class="field">
            <option value="">Choose an application</option>
            <option v-if="form.application_id && !applicants?.some((item) => item.id === form.application_id)" :value="form.application_id">Application #{{ form.application_id }}</option>
            <option v-for="item in applicants ?? []" :key="item.id" :value="item.id">{{ item.candidate.name }} · {{ item.job.title }}</option>
          </select>
        </label>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block space-y-1 text-sm"><span>{{ language.text('interviews.start') }}</span><input v-model="form.starts_at" type="datetime-local" required :class="field"></label>
          <label class="block space-y-1 text-sm"><span>{{ language.text('interviews.end') }}</span><input v-model="form.ends_at" type="datetime-local" required :class="field"></label>
        </div>
        <label class="block space-y-1 text-sm">
          <span>Format</span>
          <select v-model="form.format" :class="field">
            <option value="remote">Remote</option><option value="onsite">On-site</option><option value="phone">Phone</option>
          </select>
        </label>
        <label class="block space-y-1 text-sm"><span>Address or meeting URL</span><input v-model="form.location" :type="form.format === 'remote' ? 'url' : 'text'" maxlength="500" :class="field"></label>
        <label class="block space-y-1 text-sm"><span>Candidate contact person</span><input v-model="form.contact" maxlength="255" :class="field"></label>
        <label class="block space-y-1 text-sm"><span>Preparation instructions</span><textarea v-model="form.instructions" rows="3" maxlength="4000" :class="field" /></label>
        <div class="flex gap-2">
          <button type="submit" :class="primaryButton" :disabled="saving">{{ editing ? 'Send new time' : 'Send invitation' }}</button>
          <button v-if="editing" type="button" :class="secondaryButton" @click="edit(null)">Discard</button>
        </div>
      </form>
    </div>
  </WorkspaceStatus>
</template>

<script setup>
import { ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import CandidatePagination from '../components/CandidatePagination.vue';
import candidateApi from '../api';
import { button, card, day, input, link, primary, statusLabel, useCandidateResource, useMutation } from '../career';
import { contacts } from '../profileFields';

const form = ref({});
const hidden = ref([]);
const search = ref('');
const results = ref([]);
const hasSearched = ref(false);
const confirmDeletion = ref(false);
const audiences = {
    employers: 'Employers signed into JobBoard',
    public: 'Public profile',
    verified: 'Verified employers only',
    applied: 'Companies I applied to',
    private: 'Private profile',
};
const settings = useCandidateResource(async () => {
    const response = await candidateApi.get('/privacy');
    form.value = response.data;
    if (form.value.hidden_company_ids.length) {
        const companies = await candidateApi.get('/companies', { params: { ids: form.value.hidden_company_ids } });
        hidden.value = companies.data;
    }
    return response;
});
const requests = useCandidateResource((page) => candidateApi.get('/privacy/requests', { params: { page } }));
const changes = useMutation();
const searches = useMutation();
const dataRequest = useMutation();

async function lookup() {
    await searches.mutate(async () => {
        results.value = (await candidateApi.get('/companies', { params: { search: search.value } })).data;
        hasSearched.value = true;
    });
}

function block(company) {
    if (!form.value.hidden_company_ids.includes(company.id)) {
        hidden.value.push(company);
        form.value.hidden_company_ids.push(company.id);
    }
}

function unblock(company) {
    hidden.value = hidden.value.filter((entry) => entry.id !== company.id);
    form.value.hidden_company_ids = form.value.hidden_company_ids.filter((id) => id !== company.id);
}

async function save() {
    await changes.mutate(async () => {
        form.value = (await candidateApi.patch('/privacy', form.value)).data;
    }, 'Privacy preferences saved.');
}

async function request(kind) {
    const ok = await dataRequest.mutate(async () => {
        await candidateApi.post('/privacy/requests', { kind });
        await requests.refresh();
    }, kind === 'export' ? 'Export requested.' : 'Account deletion requested.');
    if (ok) confirmDeletion.value = false;
}
</script>

<template>
    <PageHeader title="Privacy" description="Choose which companies can find you and which details they can see." />
    <StateBlock v-if="settings.busy.value" state="loading" />
    <StateBlock v-else-if="settings.error.value" state="error" :message="settings.error.value" action-label="Try again" @action="settings.refresh()" />
    <section v-else :class="card" class="mb-5">
        <form class="space-y-4" @submit.prevent="save">
            <label class="block text-sm font-medium text-slate-900">Profile audience
                <select v-model="form.profile_audience" :class="input">
                    <option v-for="(label, value) in audiences" :key="value" :value="value">{{ label }}</option>
                </select>
            </label>
            <fieldset class="space-y-2">
                <legend class="mb-2 font-semibold text-slate-900">Information visible to eligible employers</legend>
                <label class="block text-sm"><input v-model="form.show_contact_to_employers" type="checkbox" class="mr-2 rounded border-slate-300">Email address</label>
                <label v-for="contact in contacts" :key="contact.key" class="block text-sm">
                    <input v-model="form.visible_contacts" type="checkbox" :value="contact.key" class="mr-2 rounded border-slate-300">{{ contact.label }}
                </label>
                <label class="block text-sm"><input v-model="form.show_work_history" type="checkbox" class="mr-2 rounded border-slate-300">Work history</label>
            </fieldset>
            <label class="block text-sm"><input v-model="form.recommendations_enabled" type="checkbox" class="mr-2 rounded border-slate-300">Recommend vacancies based on my skills and preferences</label>
            <p class="text-sm text-slate-600">Set visibility for each document in <RouterLink to="/candidate/resumes" :class="link">My resumes</RouterLink>.</p>
            <div class="space-y-2">
                <h2 class="font-semibold text-slate-900">Hidden from these companies</h2>
                <p v-if="!hidden.length" class="text-sm text-slate-600">No companies selected.</p>
                <ul v-else class="flex flex-wrap gap-2">
                    <li v-for="company in hidden" :key="company.id">
                        <button type="button" :class="button" @click="unblock(company)">{{ company.name }} <span class="ml-1" aria-hidden="true">×</span><span class="sr-only"> Remove from hidden companies</span></button>
                    </li>
                </ul>
                <label class="block text-sm font-medium text-slate-800">Find a company
                    <input v-model="search" type="search" maxlength="150" :class="input" placeholder="Company name" @keydown.enter.prevent="lookup">
                </label>
                <button type="button" :class="button" :disabled="searches.saving.value || !search.trim()" @click="lookup">Search companies</button>
                <p v-if="searches.issue.value" role="alert" class="text-sm text-red-700">{{ searches.issue.value }}</p>
                <p v-if="hasSearched && !results.length" class="text-sm text-slate-600">No matching companies.</p>
                <ul v-if="results.length" class="flex flex-wrap gap-2">
                    <li v-for="company in results" :key="company.id">
                        <button type="button" :class="button" :disabled="form.hidden_company_ids.includes(company.id)" @click="block(company)">Hide from {{ company.name }}</button>
                    </li>
                </ul>
            </div>
            <p v-if="changes.issue.value" role="alert" class="text-sm text-red-700">{{ changes.issue.value }}</p>
            <p v-if="changes.notice.value" role="status" class="text-sm text-emerald-700">{{ changes.notice.value }}</p>
            <button :class="primary" :disabled="changes.saving.value">Save privacy settings</button>
        </form>
    </section>

    <section :class="card" class="space-y-4">
        <h2 class="font-semibold text-slate-900">Personal data requests</h2>
        <div class="flex flex-wrap gap-2">
            <button type="button" :class="button" :disabled="dataRequest.saving.value" @click="request('export')">Request data export</button>
            <button type="button" :class="button" :disabled="dataRequest.saving.value" @click="confirmDeletion = true">Request account deletion</button>
        </div>
        <div v-if="confirmDeletion" class="space-y-2 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
            <p>Send a request to have your account deletion reviewed?</p>
            <button type="button" :class="primary" :disabled="dataRequest.saving.value" @click="request('deletion')">Confirm request</button>
            <button type="button" :class="button" class="ml-2" @click="confirmDeletion = false">Cancel</button>
        </div>
        <p v-if="dataRequest.issue.value" role="alert" class="text-sm text-red-700">{{ dataRequest.issue.value }}</p>
        <p v-if="dataRequest.notice.value" role="status" class="text-sm text-emerald-700">{{ dataRequest.notice.value }}</p>
        <StateBlock v-if="requests.busy.value" state="loading" />
        <StateBlock v-else-if="requests.error.value" state="error" :message="requests.error.value" action-label="Try again" @action="requests.refresh()" />
        <p v-else-if="!requests.data.value?.length" class="text-sm text-slate-600">You haven’t submitted any requests.</p>
        <ul v-else class="divide-y divide-slate-200">
            <li v-for="entry in requests.data.value" :key="entry.id" class="py-2 text-sm text-slate-700">
                <span class="font-medium">{{ entry.kind === 'export' ? 'Data export' : 'Account deletion' }}</span>
                · {{ statusLabel(entry.status) }} · {{ day(entry.created_at) }}
                <p v-if="entry.resolution_note" class="mt-1">{{ entry.resolution_note }}</p>
                <a v-if="entry.kind === 'export' && entry.status === 'approved'" :href="`/api/v1/candidate/privacy/requests/${entry.id}/export`" :class="link" class="mt-1 block">Download approved export</a>
            </li>
        </ul>
        <CandidatePagination :meta="requests.meta.value" :busy="requests.busy.value" @page="requests.refresh" />
    </section>
</template>

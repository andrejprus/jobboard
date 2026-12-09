<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import CandidateFields from '../components/CandidateFields.vue';
import candidateApi from '../api';
import { button, card, day, input, link, primary, useCandidateResource, useMutation } from '../career';
import { fieldPayload } from '../profileFields';

const router = useRouter();
const auth = useAuthStore();
const { data, busy, error, refresh } = useCandidateResource(() => candidateApi.get('/resumes'));
const { saving, issue, notice, mutate } = useMutation();
const editor = ref(null);
const mode = ref('upload');
const details = ref({});
const builder = ref({});
const toDelete = ref(null);
const sharing = ref(null);
const companies = ref([]);
const shareSearch = ref('');
const selectedCompany = ref(null);
const selectedVersion = ref('');
const shareLink = ref(null);
const visibilityLabels = {
    private: 'Private in my resume library',
    applications: 'For job applications',
    shared: 'Share with selected companies',
};
const metadataFields = [
    { key: 'title', label: 'Resume title', type: 'text', required: true, maxlength: 120 },
    { key: 'language', label: 'Language code', type: 'text', required: true, maxlength: 16 },
    { key: 'visibility', label: 'Visibility', type: 'select', required: true, options: [
        ...['private', 'shared'].map((value) => ({ value, label: visibilityLabels[value] })),
    ] },
];
const uploadFields = [
    { key: 'file', label: 'Resume file (PDF, DOC, or DOCX, up to 5 MB)', type: 'file', required: true, accept: '.pdf,.doc,.docx' },
];
const builderFields = [
    { key: 'name', label: 'Full name', required: true, maxlength: 150 },
    { key: 'headline', label: 'Professional title', maxlength: 150 },
    { key: 'contacts', label: 'Contact information to include', type: 'textarea', maxlength: 2000 },
    { key: 'summary', label: 'Professional summary', type: 'textarea', maxlength: 4000 },
    { key: 'experience', label: 'Experience and achievements', type: 'textarea', maxlength: 10000 },
    { key: 'education', label: 'Education and certificates', type: 'textarea', maxlength: 6000 },
    { key: 'skills', label: 'Skills', type: 'textarea', maxlength: 4000 },
];
const templateField = [
    { key: 'template', label: 'Layout template', type: 'select', required: true, options: [
        { value: 'classic', label: 'Classic' }, { value: 'modern', label: 'Modern' },
    ] },
];
const editingTitle = computed(() => ({
    create: 'Add a resume',
    metadata: 'Edit resume details',
    version: 'Create a new version',
})[editor.value?.type]);

function edit(type, resume = null) {
    editor.value = { type, resume };
    issue.value = '';
    notice.value = '';
    builder.value = { ...resume?.versions?.[0]?.content };
    mode.value = builder.value.name ? 'build' : 'upload';
    details.value = {
        title: resume?.title ?? '',
        language: resume?.language ?? 'en',
        visibility: resume?.visibility === 'shared' ? 'shared' : 'private',
        template: resume?.versions?.[0]?.template ?? 'classic',
    };
}

async function save() {
    const done = await mutate(async () => {
        const { type, resume } = editor.value;
        const metadata = fieldPayload(details.value, metadataFields);
        if (type === 'metadata') {
            await candidateApi.patch(`/resumes/${resume.id}`, metadata);
        } else {
            const url = type === 'create' ? '/resumes' : `/resumes/${resume.id}/versions`;
            if (mode.value === 'build') {
                const content = fieldPayload(builder.value, builderFields);
                await candidateApi.post(url, {
                    ...(type === 'create' ? metadata : {}), content, template: details.value.template,
                });
            } else {
                const payload = new FormData();
                if (type === 'create') {
                    for (const [key, value] of Object.entries(metadata)) payload.set(key, value);
                }
                payload.set('file', details.value.file);
                await candidateApi.post(url, payload);
            }
        }
        await refresh();
    }, 'Resume saved.');
    if (done) editor.value = null;
}

async function run(action, message) {
    await mutate(async () => {
        await action();
        await refresh();
    }, message);
}

async function remove(resume) {
    await run(() => candidateApi.delete(`/resumes/${resume.id}`), 'Resume removed from your library.');
    if (!issue.value) toDelete.value = null;
}

function beginSharing(resume) {
    sharing.value = resume.id;
    shareLink.value = null;
    selectedVersion.value = resume.versions[0]?.id ?? '';
    selectedCompany.value = null;
    shareSearch.value = '';
    companies.value = [];
}

async function findCompanies() {
    await mutate(async () => {
        companies.value = (await candidateApi.get('/companies', { params: { search: shareSearch.value } })).data;
        selectedCompany.value = null;
    });
}

async function grant(resume) {
    await run(() => candidateApi.post(`/resumes/${resume.id}/grants`, {
        company_id: selectedCompany.value, version_id: selectedVersion.value,
    }), 'Company access granted.');
}

function showEmployerLink(record) {
    const path = router.resolve({
        name: 'employer.candidate-detail',
        params: { id: auth.user.id },
        query: { company_id: record.company.id },
    }).href;
    shareLink.value = { id: record.id, url: new URL(path, window.location.origin).href };
}

async function revoke(resume, record) {
    await run(() => candidateApi.delete(`/resumes/${resume.id}/grants/${record.id}`), 'Company access revoked.');
}

const size = (bytes) => new Intl.NumberFormat(undefined, { style: 'unit', unit: 'kilobyte', maximumFractionDigits: 1 }).format(bytes / 1024);
</script>

<template>
    <PageHeader title="My resumes" description="Keep separate resumes for different roles and languages. A submitted application retains the version you sent.">
        <template #actions><button type="button" :class="primary" :disabled="saving" @click="edit('create')">Add resume</button></template>
    </PageHeader>
    <p v-if="notice" role="status" class="mb-3 text-sm text-emerald-700">{{ notice }}</p>
    <p v-if="issue && !editor" role="alert" class="mb-3 text-sm text-red-700">{{ issue }}</p>
    <form v-if="editor" :class="card" class="mb-5 space-y-4" @submit.prevent="save">
        <h2 class="font-semibold text-slate-900">{{ editingTitle }}</h2>
        <CandidateFields v-if="editor.type !== 'version'" v-model="details" :fields="metadataFields" />
        <template v-if="editor.type !== 'metadata'">
            <div class="flex flex-wrap gap-2">
                <button type="button" :class="mode === 'upload' ? primary : button" :aria-pressed="mode === 'upload'" @click="mode = 'upload'">Upload a file</button>
                <button type="button" :class="mode === 'build' ? primary : button" :aria-pressed="mode === 'build'" @click="mode = 'build'">Build a resume</button>
            </div>
            <CandidateFields v-if="mode === 'upload'" v-model="details" :fields="uploadFields" />
            <template v-else>
                <CandidateFields v-model="details" :fields="templateField" />
                <CandidateFields v-model="builder" :fields="builderFields" />
            </template>
        </template>
        <p v-if="issue" role="alert" class="text-sm text-red-700">{{ issue }}</p>
        <div class="flex flex-wrap gap-2">
            <button :class="primary" :disabled="saving">Save resume</button>
            <button type="button" :class="button" :disabled="saving" @click="editor = null">Cancel</button>
        </div>
    </form>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" title="No resumes yet" message="Upload an existing document or create one with the resume builder." />
    <ul v-else class="grid gap-4 lg:grid-cols-2">
        <li v-for="resume in data" :key="resume.id" :class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-slate-900">{{ resume.title }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ resume.language.toUpperCase() }} · {{ visibilityLabels[resume.visibility] }} · Updated {{ day(resume.updated_at) }}</p>
                </div>
                <span v-if="resume.is_primary" class="rounded-full bg-primary-50 px-3 py-1 text-xs font-semibold text-primary-800">Primary resume</span>
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" :class="button" :disabled="saving" @click="edit('metadata', resume)">Edit details</button>
                <button type="button" :class="button" :disabled="saving" @click="edit('version', resume)">New version</button>
                <button v-if="!resume.is_primary" type="button" :class="button" :disabled="saving"
                    @click="run(() => candidateApi.patch(`/resumes/${resume.id}`, { is_primary: true }), 'Primary resume updated.')">Make primary</button>
                <button type="button" :class="button" :disabled="saving" @click="run(() => candidateApi.post(`/resumes/${resume.id}/copy`, {}), 'Resume copied.')">Copy</button>
                <button v-if="resume.visibility === 'shared'" type="button" :class="button" :disabled="saving" @click="beginSharing(resume)">Manage sharing</button>
                <button type="button" :class="button" :disabled="saving" @click="toDelete = resume.id">Remove</button>
            </div>
            <div v-if="toDelete === resume.id" class="mt-3 space-y-2 rounded-md bg-amber-50 p-3 text-sm">
                <p>Remove this resume from your library?</p>
                <button type="button" :class="primary" :disabled="saving" @click="remove(resume)">Confirm removal</button>
                <button type="button" :class="button" class="ml-2" @click="toDelete = null">Cancel</button>
            </div>
            <section v-if="sharing === resume.id && resume.visibility === 'shared'" class="mt-4 space-y-3 rounded-md border border-slate-200 p-3 text-sm" aria-label="Company resume sharing">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold">Company access</h3>
                    <button type="button" :class="button" @click="sharing = null">Close</button>
                </div>
                <p class="text-slate-600">Choose a company and the exact version its authorized recruiters may download.</p>
                <ul v-if="resume.grants?.length" class="divide-y divide-slate-200">
                    <li v-for="record in resume.grants" :key="record.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ record.company.name }} · Version {{ resume.versions.find((entry) => entry.id === record.version_id)?.version }}</span>
                        <div class="flex gap-2">
                            <button type="button" :class="button" @click="showEmployerLink(record)">Show employer link</button>
                            <button type="button" :class="button" :disabled="saving" @click="revoke(resume, record)">Revoke</button>
                        </div>
                        <label v-if="shareLink?.id === record.id" class="basis-full font-medium">Share this link with {{ record.company.name }}
                            <input type="text" :class="input" :value="shareLink.url" readonly @focus="$event.target.select()">
                        </label>
                    </li>
                </ul>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="findCompanies">
                    <label class="min-w-40 flex-1 font-medium">Company name<input v-model="shareSearch" type="search" :class="input" required maxlength="150"></label>
                    <button :class="button" :disabled="saving">Find companies</button>
                </form>
                <form v-if="companies.length" class="grid items-end gap-2 sm:grid-cols-2" @submit.prevent="grant(resume)">
                    <label class="font-medium">Company
                        <select v-model="selectedCompany" :class="input" required>
                            <option :value="null" disabled>Choose a company</option>
                            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
                        </select>
                    </label>
                    <label class="font-medium">Version
                        <select v-model="selectedVersion" :class="input" required>
                            <option v-for="version in resume.versions" :key="version.id" :value="version.id">Version {{ version.version }}</option>
                        </select>
                    </label>
                    <button :class="primary" :disabled="saving">Grant access</button>
                </form>
            </section>
            <details class="mt-4 rounded-md bg-slate-50 p-3 text-sm" open>
                <summary class="cursor-pointer font-medium text-slate-800">Version history</summary>
                <ol class="mt-2 divide-y divide-slate-200">
                    <li v-for="version in resume.versions" :key="version.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <div>
                            <span class="font-medium">Version {{ version.version }}</span>
                            <p class="text-slate-600">{{ version.format.toUpperCase() }} · {{ size(version.size_bytes) }} · {{ day(version.created_at) }}</p>
                            <details v-if="version.downloads" class="text-slate-600">
                                <summary class="cursor-pointer">{{ version.downloads }} authorized employer downloads</summary>
                                <ul class="my-1 space-y-1">
                                    <li v-for="(event, index) in version.access_history" :key="index">{{ event.company || 'Employer' }} · {{ day(event.created_at) }}</li>
                                </ul>
                            </details>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a v-if="version.preview_url" :href="version.preview_url" :class="link" target="_blank" rel="noopener noreferrer">{{ version.format === 'html' ? 'Preview / print to PDF' : 'Preview' }}</a>
                            <a :href="version.download_url" :class="link">Download</a>
                        </div>
                    </li>
                </ol>
            </details>
        </li>
    </ul>
</template>

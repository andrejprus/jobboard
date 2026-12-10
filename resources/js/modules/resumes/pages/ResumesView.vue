<script setup>
import { validationErrors } from '@/components/forms/validationErrors';
import { copyResume, deleteResume, grantResumeAccess, listResumes, revokeResumeGrant, searchResumeGrantCompanies, updateResume, uploadResume } from '@/modules/resumes/api';
import { useLanguageStore } from '@/stores/language';
import { computed, defineAsyncComponent, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import FormField from '@/components/forms/FormField.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormFileUpload from '@/components/forms/FormFileUpload.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLanguageSelect from '@/components/forms/FormLanguageSelect.vue';
import EnumSelect from '@/components/forms/EnumSelect.vue';
import { enumLabel } from '@/components/forms/enumOptions';
import { PublicEnumGroup, ResumeTemplate, ResumeVisibility } from '@/generated/enums';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { formatNumber } from '@/localization/format';
import ResumeAccessHistory from '@/components/resumes/ResumeAccessHistory.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { button, card, day, input, link, primary, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';

const router = useRouter();
const auth = useAuthStore();
const { data, meta, busy, error, refresh } = useCandidateResource(page => listResumes({ params: { page } }));
const { saving, issue, notice, errors, mutate } = useMutation();
const { text: uiText } = useLanguageStore();
const ResumeBuilder = defineAsyncComponent(() => import('@/components/resumes/ResumeBuilder.vue'));
const editor = ref(null);
const mode = ref('upload');
const details = ref({});
const builder = ref({});
const builderErrors = ref({});
const toDelete = ref(null);
const sharing = ref(null);
const companies = ref([]);
const shareSearch = ref('');
const selectedCompany = ref(null);
const selectedVersion = ref('');
const shareLink = ref(null);
const visibilityKeys = {
    [ResumeVisibility.Private]: 'resumes.visibility.private',
    [ResumeVisibility.ApplicationsOnly]: 'resumes.visibility.applicationsOnly',
    [ResumeVisibility.Discoverable]: 'resumes.visibility.discoverable',
};
const canonicalVisibility = (value) => ({
    [ResumeVisibility.LegacyApplications]: ResumeVisibility.ApplicationsOnly,
    [ResumeVisibility.LegacyShared]: ResumeVisibility.Discoverable,
}[value] ?? value ?? ResumeVisibility.Private);
const visibilityLabel = (visibility) => enumLabel(PublicEnumGroup.ResumeVisibility, canonicalVisibility(visibility),
    (key, value) => uiText(key, uiText(visibilityKeys[value])));
const allowsSharing = (resume) => canonicalVisibility(resume.visibility) === ResumeVisibility.Discoverable;
const editingTitle = computed(() => ({
    create: 'resumes.ui.add-resume',
    metadata: 'resumes.ui.edit-details',
    version: 'resumes.ui.new-version',
})[editor.value?.type]);
const fieldIds = computed(() => Object.fromEntries(Object.keys(errors.value).map((field) => [
    field, `candidate-resume-${field.split('.').at(-1)}`,
])));

function edit(type, resume = null) {
    editor.value = { type, resume };
    issue.value = '';
    errors.value = {};
    notice.value = '';
    builderErrors.value = {};
    builder.value = { ...resume?.versions?.[0]?.content };
    mode.value = builder.value.name ? 'build' : 'upload';
    details.value = {
        title: resume?.title ?? '',
        language: resume?.language ?? 'en',
        visibility: canonicalVisibility(resume?.visibility),
        template: resume?.versions?.[0]?.template ?? ResumeTemplate.Classic,
    };
}

async function save() {
    const done = await mutate(async () => {
        const { type, resume } = editor.value;
        const { title, language, visibility } = details.value;
        const metadata = { title, language, visibility };
        if (type === 'metadata') {
            await updateResume(resume.id, metadata);
        } else {
            const resumeId = type === 'create' ? null : resume.id;
            if (mode.value === 'build') {
                builderErrors.value = {};
                try {
                    await uploadResume(resumeId, {
                        ...(type === 'create' ? metadata : {}), content: builder.value, template: details.value.template,
                    });
                } catch (error) {
                    builderErrors.value = validationErrors(error);
                    throw error;
                }
            } else {
                const payload = new FormData();
                if (type === 'create') {
                    for (const [key, value] of Object.entries(metadata)) payload.set(key, value);
                }
                payload.set('file', details.value.file);
                await uploadResume(resumeId, payload);
            }
        }
        await refresh(type === 'create' ? 1 : meta.value.current_page);
    }, uiText('resumes.library.saved'));
    if (done) editor.value = null;
}

async function run(action, message, page = meta.value.current_page) {
    await mutate(async () => {
        await action();
        await refresh(page);
    }, message);
}

async function remove(resume) {
    const page = meta.value.current_page ?? 1;
    await run(() => deleteResume(resume.id), uiText('resumes.library.removed'),
        data.value?.length === 1 ? Math.max(1, page - 1) : page);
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
        companies.value = (await searchResumeGrantCompanies({ params: { search: shareSearch.value } })).data;
        selectedCompany.value = null;
    });
}

async function grant(resume) {
    await run(() => grantResumeAccess(resume.id, {
        company_id: selectedCompany.value, version_id: selectedVersion.value,
    }), uiText('resumes.sharing.granted'));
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
    await run(() => revokeResumeGrant(resume.id, record.id), uiText('resumes.sharing.revoked'));
}

const size = (bytes) => formatNumber(bytes / 1000, { style: 'unit', unit: 'kilobyte', maximumFractionDigits: 1 });

</script>

<template>
    <PageHeader :title="uiText('navigation.candidate.resumes')" :description="uiText('resumes.library.intro')">
        <template #actions><button type="button" :class="primary" :disabled="saving" @click="edit('create')">{{ uiText('resumes.ui.add-resume') }}</button></template>
    </PageHeader>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <p v-if="issue && !editor" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <form v-if="editor" :class="card" class="mb-5 space-y-4" @submit.prevent="save">
        <h2 class="font-semibold text-strong">{{ uiText(editingTitle) }}</h2>
        <FormErrorSummary :errors="errors" :field-ids="fieldIds" focus-on-error />
        <template v-if="editor.type !== 'version'">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField id="candidate-resume-title" name="title" :label="uiText('resumes.library.title')" :error="errors.title" required :disabled="saving">
                    <FormInput v-model.trim="details.title" maxlength="150" />
                </FormField>
                <FormField id="candidate-resume-visibility" name="visibility" :label="uiText('resumes.library.visibility')" :error="errors.visibility" required :disabled="saving">
                    <EnumSelect v-model="details.visibility" :group="PublicEnumGroup.ResumeVisibility" :fallback-keys="visibilityKeys" />
                </FormField>
            </div>
            <FormField id="candidate-resume-language" name="language" :label="uiText('resumes.language')" :error="errors.language" required :disabled="saving">
                <FormLanguageSelect v-model="details.language" :allow-legacy="editor.type === 'metadata'" />
            </FormField>
        </template>
        <template v-if="editor.type !== 'metadata'">
            <div class="flex flex-wrap gap-2">
                <button type="button" :class="mode === 'upload' ? primary : button" :aria-pressed="mode === 'upload'" :disabled="saving" @click="mode = 'upload'">{{ uiText('common.ui.upload-a-file') }}</button>
                <button type="button" :class="mode === 'build' ? primary : button" :aria-pressed="mode === 'build'" :disabled="saving" @click="mode = 'build'">{{ uiText('resumes.ui.build-a-resume') }}</button>
            </div>
            <FormField v-if="mode === 'upload'" id="candidate-resume-file" name="file" :label="uiText('resumes.library.file')"
                :error="errors.file" required :disabled="saving">
                <FormFileUpload v-model="details.file" accept=".pdf,.docx" :max-size="10485760" />
            </FormField>
            <ResumeBuilder v-else v-model="builder" v-model:template="details.template" :errors="builderErrors" :disabled="saving" />
        </template>
        <p v-if="issue && !Object.keys(errors).length" role="alert" class="text-sm text-danger">{{ issue }}</p>
        <div class="flex flex-wrap gap-2">
            <button :class="primary" :disabled="saving">{{ uiText('resumes.ui.save-resume') }}</button>
            <button type="button" :class="button" :disabled="saving" @click="editor = null">{{ uiText('editor.cancel') }}</button>
        </div>
    </form>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('resumes.ui.no-resumes-yet')" :message="uiText('resumes.library.emptyHint')" />
    <ul v-else class="grid gap-4 lg:grid-cols-2">
        <li v-for="resume in data" :key="resume.id" :class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 wrap-anywhere">
                    <h2 class="font-semibold text-strong">{{ resume.title }}</h2>
                    <p class="mt-1 text-sm text-secondary">{{ uiText('resumes.ui.value1-value2-updated-value3', undefined, { value1: (resume.language.toUpperCase()), value2: visibilityLabel(resume.visibility), value3: (day(resume.updated_at)) }) }}</p>
                </div>
                <span v-if="resume.is_primary" class="rounded-sm bg-info-surface px-3 py-1 text-xs font-semibold text-info">{{ uiText('resumes.ui.primary-resume') }}</span>
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" :class="button" :disabled="saving" @click="edit('metadata', resume)">{{ uiText('resumes.ui.edit-details') }}</button>
                <button type="button" :class="button" :disabled="saving" @click="edit('version', resume)">{{ uiText('resumes.ui.new-version') }}</button>
                <button v-if="!resume.is_primary" type="button" :class="button" :disabled="saving"
                    @click="run(() => updateResume(resume.id, { is_default: true }), uiText('resumes.library.primaryUpdated'))">{{ uiText('resumes.ui.make-primary') }}</button>
                <button type="button" :class="button" :disabled="saving" @click="run(() => copyResume(resume.id, {}), uiText('resumes.library.copied'))">{{ uiText('resumes.ui.copy') }}</button>
                <button v-if="allowsSharing(resume)" type="button" :class="button" :disabled="saving" @click="beginSharing(resume)">{{ uiText('resumes.ui.manage-sharing') }}</button>
                <button type="button" :class="button" :disabled="saving" @click="toDelete = resume.id">{{ uiText('common.ui.remove') }}</button>
            </div>
            <div v-if="toDelete === resume.id" class="mt-3 space-y-2 rounded-md bg-warning-surface p-3 text-sm">
                <p>{{ uiText('resumes.library.removeConfirmation') }}</p>
                <button type="button" :class="primary" :disabled="saving" @click="remove(resume)">{{ uiText('common.ui.confirm-removal') }}</button>
                <button type="button" :class="button" class="ml-2" @click="toDelete = null">{{ uiText('editor.cancel') }}</button>
            </div>
            <section v-if="sharing === resume.id && allowsSharing(resume)" class="mt-4 space-y-3 rounded-md border border-subtle p-3 text-sm" :aria-label="uiText('resumes.ui.company-resume-sharing')">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold">{{ uiText('resumes.ui.company-access') }}</h3>
                    <button type="button" :class="button" @click="sharing = null">{{ uiText('common.ui.close') }}</button>
                </div>
                <p class="text-secondary">{{ uiText('resumes.sharing.scopeHint') }}</p>
                <ul v-if="resume.grants?.length" class="divide-y divide-subtle">
                    <li v-for="record in resume.grants" :key="record.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ uiText('common.ui.value1-version-value2', undefined, { value1: (record.company.name), value2: (resume.versions.find((entry) => entry.id === record.version_id)?.version) }) }}</span>
                        <div class="flex gap-2">
                            <button type="button" :class="button" @click="showEmployerLink(record)">{{ uiText('resumes.ui.show-employer-link') }}</button>
                            <button type="button" :class="button" :disabled="saving" @click="revoke(resume, record)">{{ uiText('resumes.ui.revoke') }}</button>
                        </div>
                        <label v-if="shareLink?.id === record.id" class="basis-full font-medium">{{ uiText('resumes.sharing.shareLink', undefined, { value1: (record.company.name) }) }}
                            <input type="text" :class="input" :value="shareLink.url" readonly @focus="$event.target.select()">
                        </label>
                    </li>
                </ul>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="findCompanies">
                    <label class="min-w-40 flex-1 font-medium">{{ uiText('auth.companyName') }}<input v-model="shareSearch" type="search" :class="input" required maxlength="150"></label>
                    <button :class="button" :disabled="saving">{{ uiText('resumes.ui.find-companies') }}</button>
                </form>
                <form v-if="companies.length" class="grid items-end gap-2 sm:grid-cols-2" @submit.prevent="grant(resume)">
                    <label class="font-medium">{{ uiText('navigation.employer.section.company') }}
                        <select v-model="selectedCompany" :class="input" required>
                            <option :value="null" disabled>{{ uiText('resumes.ui.choose-a-company') }}</option>
                            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
                        </select>
                    </label>
                    <label class="font-medium">{{ uiText('offers.version') }}
                        <select v-model="selectedVersion" :class="input" required>
                            <option v-for="version in resume.versions" :key="version.id" :value="version.id">{{ uiText('common.ui.version-value1', undefined, { value1: (version.version) }) }}</option>
                        </select>
                    </label>
                    <button :class="primary" :disabled="saving">{{ uiText('resumes.ui.grant-access') }}</button>
                </form>
            </section>
            <details class="mt-4 rounded-md bg-canvas p-3 text-sm" open>
                <summary class="cursor-pointer font-medium text-strong">{{ uiText('resumes.ui.version-history') }}</summary>
                <ol class="mt-2 divide-y divide-subtle">
                    <li v-for="version in resume.versions" :key="version.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <div>
                            <span class="font-medium">{{ uiText('common.ui.version-value1', undefined, { value1: (version.version) }) }}</span>
                            <p class="text-secondary">
                                {{ version.format.toUpperCase() }} · {{ size(version.size_bytes) }} · {{ day(version.created_at) }}
                                <template v-if="version.language && version.language !== resume.language"> · {{ version.language.toUpperCase() }}</template>
                            </p>
                            <ResumeAccessHistory v-if="version.views || version.downloads" :resume-id="resume.id" :version-id="version.id"
                                :views="version.views" :downloads="version.downloads" />
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a v-if="version.preview_url" :href="version.preview_url" :class="link" target="_blank" rel="noopener" referrerpolicy="same-origin">{{ version.format === 'docx' ? uiText('resumes.ui.text-preview') : uiText('common.ui.preview') }}</a>
                            <a v-if="version.pdf_url" :href="version.pdf_url" :class="link">{{ uiText('resumes.ui.export-pdf') }}</a>
                            <a :href="version.download_url" :class="link">{{ uiText('common.ui.download') }}</a>
                        </div>
                    </li>
                </ol>
            </details>
        </li>
    </ul>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
</template>

<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { FormField, FormInput, FormSearchInput, FormSelect } from '@/components/forms';
import { copyResume, deleteResume, grantResumeAccess, listResumes, revokeResumeGrant, searchResumeGrantCompanies, updateResume } from '@/modules/resumes/api';
import { useLanguageStore } from '@/stores/language';
import { ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { ResumeVisibility } from '@/generated/enums';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { button, input, primary, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';

import ResumeUploadDialog from './ResumeUploadDialog.vue';
import ResumeCard from './ResumeCard.vue';

defineProps({ embedded: Boolean });
const emit = defineEmits(['changed']);

const router = useRouter();
const auth = useAuthStore();
const { data, meta, busy, error, errorState, refresh } = useCandidateResource(page => listResumes({ params: { page } }));
const { saving, issue, notice, mutate } = useMutation();
const language = useLanguageStore();
const { text: uiText } = language;
watch(() => language.current, () => refresh(meta.value.current_page ?? 1));
const editor = ref(null);
const toDelete = ref(null);
const sharing = ref(null);
const companies = ref([]);
const shareSearch = ref('');
const selectedCompany = ref(null);
const selectedVersion = ref('');
const shareLink = ref(null);
const allowsSharing = (resume) => resume.visibility === ResumeVisibility.Discoverable;

function edit(type, resume = null) {
    editor.value = { type, resume };
    issue.value = '';
    notice.value = '';
}

async function editorSaved() {
    const page = editor.value.type === 'create' ? 1 : meta.value.current_page;
    editor.value = null;
    await refresh(page);
    notice.value = uiText('resumes.library.saved');
    emit('changed');
}

async function makePrimary(resume) {
    if (await run(() => updateResume(resume.id, { is_default: true }), uiText('resumes.library.primaryUpdated'))) emit('changed');
}

async function run(action, message, page = meta.value.current_page) {
    return mutate(async () => {
        await action();
        await refresh(page);
    }, message);
}

async function remove(resume) {
    const page = meta.value.current_page ?? 1;
    const done = await run(() => deleteResume(resume.id), uiText('resumes.library.removed'),
        data.value?.length === 1 ? Math.max(1, page - 1) : page);
    if (done) {
        toDelete.value = null;
        emit('changed');
    }
}

async function copy(resume) {
    if (await run(() => copyResume(resume.id, {}), uiText('resumes.library.copied'))) emit('changed');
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

</script>

<template>
    <PageHeader :as="embedded ? 'h2' : 'h1'" :title="uiText('navigation.candidate.resumes')" :description="uiText('resumes.library.intro')">
        <template #actions><UiButton type="button" :class="primary" :disabled="saving" @click="edit('create')"><UiIcon name="add" size="inline" /> {{ uiText('resumes.ui.add-resume') }}</UiButton></template>
    </PageHeader>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <p v-if="issue && !editor" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <ResumeUploadDialog v-if="editor" :type="editor.type" :resume="editor.resume" @close="editor = null" @saved="editorSaved" />
    <StateBlock v-if="busy" state="loading" layout="cards" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('resumes.ui.no-resumes-yet')" :message="uiText('resumes.library.emptyHint')" />
    <ul v-else class="grid gap-4 lg:grid-cols-2">
        <ResumeCard v-for="resume in data" :key="resume.id" :resume="resume" :saving="saving"
            @edit="edit('metadata', resume)" @version="edit('version', resume)" @primary="makePrimary(resume)"
            @copy="copy(resume)" @share="beginSharing(resume)" @remove="toDelete = resume.id">
            <div v-if="toDelete === resume.id" class="mt-3 space-y-2 rounded-md bg-warning-surface p-3 text-sm">
                <p>{{ uiText('resumes.library.removeConfirmation') }}</p>
                <UiButton type="button" :class="primary" :disabled="saving" @click="remove(resume)"><UiIcon name="delete" size="inline" /> {{ uiText('common.ui.confirm-removal') }}</UiButton>
                <UiButton variant="secondary" type="button" :class="button" class="ml-2" @click="toDelete = null"><UiIcon name="close" size="inline" /> {{ uiText('editor.cancel') }}</UiButton>
            </div>
            <section v-if="sharing === resume.id && allowsSharing(resume)" class="mt-4 space-y-3 rounded-md border border-subtle p-3 text-sm" :aria-label="uiText('resumes.ui.company-resume-sharing')">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <UiHeading as="h3" class="font-semibold">{{ uiText('resumes.ui.company-access') }}</UiHeading>
                    <UiButton variant="secondary" type="button" :class="button" @click="sharing = null"><UiIcon name="close" size="inline" /> {{ uiText('common.ui.close') }}</UiButton>
                </div>
                <p class="text-secondary">{{ uiText('resumes.sharing.scopeHint') }}</p>
                <ul v-if="resume.grants?.length" class="divide-y divide-subtle">
                    <li v-for="record in resume.grants" :key="record.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ uiText('common.ui.value1-version-value2', undefined, { value1: (record.company.name), value2: (resume.versions.find((entry) => entry.id === record.version_id)?.version) }) }}</span>
                        <div class="flex gap-2">
                            <UiButton variant="secondary" type="button" :class="button" @click="showEmployerLink(record)"><UiIcon name="link" size="inline" /> {{ uiText('resumes.ui.show-employer-link') }}</UiButton>
                            <UiButton variant="secondary" type="button" :class="button" :disabled="saving" @click="revoke(resume, record)"><UiIcon name="reject" size="inline" /> {{ uiText('resumes.ui.revoke') }}</UiButton>
                        </div>
                        <FormField icon="link" :label="uiText('resumes.sharing.shareLink', undefined, { value1: (record.company.name) })" v-if="shareLink?.id === record.id" class="basis-full">
                          <FormInput type="text" :class="input" :value="shareLink.url" readonly @focus="$event.target.select()" />
                        </FormField>
                    </li>
                </ul>
                <UiForm validation-route="audience.candidate.companies.index" class="flex flex-wrap items-end gap-2" @submit="findCompanies">
                    <FormField name="search" icon="companies" :label="uiText('auth.companyName')" required class="min-w-0 flex-1">
                      <FormSearchActions>
                        <FormSearchInput v-model="shareSearch" :class="input" maxlength="150" />
                        <template #actions>
                          <UiButton type="submit" variant="secondary" :class="button" :disabled="saving"><UiIcon name="companies" size="inline" /> {{ uiText('resumes.ui.find-companies') }}</UiButton>
                        </template>
                      </FormSearchActions>
                    </FormField>
                </UiForm>
                <UiForm validation-route="audience.candidate.resumes.grants.store" v-if="companies.length" class="grid items-end gap-2 sm:grid-cols-2" @submit="grant(resume)">
                    <FormField name="company_id" icon="companies" :label="uiText('navigation.employer.section.company')" required>
                      <FormSelect v-model="selectedCompany" :class="input">
                        <template #options>
                          <option :value="null" disabled>{{ uiText('resumes.ui.choose-a-company') }}</option>
                          <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
                        </template>
                      </FormSelect>
                    </FormField>
                    <FormField name="version_id" icon="history" :label="uiText('offers.version')" required>
                      <FormSelect v-model="selectedVersion" :class="input">
                        <template #options>
                          <option v-for="version in resume.versions" :key="version.id" :value="version.id">{{ uiText('common.ui.version-value1', undefined, { value1: (version.version) }) }}</option>
                        </template>
                      </FormSelect>
                    </FormField>
                    <UiButton type="submit" :class="primary" :disabled="saving"><UiIcon name="security" size="inline" /> {{ uiText('resumes.ui.grant-access') }}</UiButton>
                </UiForm>
            </section>
        </ResumeCard>
    </ul>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
</template>

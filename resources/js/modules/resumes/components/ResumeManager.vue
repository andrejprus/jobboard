<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import '../../../../scss/layouts/_candidate-records.scss';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { FormField, FormInput, FormAutocomplete, FormSelect } from '@/components/forms';
import { copyResume, deleteResume, grantResumeAccess, listResumes, revokeResumeGrant, searchResumeGrantCompanies, updateResume } from '@/modules/resumes/api';
import { useLanguageStore } from '@/stores/language';
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { ResumeVisibility } from '@/generated/enums';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useCompanyLookup, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';

import ResumeUploadDialog from './ResumeUploadDialog.vue';
import ResumeCard from './ResumeCard.vue';

defineProps({ embedded: Boolean });
const { confirmation, runConfirmed } = useConfirmation();
const emit = defineEmits(['changed']);

const router = useRouter();
const auth = useAuthStore();
const { data, meta, busy, error, errorState, refresh } = useCandidateResource(page => listResumes({ params: { page } }));
const { saving: mutating, issue, notice, mutate } = useMutation();
const language = useLanguageStore();
const { text: uiText } = language;
const titleEditor = ref(null);
const saving = computed(() => mutating.value || busy.value || titleEditor.value !== null);
// Keep the draft and the active field mounted while the interface language changes.
watch(() => titleEditor.value?.locale ?? language.current, () => refresh(meta.value.current_page ?? 1));
const editor = ref(null);
const sharing = ref(null);
const companyScope = computed(() => [auth.user?.id, sharing.value].join('/'));
const {
    search: shareSearch, suggestCompanies, lookup: findCompanies, pending: searching, selectedCompany,
    results: companies, issue: searchError, hasSearched, reset: resetLookup,
} = useCompanyLookup(searchResumeGrantCompanies, () => companyScope.value);
const selectedVersion = ref('');
const shareLink = ref(null);
const allowsSharing = (resume) => resume.visibility === ResumeVisibility.Discoverable;

watch(() => auth.user?.id, () => {
    titleEditor.value = null;
    editor.value = null;
    sharing.value = null;
    shareLink.value = null;
    notice.value = '';
    issue.value = '';
    data.value = null;
    refresh();
});

function editingTitle(id, active) {
    titleEditor.value = active ? { id, locale: language.current } : null;
    if (!active) return;
    notice.value = '';
    issue.value = '';
}

function renamed({ id, title, updated_at }) {
    if (titleEditor.value?.id !== id) return;
    // The list includes access history and counters that aren't loaded by the update route.
    data.value = data.value.map(row => row.id === id ? { ...row, title, updated_at } : row);
    notice.value = uiText('resumes.library.saved');
    emit('changed');
}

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

function requestRemoval(resume) {
    runConfirmed(() => ({
        title: uiText('resumes.library.removeConfirmation'), confirmLabel: uiText('common.ui.confirm-removal'), confirmIcon: 'delete',
        description: [resume.title, resume.grants?.length && uiText('confirmation.account.revokeGrants')].filter(Boolean).join(' · '),
    }), () => remove(resume));
}

async function remove(resume) {
    const page = meta.value.current_page ?? 1;
    const done = await run(() => deleteResume(resume.id), uiText('resumes.library.removed'),
        data.value?.length === 1 ? Math.max(1, page - 1) : page);
    if (done) emit('changed');
    return done || issue.value;
}

async function copy(resume) {
    if (await run(() => copyResume(resume.id, {}), uiText('resumes.library.copied'))) emit('changed');
}

function beginSharing(resume) {
    sharing.value = resume.id;
    shareLink.value = null;
    selectedVersion.value = resume.versions[0]?.id ?? '';
    shareSearch.value = '';
    resetLookup();
}

function grant(resume) {
    const company = companies.value.find((row) => row.id === Number(selectedCompany.value));
    const version = resume.versions.find((item) => item.id === Number(selectedVersion.value));
    if (!company || !version || !allowsSharing(resume)) return;
    runConfirmed(() => ({
        title: uiText('resumes.ui.grant-access'), confirmLabel: uiText('resumes.ui.grant-access'), confirmIcon: 'share', variant: 'primary',
        description: [resume.title, uiText('common.ui.value1-version-value2', undefined, { value1: company.name, value2: version.version }),
            uiText('resumes.sharing.scopeHint')].join(' · '),
    }), async () => await run(() => grantResumeAccess(resume.id, {
        company_id: company.id, version_id: version.id,
    }), uiText('resumes.sharing.granted')) || issue.value);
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
        <template #actions><UiButton icon="add" aria-haspopup="dialog" :disabled="saving" @click="edit('create')">{{ uiText('resumes.ui.add-resume') }}</UiButton></template>
    </PageHeader>
    <p v-if="notice" role="status" class="mb-3 text-sm text-success">{{ notice }}</p>
    <p v-if="issue && !editor && !confirmation.open" role="alert" class="mb-3 text-sm text-danger">{{ issue }}</p>
    <ResumeUploadDialog v-if="editor" :type="editor.type" :resume="editor.resume" @close="editor = null" @saved="editorSaved" />
    <StateBlock v-if="busy && !data?.length" state="loading" layout="cards" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" :title="uiText('resumes.ui.no-resumes-yet')" :message="uiText('resumes.library.emptyHint')" />
    <ul v-else class="candidate-record-list">
        <ResumeCard v-for="resume in data" :key="`${auth.user?.id}/${resume.id}`" :resume="resume" :saving="saving"
            :editing-title="titleEditor?.id === resume.id" @editing="editingTitle(resume.id, $event)" @renamed="renamed"
            @edit="edit('metadata', resume)" @version="edit('version', resume)" @primary="makePrimary(resume)"
            @copy="copy(resume)" @share="beginSharing(resume)" @remove="requestRemoval(resume)">
            <section v-if="sharing === resume.id && allowsSharing(resume)" class="mt-4 space-y-3 rounded-md bg-canvas p-3 text-sm" :aria-label="uiText('resumes.ui.company-resume-sharing')">
                <UiRegion layout="toolbar">
                    <UiHeading as="h3" class="ui-editor-heading">
                        <UiIcon name="share" decorative />
                        {{ uiText('resumes.ui.company-access') }}
                    </UiHeading>
                    <UiButton icon="close" variant="secondary" @click="sharing = null">{{ uiText('common.ui.close') }}</UiButton>
                </UiRegion>
                <p class="text-secondary">{{ uiText('resumes.sharing.scopeHint') }}</p>
                <ul v-if="resume.grants?.length" class="divide-y divide-subtle">
                    <li v-for="record in resume.grants" :key="record.id" class="ui-split py-2">
                        <span>{{ uiText('common.ui.value1-version-value2', undefined, { value1: record.company?.name ?? uiText('company.public.unavailable'), value2: (resume.versions.find((entry) => entry.id === record.version_id)?.version) }) }}</span>
                        <UiRegion class="candidate-record-actions">
                            <UiButton v-if="record.company" icon="link" variant="secondary" @click="showEmployerLink(record)">{{ uiText('resumes.ui.show-employer-link') }}</UiButton>
                            <UiButton icon="reject" variant="secondary" :disabled="saving" @click="revoke(resume, record)">{{ uiText('resumes.ui.revoke') }}</UiButton>
                        </UiRegion>
                        <FormField icon="link" :label="uiText('resumes.sharing.shareLink', undefined, { value1: (record.company.name) })" v-if="record.company && shareLink?.id === record.id" class="basis-full">
                          <FormInput type="text" :value="shareLink.url" readonly @focus="$event.target.select()" />
                        </FormField>
                    </li>
                </ul>
                <UiForm validation-route="audience.candidate.companies.index" class="ui-editor-form" @submit="findCompanies">
                    <FormField name="search" icon="companies" :label="uiText('auth.companyName')" required>
                      <FormSearchActions>
                        <FormAutocomplete type="search" icon="companies" :context-key="companyScope" :load-suggestions="suggestCompanies" v-model="shareSearch" maxlength="150" />
                        <template #actions>
                          <UiButton icon="companies" type="submit" variant="secondary" :loading="searching" :disabled="saving || !shareSearch.trim()">{{ uiText('resumes.ui.find-companies') }}</UiButton>
                        </template>
                      </FormSearchActions>
                    </FormField>
                </UiForm>
                <p v-if="searchError" role="alert" class="text-sm text-danger">{{ searchError }}</p>
                <p v-if="hasSearched && !companies.length" role="status" class="text-sm text-secondary">{{ uiText('settings.ui.no-matching-companies') }}</p>
                <UiForm validation-route="audience.candidate.resumes.grants.store" v-if="companies.length" class="ui-editor-grid" @submit="grant(resume)">
                    <FormField name="company_id" icon="companies" :label="uiText('navigation.employer.section.company')" required>
                      <FormSelect searchable v-model="selectedCompany">
                        <template #options>
                          <option :value="null" disabled>{{ uiText('resumes.ui.choose-a-company') }}</option>
                          <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
                        </template>
                      </FormSelect>
                    </FormField>
                    <FormField name="version_id" icon="history" :label="uiText('offers.version')" required>
                      <FormSelect searchable v-model="selectedVersion">
                        <template #options>
                          <option v-for="version in resume.versions" :key="version.id" :value="version.id">{{ uiText('common.ui.version-value1', undefined, { value1: (version.version) }) }}</option>
                        </template>
                      </FormSelect>
                    </FormField>
                    <UiRegion class="ui-editor-actions ui-editor-wide">
                        <UiButton icon="security" type="submit" aria-haspopup="dialog" :disabled="saving">{{ uiText('resumes.ui.grant-access') }}</UiButton>
                    </UiRegion>
                </UiForm>
            </section>
        </ResumeCard>
    </ul>
    <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" :disabled="saving" size="md" compact @update:page="refresh" />
    <UiConfirmDialog v-bind="confirmation" />
</template>

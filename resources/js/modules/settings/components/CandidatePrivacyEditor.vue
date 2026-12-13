<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { FormSearchInput } from '@/components/forms';
import { ProfileAudience } from '@/generated/enums';
import { privacyExportUrl, createPrivacyRequest, listPrivacyRequests, loadPrivacySettings, savePrivacySettings, searchPrivacyCompanies } from '@/modules/settings/api';
import { useLanguageStore } from '@/stores/language';
import { computed, ref } from 'vue';
import { FormCheckbox, FormField, FormSelect } from '@/components/forms';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { button, card, day, input, link, primary, statusLabel, useCandidateResource, useMutation } from '../../../composables/candidateWorkspace';
import { contacts } from '../../candidate-profile/schemas/profileFields';

defineProps({ embedded: Boolean });

const form = ref({});
const hidden = ref([]);
const search = ref('');
const results = ref([]);
const hasSearched = ref(false);
const confirmDeletion = ref(false);
const audienceLabels = {
    [ProfileAudience.Public]: 'settings.privacy.audience.public',
    [ProfileAudience.VerifiedEmployers]: 'settings.privacy.audience.verified',
    [ProfileAudience.ApplicationsOnly]: 'settings.privacy.audience.applications',
    [ProfileAudience.Private]: 'settings.privacy.audience.private',
};
const fieldLabels = {
    avatar: 'candidate.ui.profile-photo',
    phone: 'candidate.profile.phone',
    email: 'common.email',
    resume: 'navigation.candidate.resumes',
    work_history: 'settings.ui.work-history',
    education: 'candidate.profile.section.education',
    portfolio: 'candidate.ui.portfolio',
    salary_expectations: 'candidate.ui.salary-expectations',
    job_search_status: 'candidate.ui.job-search-status',
};
const { text: uiText } = useLanguageStore();
const audiences = computed(() => [
    ...(form.value.profile_audience === ProfileAudience.LegacyEmployers ? [{ value: ProfileAudience.LegacyEmployers, label: uiText('settings.privacy.audience.legacy') }] : []),
    ...Object.entries(audienceLabels).map(([value, key]) => ({ value, label: uiText(key) })),
]);
const fieldAudiences = (field) => [
    { value: ProfileAudience.Inherit, label: uiText('settings.privacy.audience.inherit') },
    ...Object.entries(audienceLabels).filter(([value]) => field !== 'resume' || value !== ProfileAudience.Public)
        .map(([value, key]) => ({ value, label: uiText(key) })),
];
const profileLinks = contacts.filter((contact) => contact.key !== 'phone');

function installSettings(settings) {
    const formerAudiences = { [ProfileAudience.LegacyVerified]: ProfileAudience.VerifiedEmployers, [ProfileAudience.LegacyApplied]: ProfileAudience.ApplicationsOnly };
    form.value = {
        ...settings,
        profile_audience: formerAudiences[settings.profile_audience] ?? settings.profile_audience,
        field_visibility: {
            ...Object.fromEntries(Object.keys(fieldLabels).map((field) => [field, ProfileAudience.Inherit])),
            ...settings.field_visibility,
        },
    };
}

const settings = useCandidateResource(async () => {
    const response = await loadPrivacySettings();
    installSettings(response.data);
    if (form.value.hidden_company_ids.length) {
        const companies = await searchPrivacyCompanies({ params: { ids: form.value.hidden_company_ids } });
        hidden.value = companies.data;
    }
    return response;
});
const requests = useCandidateResource((page) => listPrivacyRequests({ params: { page } }));
const changes = useMutation();
const searches = useMutation();
const dataRequest = useMutation();

async function lookup() {
    await searches.mutate(async () => {
        results.value = (await searchPrivacyCompanies({ params: { search: search.value } })).data;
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
        const { profile_audience, field_visibility, visible_contacts, hidden_company_ids, recommendations_enabled, marketing_opt_in } = form.value;
        const response = await savePrivacySettings({
            profile_audience, field_visibility, visible_contacts, hidden_company_ids, recommendations_enabled, marketing_opt_in,
        });
        installSettings(response.data);
    }, uiText('settings.privacy.saved'));
}

async function request(kind) {
    const ok = await dataRequest.mutate(async () => {
        await createPrivacyRequest({ kind });
        await requests.refresh();
    }, uiText(kind === 'export' ? 'settings.privacy.exportRequested' : 'settings.privacy.deletionRequested'));
    if (ok) confirmDeletion.value = false;
}

</script>

<template>
    <PageHeader :as="embedded ? 'h2' : 'h1'" :title="uiText('navigation.candidate.privacy')" :description="uiText('settings.privacy.intro')" />
    <StateBlock v-if="settings.busy.value" state="loading" />
    <StateBlock v-else-if="settings.error.value" state="error" :message="settings.error.value" :action-label="uiText('jobs.search.retry')" @action="settings.refresh()" />
    <section v-else :class="card" class="mb-5">
        <UiForm validation-route="audience.candidate.privacy.update" class="space-y-4" @submit="save">
            <FormField id="profile-audience" name="profile_audience" :label="uiText('settings.ui.profile-audience')"
                :description="uiText('settings.privacy.profileLimit')" :error="changes.errors.value.profile_audience">
                <FormSelect v-model="form.profile_audience" :options="audiences" />
            </FormField>
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 font-semibold text-strong"><UiIcon name="verification" class="me-1" decorative /> {{ uiText('settings.privacy.availableFields') }}</legend>
                <FormField :icon="fieldIcon(field)" v-for="(label, field) in fieldLabels" :id="`privacy-${field}`" :key="field" :name="`field_visibility.${field}`"
                    :label="uiText(label)" :error="changes.errors.value[`field_visibility.${field}`]">
                    <FormSelect v-model="form.field_visibility[field]" :options="fieldAudiences(field)" />
                </FormField>
            </fieldset>
            <p class="text-sm text-secondary">{{ uiText('settings.privacy.resumeVisibilityHint') }} <UiLink :to="{ name: 'candidate.resumes' }" purpose="text" :class="link">{{ uiText('navigation.candidate.resumes') }}</UiLink>.</p>
            <details class="space-y-2">
                <summary class="cursor-pointer font-semibold">{{ uiText('candidate.ui.professional-contacts') }}</summary>
                <div class="grid gap-2 sm:grid-cols-2">
                    <FormCheckbox icon="messages" v-for="contact in profileLinks" :key="contact.key" v-model="form.visible_contacts" :value="contact.key" :label="uiText(contact.labelKey)" />
                </div>
            </details>
            <div class="space-y-2">
                <UiHeading as="h2" class="font-semibold text-strong">{{ uiText('settings.ui.hidden-from-these-companies') }}</UiHeading>
                <p v-if="!hidden.length" class="text-sm text-secondary">{{ uiText('settings.ui.no-companies-selected') }}</p>
                <ul v-else class="flex flex-wrap gap-2">
                    <li v-for="company in hidden" :key="company.id">
                        <UiButton variant="secondary" type="button" :class="button" @click="unblock(company)">
                            {{ company.name }} <UiIcon name="close" />
                            <span class="sr-only"> {{ uiText('settings.ui.remove-from-hidden-companies') }}</span>
                        </UiButton>
                    </li>
                </ul>
                <FormField icon="search" :label="uiText('settings.ui.find-a-company')">
                  <FormSearchActions>
                    <FormSearchInput v-model="search" maxlength="150" :class="input" :placeholder="uiText('auth.companyName')" @keydown.enter.prevent="lookup" />
                    <template #actions>
                      <UiButton variant="secondary" type="button" :class="button" :disabled="searches.saving.value || !search.trim()" @click="lookup"><UiIcon name="candidate-search" size="inline" /> {{ uiText('settings.ui.search-companies') }}</UiButton>
                    </template>
                  </FormSearchActions>
                </FormField>
                <p v-if="searches.issue.value" role="alert" class="text-sm text-danger">{{ searches.issue.value }}</p>
                <p v-if="hasSearched && !results.length" class="text-sm text-secondary">{{ uiText('settings.ui.no-matching-companies') }}</p>
                <ul v-if="results.length" class="flex flex-wrap gap-2">
                    <li v-for="company in results" :key="company.id">
                        <UiButton variant="secondary" type="button" :class="button" :disabled="form.hidden_company_ids.includes(company.id)" @click="block(company)"><UiIcon name="hide" size="inline" /> {{ uiText('settings.ui.hide-from-value1', undefined, { value1: (company.name) }) }}</UiButton>
                    </li>
                </ul>
            </div>
            <fieldset class="grid gap-2">
                <legend class="mb-2 font-semibold text-strong"><UiIcon name="security" class="me-1" decorative /> {{ uiText('settings.privacy.consents') }}</legend>
                <FormCheckbox icon="notifications" v-model="form.marketing_opt_in" :label="uiText('auth.marketing')" />
                <FormCheckbox icon="star" v-model="form.recommendations_enabled" :label="uiText('settings.privacy.recommendationsToggle')" />
                <p v-if="form.terms_accepted_at" class="text-sm text-secondary">
                    {{ uiText('settings.privacy.termsAccepted', undefined, { date: day(form.terms_accepted_at) }) }}
                </p>
            </fieldset>
            <p class="text-sm text-secondary">{{ uiText('settings.privacy.previousSharing') }}</p>
            <p v-if="changes.issue.value" role="alert" class="text-sm text-danger">{{ changes.issue.value }}</p>
            <p v-if="changes.notice.value" role="status" class="text-sm text-success">{{ changes.notice.value }}</p>
            <UiButton type="submit" :class="primary" :disabled="changes.saving.value"><UiIcon name="save" size="inline" /> {{ uiText('settings.ui.save-privacy-settings') }}</UiButton>
        </UiForm>
    </section>

    <section :class="card" class="space-y-4">
        <UiHeading as="h2" class="font-semibold text-strong">{{ uiText('settings.ui.personal-data-requests') }}</UiHeading>
        <UiRegion layout="actions">
            <UiButton variant="secondary" type="button" :class="button" :disabled="dataRequest.saving.value" @click="request('export')"><UiIcon name="export" size="inline" /> {{ uiText('settings.ui.request-data-export') }}</UiButton>
            <UiButton variant="secondary" type="button" :class="button" :disabled="dataRequest.saving.value" @click="confirmDeletion = true"><UiIcon name="delete" size="inline" /> {{ uiText('settings.ui.request-account-deletion') }}</UiButton>
        </UiRegion>
        <div v-if="confirmDeletion" class="space-y-2 rounded-md bg-warning-surface p-3 text-sm text-warning">
            <p>{{ uiText('settings.privacy.deleteConfirmation') }}</p>
            <UiButton type="button" :class="primary" :disabled="dataRequest.saving.value" @click="request('deletion')"><UiIcon name="confirm" size="inline" /> {{ uiText('settings.ui.confirm-request') }}</UiButton>
            <UiButton variant="secondary" type="button" :class="button" class="ml-2" @click="confirmDeletion = false"><UiIcon name="close" size="inline" /> {{ uiText('editor.cancel') }}</UiButton>
        </div>
        <p v-if="dataRequest.issue.value" role="alert" class="text-sm text-danger">{{ dataRequest.issue.value }}</p>
        <p v-if="dataRequest.notice.value" role="status" class="text-sm text-success">{{ dataRequest.notice.value }}</p>
        <StateBlock v-if="requests.busy.value" state="loading" />
        <StateBlock v-else-if="requests.error.value" state="error" :message="requests.error.value" :action-label="uiText('jobs.search.retry')" @action="requests.refresh()" />
        <p v-else-if="!requests.data.value?.length" class="text-sm text-secondary">{{ uiText('settings.privacy.requestsEmpty') }}</p>
        <ul v-else class="divide-y divide-subtle">
            <li v-for="entry in requests.data.value" :key="entry.id" class="py-2 text-sm text-secondary">
                <span class="font-medium">{{ entry.kind === 'export' ? uiText('settings.ui.data-export') : uiText('settings.ui.account-deletion') }}</span>
                · {{ statusLabel(entry.status) }} · {{ day(entry.created_at) }}
                <p v-if="entry.resolution_note" class="mt-1">{{ entry.resolution_note }}</p>
                <UiButton v-if="entry.kind === 'export' && entry.status === 'approved'" :href="privacyExportUrl(entry.id)" icon="download" variant="secondary" size="sm" class="mt-1">{{ uiText('settings.ui.download-approved-export') }}</UiButton>
            </li>
        </ul>
        <UiPagination class="mt-5" :page="requests.meta.value.current_page" :last-page="requests.meta.value.last_page" :loading="requests.busy.value" size="md" compact @update:page="requests.refresh" />
    </section>
</template>

<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { listCandidateCardResumes, loadCandidateCard } from '@/modules/candidate-profile/api';
import { computed, inject, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/feedback/ReportContent.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import ProfileCover from '../components/ProfileCover.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { formatCurrency, formatDate, formatNumber } from '@/localization/format';
import { salaryPeriodKeys, searchStatusKeys } from '@/modules/candidate-preferences/schemas/workPreferences';
import { workFormatKey } from '@/modules/jobs/utils/jobPresentation';
import { removeCandidateFavorite, saveCandidateFavorite } from '@/modules/recruitment/api/workspace';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import CandidateInvitationForm from '../components/CandidateInvitationForm.vue';

const route = useRoute();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const candidate = ref(null);
const resumes = ref([]);
const invitationOpen = ref(false);
const error = ref('');
const loading = ref(true);
const savingFavorite = ref(false);
const favoriteError = ref('');
const isEmployer = computed(() => route.meta.cabinet === 'employer');
const company = inject('selectedEmployerCompany', ref(null));
const canInvite = computed(() => isEmployer.value && company.value?.abilities?.includes('jobs.view'));
const params = computed(() => route.query.company_id ? { company_id: route.query.company_id } : {});
const profile = computed(() => candidate.value?.profile ?? {});
const occupation = computed(() => {
    const data = profile.value;
    return [data.category_label, data.subcategory_label, data.profession_label, data.specialization_label].filter(Boolean).join(' · ');
});
const authoredProfession = computed(() => {
    const { headline, profession, profession_label } = profile.value;
    return profession && profession !== headline && profession !== profession_label ? profession : '';
});
const additionalOccupations = computed(() => {
    const data = profile.value;
    const labels = [data.additional_profession_labels, data.additional_professions].flat().filter(Boolean);
    return [...new Set(labels)].join(', ');
});
const preferences = computed(() => candidate.value?.preferences ?? {});
const workFormats = computed(() => (preferences.value.work_formats ?? []).map((value) => {
    const key = workFormatKey(value);
    return key ? t(key) : value;
}).join(', '));
const salaryPeriod = computed(() => {
    const key = salaryPeriodKeys[preferences.value.salary_period];
    return key ? t(key) : '';
});
const searchStatus = computed(() => {
    const status = candidate.value?.job_search_status;
    return Object.hasOwn(searchStatusKeys, status) ? searchStatusKeys[status] : undefined;
});
const salaryRange = computed(() => {
    const { minimum_salary, desired_salary, currency } = preferences.value;
    return [minimum_salary, desired_salary].filter((value) => value != null)
        .map((value) => currency
            ? formatCurrency(value, currency, undefined, language.current)
            : formatNumber(value, undefined, language.current))
        .join(' – ');
});
const groups = {
    work: 'candidate.records.section.workHistory',
    education: 'candidate.records.section.education',
    certificate: 'candidate.records.section.certificates',
    language: 'candidate.records.section.languages',
    skill: 'candidate.records.section.skillProficiency',
};
const sections = computed(() => Object.entries(groups).map(([type, labelKey]) => ({
    type, label: t(labelKey), rows: (candidate.value?.history ?? []).filter((entry) => entry.type === type),
})).filter(({ rows }) => rows.length));

let favoriteRevision = 0;
watch([() => route.params.id, () => route.query.company_id, isEmployer, () => auth.user?.id, () => language.current], async (next, previous, onCleanup) => {
    const [id, , employer] = next;
    const refreshing = candidate.value && next.slice(0, 4).every((part, index) => previous[index] === part);
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    if (!refreshing) {
        loading.value = true;
        candidate.value = null;
        resumes.value = [];
        invitationOpen.value = false;
        favoriteError.value = '';
    }
    error.value = '';
    const revision = favoriteRevision;
    const options = { params: params.value, signal: controller.signal, fresh: true };
    const [page, sharedDocuments] = await Promise.allSettled([
        loadCandidateCard(employer, id, options),
        employer ? listCandidateCardResumes(id, options) : Promise.resolve(null),
    ]);
    if (controller.signal.aborted) return;
    if (page.status === 'fulfilled') {
        const detail = page.value.data.data;
        if (refreshing && revision !== favoriteRevision) detail.is_favorite = candidate.value.is_favorite;
        candidate.value = detail;
    } else {
        candidate.value = null;
        invitationOpen.value = false;
        error.value = errorMessage(page.reason, t('candidate.profile.loadError'));
    }
    resumes.value = sharedDocuments.status === 'fulfilled' ? sharedDocuments.value?.data.data ?? [] : [];
    loading.value = false;
}, { immediate: true });

async function toggleFavorite() {
    const profile = candidate.value;
    if (savingFavorite.value || !profile) return;
    const access = [route.query.company_id, auth.user?.id];
    const stillCurrent = () => candidate.value?.id === profile.id && route.query.company_id === access[0] && auth.user?.id === access[1];
    savingFavorite.value = true;
    favoriteError.value = '';
    try {
        const change = profile.is_favorite ? removeCandidateFavorite : saveCandidateFavorite;
        await change(profile.id, { params: params.value });
        if (stillCurrent()) {
            candidate.value.is_favorite = !profile.is_favorite;
            favoriteRevision++;
        }
    } catch (failure) {
        if (stillCurrent()) favoriteError.value = errorMessage(failure, t('errors.actionFailed'));
    } finally {
        savingFavorite.value = false;
    }
}

function title(entry) {
    if (entry.type === 'skill') return candidate.value.skills.find((skill) => skill.id === entry.skill_id)?.name ?? t('candidate.records.fields.professionalSkill');
    return entry.position || entry.institution || entry.name || entry.language;
}

function workOccupation(entry) {
    const labels = entry.catalog_labels ?? {};
    return [labels.category_key, labels.subcategory_code, labels.profession_code, labels.specialization_id].filter(Boolean).join(' · ');
}

function safeUrl(value) {
    return typeof value === 'string' && /^https?:\/\//i.test(value);
}

function period(entry) {
    const date = (value) => formatDate(value, { dateStyle: 'medium' }, language.current);
    return [date(entry.starts_at), entry.current || entry.ongoing ? t('candidate.experience.present') : date(entry.ends_at)]
        .filter(Boolean).join(' – ');
}
</script>

<template>
  <div class="space-y-5 py-6">
    <UiButton v-if="isEmployer" :to="{ name: 'employer.candidate-search', query: params }" icon="back" variant="ghost" size="sm">{{ t('candidate.ui.back-to-candidate-search') }}</UiButton>
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error && resumes.length === 0" state="error" :title="t('candidate.ui.profile-unavailable')" :message="error" />
    <template v-else-if="candidate">
      <UiCard variant="surface" as="header" class="p-6">
                <ProfileCover v-if="profile.cover_url" :src="profile.cover_url" />
        <div class="flex flex-wrap items-center gap-4">
          <UiAvatar :src="profile.avatar_url ?? profile.avatar ?? candidate.avatar_url" :name="candidate.name" size="xl" decorative />
          <div class="min-w-0 flex-1">
            <p v-if="profile.headline" class="text-sm font-semibold text-info">{{ profile.headline }}</p>
            <UiHeading as="h1" class="mt-1 text-page-title text-strong">{{ candidate.name }}</UiHeading>
          </div>
          <UiButton v-if="isEmployer" variant="secondary" :loading="savingFavorite" :aria-pressed="candidate.is_favorite" @click="toggleFavorite">
            <UiIcon name="favorites" size="button" />
            {{ t('employer.workspace.favoriteCandidate') }}
          </UiButton>
        </div>
        <p v-if="favoriteError" class="mt-2 text-sm text-danger" role="alert">{{ favoriteError }}</p>
        <p class="mt-2 text-sm text-secondary"><UiFlagLabel :code="candidate.country_code ?? profile.country" :label="[profile.city, profile.country, profile.qualification].filter(Boolean).join(' · ')" /></p>
        <p v-if="authoredProfession" class="mt-2 wrap-anywhere text-sm text-secondary">{{ authoredProfession }}</p>
        <p v-if="occupation" class="mt-2 wrap-anywhere text-sm text-secondary">{{ occupation }}</p>
        <p v-if="additionalOccupations" class="mt-1 wrap-anywhere text-sm text-secondary">{{ additionalOccupations }}</p>
        <RichTextContent v-if="profile.about_document || profile.about" :value="profile.about_document ?? profile.about" class="mt-4 text-secondary" />
        <p v-if="profile.experience_years" class="mt-4 text-sm text-secondary">{{ t('candidate.profile.experienceYears', undefined, { value1: (profile.experience_years) }) }}</p>
        <ul v-if="candidate.skills.length" class="mt-4 flex flex-wrap gap-2" :aria-label="t('common.ui.skills')">
          <li v-for="skill in candidate.skills" :key="skill.id" class="rounded-md bg-surface-muted px-2 py-1 text-sm text-secondary">{{ skill.name }}</li>
        </ul>
      </UiCard>

      <UiCard variant="surface" v-if="profile.achievements_document || profile.achievements" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.profile.achievements') }}</UiHeading>
        <RichTextContent :value="profile.achievements_document ?? profile.achievements" class="text-secondary" />
      </UiCard>

      <UiCard variant="surface" v-if="profile.recommendations_document || profile.recommendations" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.profile.recommendations') }}</UiHeading>
        <RichTextContent :value="profile.recommendations_document ?? profile.recommendations" class="text-secondary" />
      </UiCard>

      <UiCard variant="surface" v-if="Object.keys(preferences).length || searchStatus" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('navigation.candidate.preferences') }}</UiHeading>
        <dl class="grid gap-3 text-sm sm:grid-cols-2">
          <UiDescriptionItem v-if="searchStatus" class="only:col-span-full" icon="search" :label="t('candidate.ui.job-search-status')" term-class="text-muted">
              {{ t(searchStatus) }}
          </UiDescriptionItem>
          <UiDescriptionItem v-if="workFormats" class="only:col-span-full" icon="category" :label="t('common.ui.format')" term-class="text-muted">
              {{ workFormats }}
          </UiDescriptionItem>
          <UiDescriptionItem v-if="preferences.available_from" class="only:col-span-full" icon="verification" :label="t('candidate.ui.available-from')" term-class="text-muted">
              {{ formatDate(preferences.available_from, { dateStyle: 'medium' }, language.current) }}
          </UiDescriptionItem>
          <UiDescriptionItem v-if="preferences.minimum_salary != null || preferences.desired_salary != null" class="only:col-span-full" icon="salary" :label="t('candidate.ui.salary-expectations')" term-class="text-muted">
              {{ salaryPeriod ? `${salaryRange} / ${salaryPeriod}` : salaryRange }}
          </UiDescriptionItem>
          <UiDescriptionItem v-if="preferences.desired_positions?.length" class="only:col-span-full" icon="jobs" :label="t('candidate.ui.desired-positions')" term-class="text-muted">
              {{ preferences.desired_positions.join(', ') }}
          </UiDescriptionItem>
        </dl>
      </UiCard>

      <UiCard variant="surface" v-for="section in sections" :key="section.type" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ section.label }}</UiHeading>
        <ol class="space-y-4 border-l border-subtle pl-4">
          <li v-for="entry in section.rows" :key="entry.id" class="wrap-anywhere text-sm text-secondary">
            <UiHeading as="h3" class="font-semibold text-strong"><UiFlagLabel v-if="section.type === 'language'" :locale="entry.language_code ?? entry.language" :label="title(entry)" /><template v-else>{{ title(entry) }}</template></UiHeading>
            <p><UiFlagLabel :code="entry.country_code ?? entry.country" :label="[entry.company, entry.issuer, entry.specialty, entry.proficiency, entry.city, entry.country].filter(Boolean).join(' · ')" /></p>
            <p v-if="entry.type === 'work' && entry.catalog_labels">{{ workOccupation(entry) }}</p>
            <p v-if="entry.type === 'certificate' && entry.catalog_labels?.certification_id && entry.catalog_labels.certification_id !== title(entry)">
              {{ t('candidate.profile.catalogCertification') }} · {{ entry.catalog_labels.certification_id }}
            </p>
            <p v-if="entry.starts_at || entry.ends_at || entry.current || entry.ongoing" class="mt-1 text-muted">{{ period(entry) }}</p>
            <div v-if="entry.description_document || entry.description" class="ui-section-flow mt-2">
              <UiHeading as="h4" v-if="entry.type === 'work'" class="font-medium text-strong">{{ t('candidate.profile.description') }}</UiHeading>
              <RichTextContent :value="entry.description_document ?? entry.description" />
            </div>
            <div v-if="entry.duties_document || entry.duties" class="ui-section-flow mt-2">
              <UiHeading as="h4" class="font-medium text-strong">{{ t('candidate.profile.responsibilities') }}</UiHeading>
              <RichTextContent :value="entry.duties_document ?? entry.duties" />
            </div>
            <div v-if="entry.achievements_document || entry.achievements" class="ui-section-flow mt-2">
              <UiHeading as="h4" class="font-medium text-strong">{{ t('candidate.profile.achievements') }}</UiHeading>
              <RichTextContent :value="entry.achievements_document ?? entry.achievements" />
            </div>
            <UiLink v-if="safeUrl(entry.verification_url || entry.proof_url)" :href="entry.verification_url || entry.proof_url" purpose="reference" rel="noopener noreferrer" target="_blank">{{ t('candidate.ui.view-supporting-link') }}</UiLink>
          </li>
        </ol>
      </UiCard>

      <UiCard variant="surface" v-if="candidate.portfolio?.length" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.portfolio') }}</UiHeading>
        <ul class="grid gap-4" :class="{ 'sm:grid-cols-2': candidate.portfolio.length > 1 }">
          <li v-for="item in candidate.portfolio" :key="item.id" class="min-w-0 space-y-2 rounded-lg border border-subtle p-4 text-sm">
            <UiHeading as="h3" class="font-semibold text-strong">{{ item.details.title }}</UiHeading>
            <p v-if="item.details.completed_at" class="text-muted">{{ item.details.completed_at }}</p>
            <RichTextContent v-if="item.details.description_document || item.details.description"
              :value="item.details.description_document ?? item.details.description" class="text-secondary" />
            <ul class="space-y-2">
              <li v-if="safeUrl(item.details.project_url)"><UiButton :href="item.details.project_url" icon="website" variant="ghost" size="sm" target="_blank" rel="noopener noreferrer">{{ t('candidate.ui.project-website') }}</UiButton></li>
              <li v-if="safeUrl(item.details.repository_url)"><UiButton :href="item.details.repository_url" icon="external" variant="ghost" size="sm" target="_blank" rel="noopener noreferrer">{{ t('candidate.ui.repository') }}</UiButton></li>
              <li v-for="asset in item.assets" :key="asset.id"><UiLink :href="asset.url" purpose="reference" target="_blank" rel="noopener noreferrer" class="break-words">{{ asset.name }}</UiLink></li>
            </ul>
          </li>
        </ul>
      </UiCard>

      <UiCard variant="surface" v-if="candidate.email || Object.keys(candidate.contacts ?? {}).length" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.professional-contacts') }}</UiHeading>
        <ul class="space-y-2 wrap-anywhere text-sm text-secondary">
          <li v-if="candidate.email">{{ candidate.email }}</li>
          <template v-for="(value, key) in candidate.contacts" :key="key">
            <li v-if="value && typeof value === 'string'">
              <UiLink v-if="safeUrl(value)" :href="value" purpose="text" class="font-medium" rel="noopener noreferrer" target="_blank">{{ key }}</UiLink>
              <span v-else>{{ value }}</span>
            </li>
          </template>
        </ul>
      </UiCard>

      <UiCard variant="surface" v-if="candidate.interactions?.length" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.applications-to-your-company') }}</UiHeading>
        <ul class="space-y-2 text-sm text-secondary">
          <li v-for="application in candidate.interactions" :key="application.id" class="flex flex-wrap justify-between gap-2">
            <UiLink :to="{ name: 'employer.jobs.show', params: { id: application.job_id }, query: params }" purpose="record" class="font-medium">{{ application.job_title }}</UiLink>
            <span>{{ application.status }}</span>
          </li>
        </ul>
      </UiCard>

      <details v-if="canInvite" class="ui-surface p-5" @toggle="invitationOpen = $event.target.open">
        <summary class="cursor-pointer font-semibold text-strong">{{ t('candidate.ui.invite-to-apply') }}</summary>
        <CandidateInvitationForm v-if="invitationOpen" class="mt-4" :candidate-id="candidate.id" :company-id="params.company_id" />
      </details>

      <ReportContent target-type="candidate" :target-id="candidate.id" :company-id="Number(route.query.company_id) || null" />
    </template>
    <UiCard variant="surface" v-if="resumes.length" class="ui-section-flow p-5">
      <component :is="candidate ? 'h2' : 'h1'" class="font-semibold text-strong">{{ t('candidate.ui.shared-r-sum-s') }}</component>
      <ul class="space-y-3">
        <li v-for="document in resumes" :key="document.id" class="flex flex-wrap items-center justify-between gap-2 text-sm text-secondary">
          <UiFlagLabel :locale="document.language" :label="t('candidate.ui.value1-version-value2-value3', undefined, { value1: document.title, value2: document.version, value3: document.language })" />
          <UiButton :href="document.download_url" icon="download" variant="secondary" size="sm">{{ t('candidate.ui.download-r-sum') }}</UiButton>
        </li>
      </ul>
    </UiCard>
  </div>
</template>

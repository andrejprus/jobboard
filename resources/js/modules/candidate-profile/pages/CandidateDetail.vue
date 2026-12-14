<script setup>
import { useBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { listCandidateCardResumes, loadCandidateCard } from '@/modules/candidate-profile/api';
import { computed, inject, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/feedback/ReportContent.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { removeCandidateFavorite, saveCandidateFavorite } from '@/modules/recruitment/api/workspace';
import UiButton from '@/components/ui/UiButton.vue';
import CandidateInvitationForm from '../components/CandidateInvitationForm.vue';
import CandidatePublicHeader from '../components/CandidatePublicHeader.vue';
import CandidatePreferenceSummary from '../components/CandidatePreferenceSummary.vue';
import CandidateHistorySections from '../components/CandidateHistorySections.vue';
import CandidatePortfolio from '../components/CandidatePortfolio.vue';
import CandidateProfessionalContacts from '../components/CandidateProfessionalContacts.vue';
import CandidateSharedResumes from '../components/CandidateSharedResumes.vue';

const route = useRoute();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const candidate = ref(null);
useBreadcrumbs(items => ({
    items: candidate.value?.name
        ? [...items.slice(0, -1), { label: candidate.value.name, icon: 'candidate' }]
        : items,
}));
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
</script>

<template>
  <UiRegion class="space-y-5 pb-6">
    <UiButton v-if="isEmployer" :to="{ name: 'employer.candidate-search', query: params }" icon="back" variant="ghost" size="sm">{{ t('candidate.ui.back-to-candidate-search') }}</UiButton>
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error && resumes.length === 0" state="error" :title="t('candidate.ui.profile-unavailable')" :message="error" />
    <template v-else-if="candidate">
      <CandidatePublicHeader :candidate="candidate" :is-employer="isEmployer" :saving-favorite="savingFavorite"
          :favorite-error="favoriteError" @favorite="toggleFavorite" />

      <UiCard variant="surface" v-if="profile.achievements_document || profile.achievements" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.profile.achievements') }}</UiHeading>
        <RichTextContent :value="profile.achievements_document ?? profile.achievements" class="text-secondary" />
      </UiCard>

      <UiCard variant="surface" v-if="profile.recommendations_document || profile.recommendations" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.profile.recommendations') }}</UiHeading>
        <RichTextContent :value="profile.recommendations_document ?? profile.recommendations" class="text-secondary" />
      </UiCard>

      <CandidatePreferenceSummary :candidate="candidate" />

      <CandidateHistorySections :candidate="candidate" />

      <CandidatePortfolio v-if="candidate.portfolio?.length" :items="candidate.portfolio" />

      <CandidateProfessionalContacts :candidate="candidate" />

      <UiCard variant="surface" v-if="candidate.interactions?.length" class="ui-section-flow p-5">
        <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.applications-to-your-company') }}</UiHeading>
        <UiRecordList class="space-y-2 text-sm text-secondary" :items="candidate.interactions"
          item-class="flex flex-wrap justify-between gap-2" v-slot="{ item: application }">
          <UiLink :to="{ name: 'employer.jobs.show', params: { id: application.job_id }, query: params }" purpose="record" class="font-medium">{{ application.job_title }}</UiLink>
          <UiText as="span" inherit>{{ application.status }}</UiText>
        </UiRecordList>
      </UiCard>

      <UiDisclosure v-if="canInvite" class="ui-surface p-5" @toggle="invitationOpen = $event.target.open" :summary="t('candidate.ui.invite-to-apply')">
        <CandidateInvitationForm v-if="invitationOpen" class="mt-4" :candidate-id="candidate.id" :company-id="params.company_id" />
      </UiDisclosure>

      <ReportContent target-type="candidate" :target-id="candidate.id" :company-id="Number(route.query.company_id) || null" />
    </template>
    <CandidateSharedResumes v-if="resumes.length" :resumes="resumes" :heading="candidate ? 'h2' : 'h1'" />
  </UiRegion>
</template>

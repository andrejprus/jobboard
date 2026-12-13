<script setup>
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { matchCandidates } from '@/modules/recruitment/api';
import { computed, onScopeDispose, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import CandidateSummary from '@/components/candidates/CandidateSummary.vue';
import UiErrorState from '@/components/feedback/UiErrorState.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';

const route = useRoute();
const language = useLanguageStore();
const { text: uiText } = language;
const auth = useAuthStore();
const jobId = computed(() => route.params.id);
const criteria = ref(null);
const job = ref(null);
const candidates = ref([]);
const total = ref(0);
const currentPage = ref(1);
const lastPage = ref(1);
const criteriaLabels = {
    skills: 'common.ui.skills',
    occupation: 'candidate.search.profession',
    specialization: 'jobForm.taxonomy.specialization',
    required_certifications: 'jobForm.taxonomy.requiredCertifications',
    preferred_certifications: 'jobForm.taxonomy.preferredCertifications',
    experience: 'candidate.matching.criteria.experience',
    salary: 'candidate.matching.criteria.salary',
    work_format: 'jobs.ui.work-format',
    location: 'common.ui.location',
    education: 'candidate.records.section.education',
    language: 'candidate.settings.language',
};
const loading = ref(true);
const error = ref('');
let lookup;
let requestedPage = 1;

const fetchMatches = async (page = 1) => {
    lookup?.abort();
    const request = new AbortController();
    lookup = request;
    requestedPage = page;
    loading.value = true;
    error.value = '';
    try {
        const params = {};
        if (route.query.company_id) params.company_id = route.query.company_id;
        if (page > 1) params.page = page;
        const response = await matchCandidates(jobId.value, route.meta.cabinet === 'employer', { params, signal: request.signal });
        if (request.signal.aborted) return;
        criteria.value = response.data.criteria ?? null;
        job.value = response.data.job ?? null;
        candidates.value = response.data.candidates?.data ?? [];
        total.value = response.data.candidates?.total ?? candidates.value.length;
        currentPage.value = response.data.candidates?.current_page ?? 1;
        lastPage.value = response.data.candidates?.last_page ?? 1;
    } catch (e) {
        if (!request.signal.aborted) error.value = errorMessage(e, uiText('candidate.matching.loadError'));
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
};

watch([jobId, () => route.query.company_id, () => auth.user?.id, () => language.current], (next, previous) => {
    if (previous.length && next.slice(0, 3).every((part, index) => previous[index] === part)) {
        fetchMatches(requestedPage);
        return;
    }
    job.value = null;
    criteria.value = null;
    candidates.value = [];
    currentPage.value = 1;
    fetchMatches();
}, { immediate: true });
onScopeDispose(() => lookup?.abort());
</script>

<template>
    <div class="py-6">
        <UiHeading as="h1" class="text-page-title text-strong mb-2">{{ uiText('candidate.ui.candidate-matches-for-value1', undefined, { value1: (job?.title ?? uiText('candidate.matching.jobId', undefined, { id: jobId })) }) }}</UiHeading>
        <p class="mb-6 text-sm text-muted">
            {{ uiText('candidate.matching.rankingHint') }}
            <UiLink v-if="job?.slug" :to="{ name: 'job-details', params: { slug: job.slug } }" purpose="text" class="font-medium">{{ uiText('candidate.ui.view-job') }}</UiLink>
        </p>

        <p v-if="criteria?.listed_skills?.length" class="mb-4 wrap-anywhere text-sm text-secondary">
            {{ uiText('candidate.ui.listed-skills-value1', undefined, { value1: (criteria.listed_skills.map((skill) => skill.name).join(', ')) }) }}
        </p>

        <UiLoadingState v-if="loading && !job" layout="list" :label="uiText('candidate.ui.loading-matches')" />

        <UiErrorState v-else-if="error" :message="error" :action-label="language.text('jobs.search.retry')" @retry="fetchMatches(currentPage)" />

        <div v-else class="bg-surface shadow overflow-hidden sm:rounded-md" :aria-busy="loading || undefined">
            <UiLoadingState v-if="loading" layout="inline" class="px-4 py-2" :label="uiText('candidate.ui.loading-matches')" />
            <p v-if="lastPage === 1 && total > candidates.length" class="px-4 py-3 text-sm text-muted border-b border-subtle">{{ uiText('candidate.matching.resultLimit', undefined, { value1: (candidates.length), value2: (total) }) }}</p>
            <ul role="list" class="divide-y divide-subtle">
                <li v-for="candidate in candidates" :key="candidate.id" data-test="candidate">
                    <CandidateSummary :candidate="candidate" />
                    <details v-if="candidate.matching?.configured_criteria" class="mx-5 mb-4 rounded-md border border-subtle px-3 py-2 text-sm text-secondary">
                        <summary class="cursor-pointer font-semibold">
                            {{ uiText('candidate.ui.value1-value2-value3-measured', undefined, { value1: (candidate.matching.percent === null ? uiText('candidate.matching.insufficientEvidence') : uiText('candidate.matching.percentMeasured', undefined, { percent: candidate.matching.percent })), value2: (candidate.matching.measured_criteria), value3: (candidate.matching.configured_criteria) }) }}
                        </summary>
                        <dl class="mt-3 grid gap-2 sm:grid-cols-2">
                            <div v-for="(evidence, key) in candidate.matching.criteria" :key="key" class="min-w-0 wrap-anywhere">
                                <dt class="font-medium"><UiIcon name="filters" class="me-1" decorative /> {{ criteriaLabels[key] ? uiText(criteriaLabels[key]) : key }}</dt>
                                <dd>{{ evidence.score === null ? uiText('candidate.ui.needs-review') : `${Math.round(evidence.score * 100)}%` }}</dd>
                                <dd v-if="evidence.matched?.length" class="text-muted">{{ evidence.matched.join(', ') }}</dd>
                                <dd v-if="key === 'skills' && Array.isArray(evidence.required) && evidence.required.length" class="text-muted">
                                    {{ uiText('jobForm.ui.required-skills') }} · {{ evidence.required.join(', ') }}
                                </dd>
                                <dd v-if="key === 'skills' && evidence.preferred?.length" class="text-muted">
                                    {{ uiText('jobForm.ui.preferred-skills') }} · {{ evidence.preferred.join(', ') }}
                                </dd>
                                <dd v-if="evidence.related?.length" class="text-muted">
                                    {{ uiText('candidate.matching.criteria.relatedOccupation') }} · {{ evidence.related.join(', ') }}
                                </dd>
                            </div>
                        </dl>
                    </details>
                </li>
            </ul>
             <div v-if="candidates.length === 0" class="p-4 text-center text-muted">
                {{ uiText('candidate.matching.emptyHint') }}
            </div>
            <UiPagination class="p-4" :page="currentPage" :last-page="lastPage" :disabled="loading"
                :label="language.text('navigation.employer.candidate-search')"
                :previous-label="language.text('jobs.search.previous')" :next-label="language.text('jobs.search.next')"
                :page-label="(page) => language.text('jobs.search.page', undefined, { page, total: lastPage })"
                @change="fetchMatches" />
        </div>
    </div>
</template>

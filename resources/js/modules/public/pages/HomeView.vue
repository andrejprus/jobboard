<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUiStore } from '@/stores/platformUi';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import type { PublicHomeResponse } from '@/types/openapi.generated';
import HomeJobSearch from '../components/HomeJobSearch.vue';
import { loadPublicHome } from '../api';
import { publicDiscoveryLinks } from '../nav';

const auth = useAuthStore();
const platform = usePlatformUiStore();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;

const overview = shallowRef<PublicHomeResponse['data'] | null>(null);
const loading = ref(true);
const error = ref('');
const revision = ref(0);
const number = (value: number) => formatNumber(value, undefined, language.current);
const vacancies = (value: number) => t('home.jobsCount', undefined, { value1: number(value) });
const hiringCompanies = (value: number) => t('home.hiringCompaniesCount', undefined, { value1: number(value) });
const countryName = (country: string) => displayName(language.current, 'region', country);

watch([() => language.current, revision], async ([locale, attempt], [previousLocale], onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    if (locale !== previousLocale) overview.value = null;
    loading.value = true;
    error.value = '';
    try {
        const response = await loadPublicHome({ signal: request.signal, fresh: attempt > 0 });
        if (!request.signal.aborted) overview.value = response.data.data;
    } catch (reason) {
        if (!request.signal.aborted) {
            overview.value = null;
            error.value = errorMessage(reason, t('home.dataError'));
        }
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: true });

const sections = { faq: 'home-faq', candidate: 'home-candidate', employer: 'home-employer' };

function focusSection(section: unknown) {
    if (typeof section !== 'string' || !Object.hasOwn(sections, section)) return;
    const target = document.getElementById(sections[section as keyof typeof sections]);
    target?.focus({ preventScroll: true });
    target?.scrollIntoView?.({ block: 'start' });
}

onMounted(() => {
    if (!loading.value) focusSection(route.query.section);
});
watch([() => route.query.section, loading], ([section, pending]) => {
    if (!pending) focusSection(section);
}, { flush: 'post' });

const questions = computed(() => [
    { id: 'browse', label: t('home.faq.browseTitle'), content: t('home.faq.browseText') },
    { id: 'apply', label: t('home.faq.applyTitle'), content: t('home.faq.applyText') },
    { id: 'publish', label: t('home.faq.publishTitle'), content: t('home.faq.publishText') },
]);
</script>

<template>
    <div>
        <section class="border-b border-info-line bg-info-surface" aria-labelledby="home-title">
            <UiContainer size="page" class="grid items-end gap-5 py-8 sm:gap-6 sm:py-10 lg:grid-cols-3">
                <div class="min-w-0 lg:col-span-2">
                    <UiHeading id="home-title" as="h1" size="xl" class="wrap-anywhere">{{ t('home.title') }}</UiHeading>
                    <p class="mt-2 text-body text-secondary">{{ t('home.description') }}</p>
                </div>
                <HomeJobSearch class="lg:col-span-3 lg:row-start-2" />
                <ul v-if="overview || loading" role="list" class="home-job-totals text-caption text-secondary md:col-start-auto md:row-start-auto lg:col-start-3 lg:row-start-1" :aria-hidden="!overview || undefined">
                    <li class="home-job-total">
                        <UiIcon name="jobs" class="shrink-0 text-primary" />
                        <span v-if="overview">{{ vacancies(overview.total_jobs) }}</span>
                        <UiSkeleton v-else width="70%" />
                    </li>
                    <li class="home-job-total">
                        <UiIcon name="companies" class="shrink-0 text-primary" />
                        <span v-if="overview">{{ hiringCompanies(overview.total_hiring_companies) }}</span>
                        <UiSkeleton v-else width="70%" />
                    </li>
                </ul>
                <div class="flex flex-wrap gap-2 lg:col-span-3 lg:row-start-3">
                    <UiButton v-for="link in publicDiscoveryLinks" :key="link.to" :to="link.to" variant="ghost" size="sm">
                        {{ t(link.labelKey) }}
                        <template #trailing><UiIcon name="forward" /></template>
                    </UiButton>
                </div>
            </UiContainer>
        </section>

        <UiContainer size="page" class="space-y-10 py-8 sm:space-y-12 sm:py-10">
            <section aria-labelledby="home-latest">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <UiHeading id="home-latest" as="h2">{{ t('home.featuredJobs') }}</UiHeading>
                    <UiButton to="/jobs" variant="ghost">
                        {{ t('home.allJobs') }}
                        <template #trailing><UiIcon name="forward" /></template>
                    </UiButton>
                </div>
                <JobListSkeleton v-if="loading && !overview" :label="t('jobs.search.loading')" :columns="3" />
                <StateBlock v-else-if="error && !overview" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="revision++" />
                <JobList v-else-if="overview?.latest_jobs.length" :jobs="overview.latest_jobs" :columns="3" />
                <StateBlock v-else :title="t('home.noOpenJobs')" />
            </section>

            <template v-if="overview">
                <div v-if="(platform.settings.ui_home_categories && overview.categories.length) || overview.cities.length" class="grid items-start gap-6 lg:grid-cols-2">
                    <section v-if="platform.settings.ui_home_categories && overview.categories.length" class="ui-surface p-4 sm:p-5" aria-labelledby="home-categories">
                        <UiHeading id="home-categories" as="h2" class="mb-3">{{ t('home.categories') }}</UiHeading>
                        <ul role="list" class="divide-y divide-subtle">
                            <li v-for="category in overview.categories" :key="category.id">
                                <RouterLink :to="{ name: 'jobs', query: { category_id: category.id } }"
                                    class="workspace-action flex min-h-11 items-center gap-3 rounded-md py-2 hover:bg-surface-muted">
                                    <UiIcon name="jobs" class="text-info" />
                                    <span class="min-w-0 flex-1 wrap-anywhere font-semibold text-strong">{{ category.name }}</span>
                                    <span class="text-end text-caption text-secondary">{{ vacancies(category.jobs_count) }}</span>
                                </RouterLink>
                            </li>
                        </ul>
                    </section>

                    <section v-if="overview.cities.length" class="ui-surface p-4 sm:p-5" aria-labelledby="home-cities">
                        <UiHeading id="home-cities" as="h2" class="mb-3">{{ t('home.cities') }}</UiHeading>
                        <ul role="list" class="divide-y divide-subtle">
                            <li v-for="city in overview.cities" :key="JSON.stringify([city.country, city.name])">
                                <RouterLink :to="{ name: 'jobs', query: { city: city.name, country: city.country } }"
                                    class="workspace-action flex min-h-11 items-center gap-3 rounded-md py-2 hover:bg-surface-muted">
                                    <UiCountryFlag :code="city.country" />
                                    <span class="min-w-0 flex-1 wrap-anywhere font-semibold text-strong">
                                        {{ city.name }}<span class="font-normal text-muted">, {{ countryName(city.country) }}</span>
                                    </span>
                                    <span class="text-end text-caption text-secondary">{{ vacancies(city.jobs_count) }}</span>
                                </RouterLink>
                            </li>
                        </ul>
                    </section>
                </div>

                <section v-if="platform.settings.ui_home_companies && overview.companies.length" aria-labelledby="home-companies">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <UiHeading id="home-companies" as="h2">{{ t('home.companies') }}</UiHeading>
                        <UiButton to="/companies" variant="ghost">
                            {{ t('navigation.public.companies') }}
                            <template #trailing><UiIcon name="forward" /></template>
                        </UiButton>
                    </div>
                    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <li v-for="company in overview.companies" :key="company.id">
                            <RouterLink :to="{ name: 'company-details', params: { slug: company.slug } }"
                                class="flex h-full items-start gap-3 rounded-lg border border-subtle bg-surface p-4 hover:border-control">
                                <UiAvatar :name="company.name" :src="company.logo ?? ''" size="md" decorative />
                                <span class="min-w-0">
                                    <span class="block wrap-anywhere font-semibold text-strong">{{ company.name }}</span>
                                    <span class="block text-caption text-muted">{{ vacancies(company.jobs_count) }}</span>
                                </span>
                            </RouterLink>
                        </li>
                    </ul>
                </section>
            </template>

            <div class="grid gap-4 md:grid-cols-2">
                <section class="ui-surface space-y-3 p-5" aria-labelledby="home-candidate">
                    <UiIcon name="resume" size="primary" class="text-info" />
                    <UiHeading id="home-candidate" as="h2" tabindex="-1" class="scroll-mt-24">{{ t('home.candidateTitle') }}</UiHeading>
                    <p class="text-secondary">{{ t('home.candidateText') }}</p>
                    <UiButton :to="auth.isSeeker ? '/candidate/profile' : auth.isAuthenticated ? '/jobs' : '/register/candidate'" variant="secondary">
                        {{ t(auth.isSeeker ? 'navigation.candidate.profile' : auth.isAuthenticated ? 'navigation.browseJobs' : 'home.candidateAction') }}
                    </UiButton>
                </section>
                <section class="ui-surface space-y-3 p-5" aria-labelledby="home-employer">
                    <UiIcon name="companies" size="primary" class="text-info" />
                    <UiHeading id="home-employer" as="h2" tabindex="-1" class="scroll-mt-24">{{ t('home.employerTitle') }}</UiHeading>
                    <p class="text-secondary">{{ t('home.employerText') }}</p>
                    <UiButton :to="auth.isEmployer ? '/employer' : auth.isAuthenticated ? '/companies' : '/register/employer'" variant="secondary">
                        {{ t(auth.isEmployer ? 'navigation.workspace.employer' : auth.isAuthenticated ? 'navigation.public.companies' : 'home.employerAction') }}
                    </UiButton>
                </section>
            </div>

            <div class="grid gap-8 lg:grid-cols-2">
                <section aria-labelledby="home-guides">
                    <UiHeading id="home-guides" as="h2" class="mb-4">{{ t('home.guides') }}</UiHeading>
                    <article class="border-b border-subtle pb-4">
                        <UiHeading as="h3" size="sm">{{ t('home.guides.resumeTitle') }}</UiHeading>
                        <p class="mt-2 text-secondary">{{ t('home.guides.resumeText') }}</p>
                    </article>
                    <article class="pt-4">
                        <UiHeading as="h3" size="sm">{{ t('home.guides.jobTitle') }}</UiHeading>
                        <p class="mt-2 text-secondary">{{ t('home.guides.jobText') }}</p>
                    </article>
                </section>
                <section aria-labelledby="home-faq">
                    <UiHeading id="home-faq" as="h2" tabindex="-1" class="mb-4 scroll-mt-24">{{ t('home.faq.title') }}</UiHeading>
                    <UiAccordion :items="questions" />
                </section>
            </div>
        </UiContainer>
    </div>
</template>

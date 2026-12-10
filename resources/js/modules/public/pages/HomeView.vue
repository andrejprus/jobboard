<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import JobList from '@/modules/jobs/components/JobList.vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { PublicHomeResponse } from '@/types/openapi.generated';
import HomeJobSearch from '../components/HomeJobSearch.vue';
import { loadPublicHome } from '../api';

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;

const overview = shallowRef<PublicHomeResponse['data'] | null>(null);
const loading = ref(true);
const error = ref('');
const revision = ref(0);
const number = (value: number) => formatNumber(value, undefined, language.current);
const vacancies = (value: number) => t('home.jobsCount', undefined, { value1: number(value) });

watch([() => language.current, revision], async ([, attempt], _, onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    loading.value = true;
    error.value = '';
    try {
        const response = await loadPublicHome({ signal: request.signal, fresh: attempt > 0 });
        if (!request.signal.aborted) overview.value = response.data.data;
    } catch (reason) {
        if (!request.signal.aborted) error.value = errorMessage(reason, t('home.dataError'));
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: true });

const questions = computed(() => [
    { id: 'browse', label: t('home.faq.browseTitle'), content: t('home.faq.browseText') },
    { id: 'apply', label: t('home.faq.applyTitle'), content: t('home.faq.applyText') },
    { id: 'publish', label: t('home.faq.publishTitle'), content: t('home.faq.publishText') },
]);
</script>

<template>
    <div>
        <section class="border-b border-subtle bg-surface-muted" aria-labelledby="home-title">
            <UiContainer class="space-y-5 py-6 sm:py-8">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div class="min-w-0">
                        <UiHeading id="home-title" as="h1" size="xl" class="wrap-anywhere">{{ t('home.title') }}</UiHeading>
                        <p class="mt-2 text-body text-secondary">{{ t('home.description') }}</p>
                    </div>
                    <p v-if="overview" class="inline-flex items-center gap-2 text-caption font-medium text-secondary">
                        <UiIcon name="jobs" class="text-primary" />
                        {{ vacancies(overview.total_jobs) }}
                    </p>
                </div>
                <HomeJobSearch />
            </UiContainer>
        </section>

        <UiContainer class="space-y-10 py-8 sm:space-y-12 sm:py-10">
            <section aria-labelledby="home-latest">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <UiHeading id="home-latest" as="h2">{{ t('home.featuredJobs') }}</UiHeading>
                    <UiButton to="/jobs" variant="ghost">
                        {{ t('home.allJobs') }}
                        <template #trailing><UiIcon name="forward" /></template>
                    </UiButton>
                </div>
                <StateBlock v-if="loading && !overview" state="loading" />
                <StateBlock v-else-if="error && !overview" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="revision++" />
                <JobList v-else-if="overview?.latest_jobs.length" :jobs="overview.latest_jobs" :columns="3" />
                <StateBlock v-else :title="t('home.noOpenJobs')" />
            </section>

            <template v-if="overview">
                <section v-if="overview.categories.length" aria-labelledby="home-categories">
                    <UiHeading id="home-categories" as="h2" class="mb-4">{{ t('home.categories') }}</UiHeading>
                    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <li v-for="category in overview.categories" :key="category.id">
                            <RouterLink :to="{ name: 'jobs', query: { category_id: category.id } }"
                                class="flex h-full items-start gap-3 rounded-lg border border-subtle bg-surface p-4 hover:border-control">
                                <span class="rounded-md bg-info-surface p-2 text-info"><UiIcon name="jobs" size="navigation" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block wrap-anywhere font-semibold text-strong">{{ category.name }}</span>
                                    <span class="block text-caption text-muted">{{ vacancies(category.jobs_count) }}</span>
                                </span>
                                <UiIcon name="forward" class="mt-1 text-muted" />
                            </RouterLink>
                        </li>
                    </ul>
                </section>

                <section v-if="overview.companies.length" aria-labelledby="home-companies">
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

                <section v-if="overview.cities.length" aria-labelledby="home-cities">
                    <UiHeading id="home-cities" as="h2" class="mb-4">{{ t('home.cities') }}</UiHeading>
                    <ul class="flex flex-wrap gap-2">
                        <li v-for="city in overview.cities" :key="JSON.stringify([city.country, city.name])">
                            <RouterLink :to="{ name: 'jobs', query: { city: city.name, country: city.country } }"
                                class="workspace-action inline-flex max-w-full items-center gap-2 rounded-lg border border-subtle bg-surface px-3 py-2 text-caption hover:border-control">
                                <UiIcon name="location" class="text-info" />
                                <span class="wrap-anywhere font-semibold text-strong">{{ city.name }}<span class="font-normal text-muted">, {{ city.country }}</span></span>
                                <span class="sr-only">{{ vacancies(city.jobs_count) }}</span>
                                <span aria-hidden="true" class="rounded bg-canvas px-2 text-muted">{{ number(city.jobs_count) }}</span>
                            </RouterLink>
                        </li>
                    </ul>
                </section>
            </template>

            <div class="grid gap-4 md:grid-cols-2">
                <section class="ui-surface space-y-3 p-5" aria-labelledby="home-candidate">
                    <UiIcon name="resume" size="primary" class="text-info" />
                    <UiHeading id="home-candidate" as="h2">{{ t('home.candidateTitle') }}</UiHeading>
                    <p class="text-secondary">{{ t('home.candidateText') }}</p>
                    <UiButton :to="auth.isSeeker ? '/candidate/profile' : auth.isAuthenticated ? '/jobs' : '/register/candidate'" variant="secondary">
                        {{ t(auth.isSeeker ? 'navigation.candidate.profile' : auth.isAuthenticated ? 'navigation.browseJobs' : 'home.candidateAction') }}
                    </UiButton>
                </section>
                <section class="ui-surface space-y-3 p-5" aria-labelledby="home-employer">
                    <UiIcon name="companies" size="primary" class="text-info" />
                    <UiHeading id="home-employer" as="h2">{{ t('home.employerTitle') }}</UiHeading>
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
                    <UiHeading id="home-faq" as="h2" class="mb-4">{{ t('home.faq.title') }}</UiHeading>
                    <UiAccordion :items="questions" />
                </section>
            </div>
        </UiContainer>
    </div>
</template>

<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import { pagePath } from '../../../router/pagePath.ts';
import { computed, defineAsyncComponent, onMounted, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import type { PublicHomeResponse } from '@/types/openapi.generated';
import HomeJobSearch from '../components/HomeJobSearch.vue';
import { loadPublicHome } from '../api';
import { faqLink, publicDiscoveryLinks } from '../footerLinks';

const StateBlock = defineAsyncComponent(() => import('@/components/feedback/StateBlock.vue'));

const auth = useAuthStore();
const platform = usePlatformUi();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;

const overview = shallowRef<PublicHomeResponse['data'] | null>(null);
const hasCategories = computed(() => platform.settings.ui_home_categories && Boolean(overview.value?.categories.length));
const hasCities = computed(() => Boolean(overview.value?.cities.length));
const loading = ref(true);
const error = ref('');
const revision = ref(0);
const number = (value: number) => formatNumber(value, undefined, language.current);
const vacancies = (value: number) => t('home.jobsCount', undefined, { value1: number(value) });
const overviewStats = [
    { key: 'total_jobs', icon: 'jobs', label: 'home.jobsCount' },
    { key: 'total_hiring_companies', icon: 'companies', label: 'home.hiringCompaniesCount' },
] as const;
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

const sections = { candidate: 'home-candidate', employer: 'home-employer' };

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

</script>

<template>
    <div>
        <section class="home-hero border-b border-subtle bg-surface" aria-labelledby="home-title">
            <UiContainer size="page" class="grid gap-5 py-6 sm:gap-6 sm:py-12 lg:py-16">
                <header class="ui-section-flow sm:text-center">
                    <UiHeading id="home-title" as="h1" size="xl" class="text-balance wrap-anywhere">{{ t('home.title') }}</UiHeading>
                    <p class="text-pretty text-body text-secondary">{{ t('home.description') }}</p>
                </header>
                <HomeJobSearch />
                <div class="grid items-center gap-2 sm:grid-cols-2 sm:gap-4">
                    <ul v-if="overview || loading" role="list" class="grid grid-cols-2 gap-3 text-caption text-secondary" :aria-hidden="!overview || undefined">
                        <li v-for="stat in overviewStats" :key="stat.key" class="flex items-center gap-2 wrap-anywhere">
                            <UiIcon :name="stat.icon" class="shrink-0 text-muted" />
                            <span v-if="overview" class="tabular-nums">{{ t(stat.label, undefined, { value1: number(overview[stat.key]) }) }}</span>
                            <UiSkeleton v-else width="70%" />
                        </li>
                    </ul>
                    <div class="flex flex-wrap gap-x-4 sm:col-start-2 sm:justify-end">
                        <RouterLink v-for="link in publicDiscoveryLinks" :key="link.to" :to="link.to"
                            class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary underline-offset-4 hover:underline">
                            {{ t(link.labelKey) }} <UiIcon name="forward" size="inline" />
                        </RouterLink>
                    </div>
                </div>
            </UiContainer>
        </section>

        <UiContainer size="page" class="space-y-10 py-8 sm:space-y-12 sm:py-10">
            <section class="ui-section-flow" aria-labelledby="home-latest">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <UiHeading id="home-latest" as="h2">{{ t('home.featuredJobs') }}</UiHeading>
                    <UiButton :to="{ name: 'jobs' }" variant="ghost">
                        {{ t('home.allJobs') }}
                        <template #trailing><UiIcon name="forward" size="inline" /></template>
                    </UiButton>
                </div>
                <JobListSkeleton v-if="loading && !overview" :label="t('jobs.search.loading')" :columns="3" compact />
                <StateBlock v-else-if="error && !overview" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="revision++" />
                <JobList v-else-if="overview?.latest_jobs.length" :jobs="overview.latest_jobs" :columns="3" variant="compact" load-logos-when-visible />
                <StateBlock v-else :title="t('home.noOpenJobs')" />
            </section>

            <template v-if="overview">
                <div v-if="hasCategories || hasCities" class="grid items-start gap-6 border-y border-subtle py-6 lg:gap-10"
                    :class="{ 'lg:grid-cols-2': hasCategories && hasCities }">
                    <section v-if="hasCategories" class="ui-section-flow" aria-labelledby="home-categories">
                        <UiHeading id="home-categories" as="h2">{{ t('home.categories') }}</UiHeading>
                        <ul role="list" class="divide-y divide-subtle">
                            <li v-for="category in overview.categories" :key="category.id">
                                <RouterLink :to="{ name: 'jobs', query: { category_id: category.id } }"
                                    class="workspace-action flex min-h-11 items-center gap-3 rounded-md px-2 py-2 hover:bg-surface">
                                    <UiIcon :name="(category.icon ?? 'jobs') as IconName" size="category" class="shrink-0 text-info" />
                                    <span class="min-w-0 flex-1 wrap-anywhere font-semibold text-strong">{{ category.name }}</span>
                                    <span class="text-end text-caption text-secondary">{{ vacancies(category.jobs_count) }}</span>
                                </RouterLink>
                            </li>
                        </ul>
                    </section>

                    <section v-if="hasCities" class="ui-section-flow" aria-labelledby="home-cities">
                        <UiHeading id="home-cities" as="h2">{{ t('home.cities') }}</UiHeading>
                        <ul role="list" class="divide-y divide-subtle">
                            <li v-for="city in overview.cities" :key="JSON.stringify([city.country, city.name])">
                                <RouterLink :to="{ name: 'jobs', query: { city: city.name, country: city.country } }"
                                    class="workspace-action flex min-h-11 items-center gap-3 rounded-md px-2 py-2 hover:bg-surface">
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

                <section v-if="platform.settings.ui_home_companies && overview.companies.length" class="ui-section-flow" aria-labelledby="home-companies">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <UiHeading id="home-companies" as="h2">{{ t('home.companies') }}</UiHeading>
                        <UiButton icon="companies" :to="{ name: 'companies' }" variant="ghost">
                            {{ t('navigation.public.companies') }}
                        </UiButton>
                    </div>
                    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <li v-for="company in overview.companies" :key="company.id">
                            <RouterLink :to="{ name: 'company-details', params: { slug: company.slug } }"
                                class="flex h-full items-center gap-3 rounded-lg border border-subtle bg-surface p-4 hover:border-control">
                                <UiAvatar :name="company.name" :src="company.logo ?? ''" size="md" load-when-visible decorative />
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
                <UiCard variant="surface" class="space-y-3 p-5" aria-labelledby="home-candidate">
                    <UiIcon name="resume" size="primary" class="text-info" />
                    <UiHeading id="home-candidate" as="h2" tabindex="-1" class="scroll-mt-24">{{ t('home.candidateTitle') }}</UiHeading>
                    <p class="text-secondary">{{ t('home.candidateText') }}</p>
                    <UiButton :icon="auth.isSeeker ? 'profile' : auth.isAuthenticated ? 'jobs' : 'register'" :to="auth.isSeeker ? pagePath('candidate.profile') : auth.isAuthenticated ? pagePath('jobs') : pagePath('register-candidate')" variant="secondary">
                        {{ t(auth.isSeeker ? 'navigation.candidate.profile' : auth.isAuthenticated ? 'navigation.browseJobs' : 'home.candidateAction') }}
                    </UiButton>
                </UiCard>
                <UiCard variant="surface" class="space-y-3 p-5" aria-labelledby="home-employer">
                    <UiIcon name="companies" size="primary" class="text-info" />
                    <UiHeading id="home-employer" as="h2" tabindex="-1" class="scroll-mt-24">{{ t('home.employerTitle') }}</UiHeading>
                    <p class="text-secondary">{{ t('home.employerText') }}</p>
                    <UiButton :icon="auth.isEmployer ? 'dashboard' : auth.isAuthenticated ? 'companies' : 'register'" :to="auth.isEmployer ? pagePath('employer.dashboard') : auth.isAuthenticated ? pagePath('companies') : pagePath('register-employer')" variant="secondary">
                        {{ t(auth.isEmployer ? 'navigation.workspace.employer' : auth.isAuthenticated ? 'navigation.public.companies' : 'home.employerAction') }}
                    </UiButton>
                </UiCard>
            </div>

            <div class="grid gap-8 lg:grid-cols-2">
                <section class="ui-section-flow" aria-labelledby="home-guides">
                    <UiHeading id="home-guides" as="h2">{{ t('home.guides') }}</UiHeading>
                    <article class="ui-section-flow border-b border-subtle pb-4">
                        <UiHeading as="h3" size="sm">{{ t('home.guides.resumeTitle') }}</UiHeading>
                        <p class="text-secondary">{{ t('home.guides.resumeText') }}</p>
                    </article>
                    <article class="ui-section-flow">
                        <UiHeading as="h3" size="sm">{{ t('home.guides.jobTitle') }}</UiHeading>
                        <p class="text-secondary">{{ t('home.guides.jobText') }}</p>
                    </article>
                </section>
                <UiCard variant="surface" class="grid content-start gap-3 p-5" aria-labelledby="home-faq">
                    <UiHeading id="home-faq" as="h2">{{ t(faqLink.labelKey) }}</UiHeading>
                    <p class="text-secondary">{{ t('public.contact.faqHelp') }}</p>
                    <UiButton icon="help" :to="faqLink.to" variant="secondary" class="justify-self-start">{{ t('public.faq.open') }}</UiButton>
                </UiCard>
            </div>
        </UiContainer>
    </div>
</template>

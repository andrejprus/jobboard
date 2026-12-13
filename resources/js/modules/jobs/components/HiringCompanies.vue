<script setup lang="ts">
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import type { JobDiscoveryResponse } from '@/types/openapi.generated';

const props = defineProps<{ companies: JobDiscoveryResponse['data']['companies']; home?: boolean }>();
const language = useLanguageStore();
const { text: t } = language;
function vacancies(count: number) {
    return props.home
        ? t('home.jobsCount', undefined, { value1: formatNumber(count, undefined, language.current) })
        : t('jobs.search.total', undefined, { count });
}
</script>

<template>
    <section v-if="companies.length" class="ui-section-flow" :aria-labelledby="home ? 'home-companies' : 'job-discovery-companies'">
        <div v-if="home" class="flex flex-wrap items-center justify-between gap-2">
            <UiHeading id="home-companies" as="h2">{{ t('home.companies') }}</UiHeading>
            <UiButton icon="companies" :to="{ name: 'companies' }" variant="ghost">{{ t('navigation.public.companies') }}</UiButton>
        </div>
        <UiHeading v-else id="job-discovery-companies" as="h2">{{ t('home.companies') }}</UiHeading>
        <ul class="grid gap-3 sm:grid-cols-2" :class="home ? 'lg:grid-cols-4' : 'lg:grid-cols-3'" :role="home ? undefined : 'list'">
            <li v-for="company in companies" :key="company.id" :class="{ 'min-w-0': !home }">
                <UiLink purpose="record" variant="plain" :to="{ name: 'company-details', params: { slug: company.slug } }"
                    class="flex h-full items-center gap-3 rounded-lg p-4 hover:border-control"
                    :class="home ? 'border border-subtle bg-surface' : 'ui-surface'">
                    <UiAvatar :name="company.name" :src="company.logo ?? ''" :load-when-visible="home" decorative />
                    <span class="min-w-0" :class="{ 'space-y-1 wrap-anywhere': !home }">
                        <span class="block font-semibold text-strong" :class="{ 'wrap-anywhere': home }">{{ company.name }}</span>
                        <span class="block text-caption" :class="home ? 'text-muted' : 'text-secondary'">{{ vacancies(company.jobs_count) }}</span>
                        <UiStatusBadge v-if="!home && company.verified" status="verified" :label="t('common.status.verified')" :dot="false" />
                    </span>
                </UiLink>
            </li>
        </ul>
    </section>
</template>

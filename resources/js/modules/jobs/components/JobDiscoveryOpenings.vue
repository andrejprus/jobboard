<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { defineAsyncComponent } from 'vue';
import type { LocationQueryRaw } from 'vue-router';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobList from '@/components/jobs/JobList.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobDiscoveryResponse } from '@/types/openapi.generated';

const PartnerVacancies = defineAsyncComponent(() => import('./PartnerVacancies.vue'));
const UztVacancies = defineAsyncComponent(() => import('./UztVacancies.vue'));
defineProps<{ data: JobDiscoveryResponse['data']; entry: string | null; geography: boolean; jobSearch: LocationQueryRaw }>();

const { text: t } = useLanguageStore();
const jobCount = (value: number) => t('jobs.search.total', undefined, { count: value });
</script>

<template>
    <section v-if="data.latest_jobs.length" aria-labelledby="job-discovery-openings" class="ui-section-flow">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <UiHeading id="job-discovery-openings" as="h2">{{ t('home.featuredJobs') }}</UiHeading>
            <p v-if="data.jobs_count !== null" class="text-sm text-secondary">{{ jobCount(data.jobs_count) }}</p>
        </div>
        <JobList :jobs="data.latest_jobs" :columns="3" />
    </section>
    <section v-else-if="entry && !data.uzt?.total && !data.partners?.total" class="ui-section-flow" aria-labelledby="job-discovery-openings">
        <UiHeading id="job-discovery-openings" as="h2">{{ t('home.featuredJobs') }}</UiHeading>
        <StateBlock :title="t('jobs.discovery.emptyNode')">
            <template v-if="!geography" #action><UiButton icon="jobs" :to="{ name: 'jobs', query: jobSearch }" variant="secondary">{{ t('navigation.browseJobs') }}</UiButton></template>
        </StateBlock>
    </section>

    <UiRegion v-if="data.uzt?.data.length || data.partners?.data.length" layout="flow">
        <UztVacancies v-if="data.uzt?.data.length" :items="data.uzt.data" />
        <PartnerVacancies v-if="data.partners?.data.length" :items="data.partners.data" />
        <UiButton icon="jobs" :to="{ name: 'jobs', query: jobSearch }" variant="secondary">
            {{ t('navigation.browseJobs') }} · {{ jobCount(data.jobs_count ?? 0) }}
        </UiButton>
    </UiRegion>
</template>

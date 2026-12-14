<script setup lang="ts">
import { defineAsyncComponent } from 'vue';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import type { PublicHomeResponse } from '@/types/openapi.generated';

const PartnerVacancies = defineAsyncComponent(() => import('@/modules/jobs/components/PartnerVacancies.vue'));
const UztVacancies = defineAsyncComponent(() => import('@/modules/jobs/components/UztVacancies.vue'));
const StateBlock = defineAsyncComponent(() => import('@/components/feedback/StateBlock.vue'));

defineProps<{ overview: PublicHomeResponse['data'] | null; loading: boolean; error: string }>();
defineEmits<{ retry: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <section class="home-latest ui-section-flow" aria-labelledby="home-latest">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <UiHeading id="home-latest" as="h2">{{ t('home.featuredJobs') }}</UiHeading>
            <UiButton :to="{ name: 'jobs' }" icon="jobs" variant="ghost">{{ t('home.allJobs') }}</UiButton>
        </div>
        <JobListSkeleton v-if="loading && !overview" :label="t('jobs.search.loading')" :columns="3" compact />
        <StateBlock v-else-if="error && !overview" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="$emit('retry')" />
        <JobList v-else-if="overview?.latest_jobs.length" :jobs="overview.latest_jobs" :columns="3" variant="compact" load-logos-when-visible />
        <StateBlock v-else-if="!overview?.uzt?.data.length && !overview?.partners?.data.length" :title="t('home.noOpenJobs')" />
        <PartnerVacancies v-if="overview?.partners?.data.length" :items="overview.partners.data" />
        <UztVacancies v-if="overview?.uzt?.data.length" :items="overview.uzt.data" />
    </section>
</template>

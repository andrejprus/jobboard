<script setup lang="ts">
import { defineAsyncComponent, onBeforeUnmount, useTemplateRef, watch } from 'vue';
import type { SimilarJobsResponse } from '@/types/openapi.generated';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiHeading from '@/components/ui/UiHeading.vue';

const JobList = defineAsyncComponent(() => import('@/components/jobs/JobList.vue'));
defineProps<{ jobId: number; similar: SimilarJobsResponse['data']; similarError: string; similarPending: boolean }>();
defineEmits<{ retry: [] }>();

const { text: t } = useLanguageStore();
const similarAnchor = useTemplateRef<HTMLElement>('similarAnchor');
const similarReady = defineModel<boolean>('ready', { required: true });
onBeforeUnmount(() => { similarReady.value = false; });
const recommendationPreload = '320px';
watch(similarAnchor, (anchor, _, onCleanup) => {
    similarReady.value = false;
    if (!anchor) return;
    if (typeof IntersectionObserver !== 'function') {
        similarReady.value = true;
        return;
    }

    const observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        similarReady.value = true;
        observer.disconnect();
    }, { rootMargin: recommendationPreload });
    observer.observe(anchor);
    onCleanup(() => observer.disconnect());
}, { flush: 'post' });
</script>

<template>
  <div :key="jobId" ref="similarAnchor" data-test="job-related-anchor"></div>
  <section v-if="similar.length || similarError || similarPending" aria-labelledby="job-similar" class="space-y-3">
    <UiHeading as="h2" id="job-similar">{{ t('jobs.detail.similar') }}</UiHeading>
    <StateBlock v-if="similarPending" state="loading" layout="cards" />
    <StateBlock v-else-if="similarError" state="partial" :message="similarError" :action-label="t('jobs.search.retry')" @action="$emit('retry')" />
    <JobList v-else :jobs="similar" :columns="2" />
  </section>
</template>

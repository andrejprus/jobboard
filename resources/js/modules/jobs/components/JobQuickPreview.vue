<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { richTextPlain } from '@/components/forms/richTextContent';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { PublicJob } from '@/types/openapi.generated';
import { publicJobs } from '../api/publicJobs';
import { formatJobSalary, jobWorkLabels } from '../utils/jobPresentation';

const props = defineProps<{ slug: string }>();
const emit = defineEmits<{ close: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const heading = ref<HTMLElement>();
defineExpose({ focus: () => heading.value?.focus() });
const job = shallowRef<PublicJob>();
const pay = computed(() => formatJobSalary(job.value?.form?.salary, job.value?.salary_range, job.value?.currency, language.current, t));
const work = computed(() => jobWorkLabels(job.value?.type, job.value?.form?.work_format, t));
const error = ref('');
const pending = ref(true);
const retry = ref(0);
watch([() => props.slug, retry], async ([slug], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    job.value = undefined;
    error.value = '';
    pending.value = true;
    try {
        const response = await publicJobs.preview(slug, { signal: controller.signal, fresh: true });
        if (!controller.signal.aborted) job.value = response.data.data;
    } catch (reason) {
        if (!controller.signal.aborted) error.value = errorMessage(reason, t('jobs.store.detailsFailed'));
    } finally {
        if (!controller.signal.aborted) pending.value = false;
    }
}, { immediate: true });
</script>

<template>
    <aside class="job-quick-preview job-search-panel" aria-labelledby="job-preview-heading">
        <div class="flex items-start justify-between gap-2">
            <h2 id="job-preview-heading" ref="heading" tabindex="-1" class="text-card-title">{{ t('jobs.search.preview') }}</h2>
            <UiIconButton variant="ghost" size="sm" :label="t('common.ui.close')" @click="emit('close')"><UiIcon name="close" /></UiIconButton>
        </div>
        <StateBlock v-if="pending" state="loading" />
        <StateBlock v-else-if="error" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="retry += 1" />
        <div v-else-if="job" class="space-y-4 wrap-anywhere" aria-live="polite">
            <div>
                <h3 class="text-card-title">{{ job.title }}</h3>
                <p class="text-sm text-secondary">{{ job.company?.name }}</p>
            </div>
            <ul class="flex flex-wrap gap-2" role="list">
                <li v-if="job.location"><UiBadge :label="job.location">{{ job.location }}</UiBadge></li>
                <li v-for="label in work" :key="label"><UiBadge variant="info">{{ label }}</UiBadge></li>
                <li v-if="pay"><UiBadge variant="success">{{ pay }}</UiBadge></li>
            </ul>
            <p class="whitespace-pre-line text-sm text-secondary">{{ job.form?.summary || richTextPlain(job.form?.description || job.description).slice(0, 1200) }}</p>
            <UiButton :to="{ name: 'job-details', params: { slug: job.slug } }">{{ t('jobs.ui.view-details') }}</UiButton>
        </div>
    </aside>
</template>

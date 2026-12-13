<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import { computed, nextTick, ref, shallowRef, useId, watch } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import JobSalary from '@/components/jobs/JobSalary.vue';
import { richTextPlain } from '@/components/forms/richTextContent';
import { readFailure } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { PublicJob } from '@/types/openapi.generated';
import { publicJobs } from '../api/publicJobs';
import { asJobRecord, jobWorkLabels } from '../utils/jobPresentation';

const props = defineProps<{ slug: string; drawer: boolean }>();
const emit = defineEmits<{ close: []; ready: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const heading = ref<HTMLElement>();
const headingId = useId();
const title = computed(() => t('jobs.search.preview'));
const closeLabel = computed(() => t('common.ui.close'));
const surface = computed(() => props.drawer ? UiModal : 'aside');
const surfaceAttributes = computed(() => props.drawer
    ? { open: true, scrollable: true, size: 'lg', label: title.value, closeLabel: closeLabel.value }
    : { class: 'job-quick-preview job-search-panel', 'aria-labelledby': headingId, onKeydown: handleInlineKey });
watch([() => props.slug, heading], () => {
    if (!props.drawer) heading.value?.focus({ preventScroll: true });
}, { flush: 'post' });

const job = shallowRef<PublicJob>();
const country = computed(() => {
    const code = asJobRecord(job.value?.form?.location).country;
    return typeof code === 'string' && code ? code : job.value?.country;
});
const work = computed(() => jobWorkLabels(job.value?.type, job.value?.form?.work_format, t));
const error = ref('');
const errorState = ref('error');
const pending = ref(true);
const retry = ref(0);
watch([() => props.slug, retry, () => language.current], async ([slug], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    job.value = undefined;
    error.value = '';
    pending.value = true;
    try {
        const response = await publicJobs.preview(slug, { signal: controller.signal, fresh: true });
        if (!controller.signal.aborted) job.value = response.data.data;
    } catch (reason) {
        if (!controller.signal.aborted) {
            error.value = errorMessage(reason, t('jobs.store.detailsFailed'));
            errorState.value = readFailure(reason).state;
        }
    } finally {
        if (!controller.signal.aborted) {
            pending.value = false;
            await nextTick();
            emit('ready');
        }
    }
}, { immediate: true });

function handleInlineKey(event: KeyboardEvent) {
    if (event.key !== 'Escape') return;
    event.preventDefault();
    event.stopPropagation();
    emit('close');
}

function changeOpen(open: boolean) {
    if (!open) emit('close');
}
</script>

<template>
    <component :is="surface" v-bind="surfaceAttributes" @update:open="changeOpen">
        <template v-if="drawer" #header>
            <UiHeading as="h2" data-autofocus tabindex="-1">{{ title }}</UiHeading>
        </template>
        <div v-if="!drawer" class="flex items-start justify-between gap-2">
            <UiHeading as="h2" :id="headingId" :ref="el => { heading = el && '$el' in el ? el.$el : null }" tabindex="-1" class="text-card-title">{{ title }}</UiHeading>
            <UiIconButton variant="ghost" size="sm" :label="closeLabel" @click="emit('close')"><UiIcon name="close" /></UiIconButton>
        </div>
        <p class="sr-only" aria-live="polite">{{ job?.title }}</p>
        <StateBlock v-if="pending" state="loading" />
        <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="t('jobs.search.retry')" @action="retry += 1" />
        <div v-else-if="job" class="space-y-4 wrap-anywhere">
            <div>
                <UiHeading as="h3" class="text-card-title">{{ job.title }}</UiHeading>
                <p class="text-sm text-secondary">{{ job.company?.name }}</p>
            </div>
            <ul v-if="job.location || work.length" class="flex flex-wrap gap-2" role="list">
                <li v-if="job.location"><UiBadge><UiFlagLabel :code="country" :label="job.location" /></UiBadge></li>
                <li v-for="label in work" :key="label"><UiBadge variant="info">{{ label }}</UiBadge></li>
            </ul>
            <JobSalary :source="job.form?.salary" :legacy="job.salary_range" :currency="job.currency" compact />
            <p class="whitespace-pre-line text-sm text-secondary">{{ job.form?.summary || richTextPlain(job.form?.description || job.description).slice(0, 1200) }}</p>
            <UiButton icon="view" :to="{ name: 'job-details', params: { slug: job.slug } }">{{ t('jobs.ui.view-details') }}</UiButton>
        </div>
    </component>
</template>

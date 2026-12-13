<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { computed } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { card } from '@/composables/candidateWorkspace';

const props = defineProps({ guidance: Array });
const language = useLanguageStore();
const { text: t } = language;

const resumeSuggestions = {
    add_resume: 'candidate.dashboard.resume.add',
    choose_default: 'candidate.dashboard.resume.default',
    review_version: 'candidate.dashboard.resume.review',
    tailor_resume: 'candidate.dashboard.resume.tailor',
};
const resumeGuidance = computed(() => (props.guidance ?? []).filter((item) => Object.hasOwn(resumeSuggestions, item))
    .map((item) => resumeSuggestions[item]));
</script>

<template>
    <section :class="card">
        <UiRegion layout="toolbar">
            <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.dashboard.resume.heading') }}</UiHeading>
            <UiButton :to="{ name: 'candidate.resumes' }" icon="resume" variant="ghost" size="sm">{{ t('navigation.candidate.resumes') }}</UiButton>
        </UiRegion>
        <ul class="mt-3 list-disc space-y-1 ps-4 text-sm text-secondary">
            <li v-for="suggestion in resumeGuidance" :key="suggestion">{{ t(suggestion) }}</li>
        </ul>
    </section>
</template>

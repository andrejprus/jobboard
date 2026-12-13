<script setup>
import UiHeading from '@/components/ui/UiHeading.vue';
import { computed } from 'vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({ completion: Object });
const language = useLanguageStore();
const { text: t } = language;

const suggestions = {
    headline: { label: 'candidate.dashboard.completion.headline', section: 'professional' },
    summary: { label: 'candidate.dashboard.completion.summary', section: 'professional' },
    profession: { label: 'candidate.dashboard.completion.profession', section: 'professional' },
    skills: { label: 'candidate.dashboard.completion.skills', section: 'skill' },
    experience: { label: 'candidate.dashboard.completion.experience', section: 'work' },
    education: { label: 'candidate.dashboard.completion.education', section: 'education' },
    languages: { label: 'candidate.dashboard.completion.languages', section: 'language' },
    preferences: { label: 'candidate.dashboard.completion.preferences', section: 'preferences' },
    resume: { label: 'candidate.dashboard.completion.resume', section: 'resumes' },
};
const profileSuggestions = computed(() => (props.completion.missing ?? [])
    .filter((item) => Object.hasOwn(suggestions, item)).slice(0, 3).map((item) => suggestions[item]));
</script>

<template>
    <UiCard variant="muted" padding="lg" aria-labelledby="candidate-dashboard-completion">
        <UiProgress :value="completion.percent" :label="t('candidate.ui.profile-completeness')" show-value>
            <template #label><UiHeading as="h2" id="candidate-dashboard-completion" class="text-card-title text-strong">{{ t('candidate.ui.profile-completeness') }}</UiHeading></template>
        </UiProgress>
        <ul v-if="profileSuggestions.length" role="list" class="mt-3 space-y-1">
            <li v-for="suggestion in profileSuggestions" :key="suggestion.label">
                <UiButton :to="{ name: 'candidate.profile', query: { section: suggestion.section } }" icon="edit" variant="ghost" size="sm">{{ t(suggestion.label) }}</UiButton>
            </li>
        </ul>
        <p v-else class="mt-3 text-sm text-secondary">{{ t('candidate.ui.your-profile-is-complete') }}</p>
        <UiButton :to="{ name: 'candidate.profile', query: { focus: 'identity' } }" class="mt-4" variant="secondary">
            <UiIcon name="edit" size="button" />{{ t('candidate.ui.edit-profile') }}
        </UiButton>
    </UiCard>
</template>

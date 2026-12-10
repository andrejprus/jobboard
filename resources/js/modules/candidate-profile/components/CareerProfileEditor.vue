<script setup>
import { loadCandidateProfile } from '@/modules/candidate-profile/api';
import { useLanguageStore } from '@/stores/language';
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { button, card, primary, useCandidateResource } from '../../../composables/candidateWorkspace';
import CandidateIdentityForm from './editors/CandidateIdentityForm.vue';
import EntrySection from './editors/EntrySection.vue';
import { identitySections } from './editors/editorFields';

const route = useRoute();
const router = useRouter();
const careerSections = {
    work: 'settings.ui.work-history', education: 'candidate.profile.section.education',
    certificate: 'candidate.profile.section.certificates', skill: 'candidate.profile.section.skills',
    language: 'candidate.profile.section.languages', portfolio: 'candidate.profile.section.portfolio',
};
const sections = { ...identitySections, ...careerSections };
watch(() => route.query.section, (section) => {
    if (section === 'preferences') router.replace({ name: 'candidate.preferences' });
}, { immediate: true });
const current = computed(() => typeof route.query.section === 'string' && Object.hasOwn(sections, route.query.section) ? route.query.section : 'identity');
const { data, busy, error, refresh } = useCandidateResource(() => loadCandidateProfile());

const { text: uiText } = useLanguageStore();
</script>

<template>
    <div class="grid items-start gap-5 lg:layout-profile-editor">
        <aside :class="card" class="space-y-4">
            <div v-if="data?.completion" class="space-y-2">
                <label for="career-profile-completion" class="block text-sm font-semibold text-strong">
                    {{ uiText('candidate.ui.profile-completeness-value1', undefined, { value1: (data.completion.percent) }) }}
                </label>
                <progress id="career-profile-completion" :value="data.completion.percent" max="100" class="h-2 w-full" />
            </div>
            <nav :aria-label="uiText('candidate.ui.profile-sections')">
                <ul class="flex flex-wrap gap-2 lg:grid">
                    <li v-for="(label, section) in sections" :key="section">
                        <RouterLink :to="{ name: 'candidate.profile', query: section === 'identity' ? {} : { section } }"
                            :aria-current="current === section ? 'page' : undefined"
                            :class="current === section ? primary : button" class="w-full justify-start">{{ uiText(label) }}</RouterLink>
                    </li>
                </ul>
            </nav>
        </aside>

        <div class="min-w-0">
            <StateBlock v-if="busy && !data" state="loading" />
            <StateBlock v-else-if="error" state="error" :message="error" :action-label="uiText('jobs.search.retry')" @action="refresh()" />
            <template v-else-if="data?.profile">
                <CandidateIdentityForm v-if="Object.hasOwn(identitySections, current)" :key="current" :profile="data" :section="current" @saved="data = $event" />
                <EntrySection v-else-if="Object.hasOwn(careerSections, current)" :key="current" :type="current" :skills="data.skills" @saved="refresh()" />
            </template>
        </div>
    </div>
</template>

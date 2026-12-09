<script setup>
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StateBlock from '@/components/feedback/StateBlock.vue';
import candidateApi from '../api';
import { button, card, primary, useCandidateResource } from '../career';
import CandidateIdentityForm from './profile/CandidateIdentityForm.vue';
import EntrySection from './profile/EntrySection.vue';

const route = useRoute();
const router = useRouter();
const profileSections = { identity: 'Personal identity', professional: 'Professional profile', contact: 'Contacts and links', location: 'Location and localization' };
const careerSections = { work: 'Work history', education: 'Education', certificate: 'Certifications', skill: 'Skills', language: 'Languages', portfolio: 'Portfolio' };
const sections = { ...profileSections, ...careerSections };
watch(() => route.query.section, (section) => {
    if (section === 'preferences') router.replace({ name: 'candidate.preferences' });
}, { immediate: true });
const current = computed(() => typeof route.query.section === 'string' && Object.hasOwn(sections, route.query.section) ? route.query.section : 'identity');
const { data, busy, error, refresh } = useCandidateResource(() => candidateApi.get('/profile'));
</script>

<template>
    <div class="grid items-start gap-5 lg:grid-cols-[15rem_minmax(0,1fr)]">
        <aside :class="card" class="space-y-4">
            <div v-if="data?.completion" class="space-y-2">
                <label for="career-profile-completion" class="block text-sm font-semibold text-strong">
                    Profile completeness {{ data.completion.percent }}%
                </label>
                <progress id="career-profile-completion" :value="data.completion.percent" max="100" class="h-2 w-full" />
            </div>
            <nav aria-label="Profile sections">
                <ul class="flex flex-wrap gap-2 lg:grid">
                    <li v-for="(label, section) in sections" :key="section">
                        <RouterLink :to="{ name: 'candidate.profile', query: section === 'identity' ? {} : { section } }"
                            :aria-current="current === section ? 'page' : undefined"
                            :class="current === section ? primary : button" class="w-full justify-start">{{ label }}</RouterLink>
                    </li>
                </ul>
            </nav>
        </aside>

        <div class="min-w-0">
            <StateBlock v-if="busy && !data" state="loading" />
            <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
            <template v-else-if="data?.profile">
                <CandidateIdentityForm v-if="Object.hasOwn(profileSections, current)" :profile="data" :section="current" @saved="data = $event" />
                <EntrySection v-else-if="Object.hasOwn(careerSections, current)" :key="current" :type="current" :skills="data.skills" @saved="refresh()" />
            </template>
        </div>
    </div>
</template>

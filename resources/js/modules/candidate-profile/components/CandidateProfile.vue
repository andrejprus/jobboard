<script setup>
import { computed, defineAsyncComponent, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { loadCandidateProfile } from '@/modules/candidate-profile/api';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { card, useCandidateResource } from '@/composables/candidateWorkspace';
import CandidateProfileHeader from './CandidateProfileHeader.vue';
import CandidateIdentityForm from './editors/CandidateIdentityForm.vue';
import EntrySection from './editors/EntrySection.vue';
import { identitySections } from './editors/editorFields';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const careerSections = {
    work: 'settings.ui.work-history', education: 'candidate.profile.section.education',
    certificate: 'candidate.profile.section.certificates', skill: 'candidate.profile.section.skills',
    language: 'candidate.profile.section.languages', portfolio: 'candidate.profile.section.portfolio',
};
const accountSections = {
    resumes: 'navigation.candidate.resumes', preferences: 'navigation.candidate.preferences', privacy: 'navigation.candidate.privacy',
};
const ResumeManager = defineAsyncComponent(() => import('@/modules/resumes/components/ResumeManager.vue'));
const CandidatePreferencesEditor = defineAsyncComponent(() => import('@/modules/candidate-preferences/components/CandidatePreferencesEditor.vue'));
const CandidatePrivacyEditor = defineAsyncComponent(() => import('@/modules/settings/components/CandidatePrivacyEditor.vue'));
const sections = { ...identitySections, ...careerSections, ...accountSections };
const current = computed(() => typeof route.query.section === 'string' && Object.hasOwn(sections, route.query.section) ? route.query.section : 'identity');
const { data, busy, error, errorState, refresh } = useCandidateResource(() => loadCandidateProfile({ fresh: true }));
const { text: t } = useLanguageStore();
const firstNameId = 'candidate-profile-first_name';
const avatarRevision = ref(0);
const avatarSrc = computed(() => {
    const profile = data.value?.profile;
    const avatar = profile?.avatar_url ?? profile?.avatar ?? data.value?.avatar_url;
    if (!avatar || !avatarRevision.value) return avatar ?? undefined;
    const [url, query] = avatar.split('?', 2);
    const params = new URLSearchParams(query);
    params.set('v', String(avatarRevision.value));
    return `${url}?${params}`;
});

function saved(profile, photoChanged) {
    data.value = profile;
    if (!photoChanged) return;
    avatarRevision.value++;
    if (auth.user && auth.user.id === profile.id) {
        const avatar = avatarSrc.value ?? null;
        auth.setUser({ ...auth.user, avatar_url: avatar, avatar });
    }
}

async function edit() {
    if (current.value !== 'identity') {
        await router.push({ name: 'candidate.profile', query: { setup: route.query.setup } });
    }
    await nextTick();
    document.getElementById(firstNameId)?.focus();
}

watch([() => route.query.focus, busy, current], ([focus, loading, section]) => {
    if (focus === 'identity' && !loading && section === 'identity') {
        document.getElementById(firstNameId)?.focus();
    }
}, { flush: 'post' });
</script>

<template>
    <StateBlock v-if="busy && !data" state="loading" layout="detail" />
    <StateBlock v-else-if="error && !data" :state="errorState" :message="error" :action-label="t('common.retry')" @action="refresh()" />
    <div v-else-if="data" class="grid gap-5">
        <CandidateProfileHeader :data="data" :avatar-src="avatarSrc" @edit="edit" />
        <StateBlock v-if="error" state="error" :message="error" :action-label="t('common.retry')" @action="refresh()" />
        <div class="grid items-start gap-5 lg:layout-profile-editor">
            <nav :class="card" class="min-w-0" :aria-label="t('candidate.ui.profile-sections')">
                <ul class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-1">
                    <li v-for="(label, section) in sections" :key="section" class="min-w-0">
                        <UiButton :to="{ name: 'candidate.profile', query: { section: section === 'identity' ? undefined : section, setup: route.query.setup } }"
                            :aria-current="current === section ? 'page' : undefined"
                            :variant="current === section ? 'secondary' : 'ghost'" class="w-full justify-start whitespace-normal text-start wrap-anywhere" :class="{ 'bg-info-surface text-info': current === section }">
                            {{ t(label) }}
                        </UiButton>
                    </li>
                </ul>
            </nav>
            <div class="min-w-0">
                <CandidateIdentityForm v-if="Object.hasOwn(identitySections, current)" :key="current" :profile="data"
                    :section="current" :avatar-src="avatarSrc" @saved="saved" />
                <EntrySection v-else-if="Object.hasOwn(careerSections, current)" :key="current"
                    :type="current" :skills="data.skills" @saved="refresh()" />
                <ResumeManager v-else-if="current === 'resumes'" embedded @changed="refresh()" />
                <CandidatePreferencesEditor v-else-if="current === 'preferences'" embedded @saved="refresh()" />
                <CandidatePrivacyEditor v-else embedded />
            </div>
        </div>
    </div>
</template>

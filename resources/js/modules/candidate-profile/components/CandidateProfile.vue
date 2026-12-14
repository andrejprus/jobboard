<script setup>
import '../../../../scss/layouts/_candidate-records.scss';
import UiLink from '@/components/ui/UiLink.vue';
import { computed, defineAsyncComponent, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { loadCandidateProfile } from '@/modules/candidate-profile/api';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { card, useCandidateResource } from '@/composables/candidateWorkspace';
import CandidateProfileHeader from './CandidateProfileHeader.vue';
import CandidateIdentityForm from './editors/CandidateIdentityForm.vue';
import EntrySection from './editors/EntrySection.vue';
import { identitySections } from './editors/editorFields';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const careerSections = {
    work: { labelKey: 'settings.ui.work-history', icon: 'history' },
    education: { labelKey: 'candidate.profile.section.education', icon: 'education' },
    certificate: { labelKey: 'candidate.profile.section.certificates', icon: 'certificate' },
    skill: { labelKey: 'candidate.profile.section.skills', icon: 'skills' },
    language: { labelKey: 'candidate.profile.section.languages', icon: 'languages' },
    portfolio: { labelKey: 'candidate.profile.section.portfolio', icon: 'portfolio' },
};
const accountSections = {
    resumes: { labelKey: 'navigation.candidate.resumes', icon: 'resume' },
    preferences: { labelKey: 'navigation.candidate.preferences', icon: 'filters' },
    privacy: { labelKey: 'navigation.candidate.privacy', icon: 'privacy' },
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
const coverRevision = ref(0);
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
    if (photoChanged === 'cover') {
        coverRevision.value++;
        return;
    }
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
        <CandidateProfileHeader :data="data" :cover-revision="coverRevision" :avatar-src="avatarSrc" @edit="edit" />
        <StateBlock v-if="error" state="error" :message="error" :action-label="t('common.retry')" @action="refresh()" />
        <div class="grid items-start gap-5 lg:layout-profile-editor">
            <nav :class="card" class="min-w-0" :aria-label="t('candidate.ui.profile-sections')">
                <ul class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-1">
                    <li v-for="(item, section) in sections" :key="section" class="min-w-0">
                        <UiLink :to="{ name: 'candidate.profile', query: { section: section === 'identity' ? undefined : section, setup: route.query.setup } }"
                            purpose="reference" variant="plain" :aria-current-value="current === section ? 'page' : 'false'"
                            class="vertical-menu-item workspace-nav-link min-h-11 rounded-md px-3 py-2 text-sm">
                            <UiIcon :name="item.icon" size="navigation" />
                            <span class="min-w-0 wrap-anywhere">{{ t(item.labelKey) }}</span>
                        </UiLink>
                    </li>
                </ul>
            </nav>
            <div class="min-w-0">
                <CandidateIdentityForm v-if="Object.hasOwn(identitySections, current)" :key="current" :profile="data"
                    :section="current" :avatar-src="avatarSrc" @saved="saved" />
                <EntrySection v-else-if="Object.hasOwn(careerSections, current)" :key="current"
                    :type="current" :icon="careerSections[current].icon" :skills="data.skills" @saved="refresh()" />
                <ResumeManager v-else-if="current === 'resumes'" embedded @changed="refresh()" />
                <CandidatePreferencesEditor v-else-if="current === 'preferences'" embedded @saved="refresh()" />
                <CandidatePrivacyEditor v-else embedded />
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import AboutIntroduction from '../components/AboutIntroduction.vue';
import AboutGuideSection from '../components/AboutGuideSection.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';

const auth = useAuthStore();
const { text: t } = useLanguageStore();
</script>

<template>
    <UiRegion as="article" class="about-page" aria-labelledby="about-title">
        <AboutIntroduction />
        <UiRegion class="about-guide">
            <AboutGuideSection heading-id="about-candidate" icon="candidate" :title="t('home.candidateTitle')" :description="t('public.about.candidate')">
                <UiButton v-if="auth.isSeeker" icon="profile" variant="secondary" :to="{ name: 'candidate.profile' }">
                    {{ t('navigation.candidate.profile') }}
                </UiButton>
                <UiButton v-else-if="!auth.isAuthenticated" icon="register" variant="secondary" :to="{ name: 'register-candidate' }">
                    {{ t('home.candidateAction') }}
                </UiButton>
            </AboutGuideSection>
            <AboutGuideSection heading-id="about-employer" icon="companies" :title="t('home.employerTitle')" :description="t('public.about.employer')">
                <UiButton v-if="auth.isEmployer" icon="jobs" variant="secondary" :to="{ name: 'employer.dashboard' }">
                    {{ t('navigation.workspace.employer') }}
                </UiButton>
                <UiButton v-else-if="!auth.isAuthenticated" icon="companies" variant="secondary" :to="{ name: 'register-employer' }">
                    {{ t('home.employerAction') }}
                </UiButton>
            </AboutGuideSection>
            <AboutGuideSection heading-id="about-decisions" icon="security" :title="t('public.about.decisionsTitle')" :description="t('public.about.decisions')">
                <UiButton icon="privacy" variant="secondary" :to="{ name: 'privacy' }">{{ t('navigation.public.privacy') }}</UiButton>
            </AboutGuideSection>
        </UiRegion>

        <UiRegion as="section" class="about-support" aria-labelledby="about-support">
            <UiHeading as="h2" id="about-support">{{ t('public.about.supportTitle') }}</UiHeading>
            <UiButton icon="email" :to="{ name: 'contact' }">{{ t('navigation.public.contact') }}</UiButton>
        </UiRegion>
    </UiRegion>
</template>

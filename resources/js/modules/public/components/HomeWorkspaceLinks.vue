<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import { pagePath } from '../../../router/pagePath.ts';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';

const auth = useAuthStore();
const { text: t } = useLanguageStore();
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <UiCard variant="surface" class="space-y-3 p-5" aria-labelledby="home-candidate">
            <UiIcon name="resume" size="primary" class="text-info" />
            <UiHeading id="home-candidate" as="h2" tabindex="-1" class="scroll-mt-24">{{ t('home.candidateTitle') }}</UiHeading>
            <p class="text-secondary">{{ t('home.candidateText') }}</p>
            <UiButton :icon="auth.isSeeker ? 'profile' : auth.isAuthenticated ? 'jobs' : 'register'" :to="auth.isSeeker ? pagePath('candidate.profile') : auth.isAuthenticated ? pagePath('jobs') : pagePath('register-candidate')" variant="secondary">
                {{ t(auth.isSeeker ? 'navigation.candidate.profile' : auth.isAuthenticated ? 'navigation.browseJobs' : 'home.candidateAction') }}
            </UiButton>
        </UiCard>
        <UiCard variant="surface" class="space-y-3 p-5" aria-labelledby="home-employer">
            <UiIcon name="companies" size="primary" class="text-info" />
            <UiHeading id="home-employer" as="h2" tabindex="-1" class="scroll-mt-24">{{ t('home.employerTitle') }}</UiHeading>
            <p class="text-secondary">{{ t('home.employerText') }}</p>
            <UiButton :icon="auth.isEmployer ? 'dashboard' : auth.isAuthenticated ? 'companies' : 'register'" :to="auth.isEmployer ? pagePath('employer.dashboard') : auth.isAuthenticated ? pagePath('companies') : pagePath('register-employer')" variant="secondary">
                {{ t(auth.isEmployer ? 'navigation.workspace.employer' : auth.isAuthenticated ? 'navigation.public.companies' : 'home.employerAction') }}
            </UiButton>
        </UiCard>
    </div>
</template>

<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import { computed } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';

const auth = useAuthStore();
const { text: t } = useLanguageStore();
const panels = computed(() => [
    {
        id: 'home-candidate', icon: 'resume', title: 'home.candidateTitle', text: 'home.candidateText',
        action: auth.isSeeker
            ? { icon: 'profile', route: 'candidate.profile', label: 'navigation.candidate.profile' }
            : auth.isAuthenticated
                ? { icon: 'jobs', route: 'jobs', label: 'navigation.browseJobs' }
                : { icon: 'register', route: 'register-candidate', label: 'home.candidateAction' },
    },
    {
        id: 'home-employer', icon: 'companies', title: 'home.employerTitle', text: 'home.employerText',
        action: auth.isEmployer
            ? { icon: 'dashboard', route: 'employer.dashboard', label: 'navigation.workspace.employer' }
            : auth.isAuthenticated
                ? { icon: 'companies', route: 'companies', label: 'navigation.public.companies' }
                : { icon: 'register', route: 'register-employer', label: 'home.employerAction' },
    },
] as const);
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <UiCard v-for="panel in panels" :key="panel.id" variant="surface" class="flex flex-col items-start gap-3 p-5" :aria-labelledby="panel.id">
            <UiIcon :name="panel.icon" size="primary" class="text-info" />
            <UiHeading :id="panel.id" as="h2" tabindex="-1" class="scroll-mt-24">{{ t(panel.title) }}</UiHeading>
            <p class="text-secondary">{{ t(panel.text) }}</p>
            <UiButton :icon="panel.action.icon" :to="{ name: panel.action.route }" variant="secondary" class="mt-auto">
                {{ t(panel.action.label) }}
            </UiButton>
        </UiCard>
    </div>
</template>

<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import { useRoute } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import RegistrationDetails from './RegistrationDetails.vue';

const route = useRoute();
const { text: t } = useLanguageStore();
const roles = [
    {
        id: 'candidate', route: 'register-candidate', icon: 'candidates',
        title: 'auth.findJob', detail: 'auth.findJobDescription', action: 'auth.candidateTitle',
        requirements: 'auth.registration.candidateNeeds',
        benefits: ['auth.registration.candidateSearch', 'auth.registration.candidateResume', 'auth.registration.candidateProgress'],
    },
    {
        id: 'employer', route: 'register-employer', icon: 'companies',
        title: 'auth.hire', detail: 'auth.hireDescription', action: 'auth.employerTitle',
        requirements: 'auth.registration.employerNeeds',
        benefits: ['auth.registration.employerJobs', 'auth.registration.employerPipeline', 'auth.registration.employerTeam'],
    },
] as const;
</script>

<template>
  <div class="space-y-8 lg:space-y-10">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div class="ui-section-flow w-full sm:w-auto sm:flex-1">
        <div class="flex min-w-0 items-start gap-3">
          <UiIcon name="register" size="primary" class="mt-1 text-primary" />
          <UiHeading as="h1" size="xl" class="min-w-0 text-balance wrap-anywhere">{{ t('auth.registerTitle') }}</UiHeading>
        </div>
        <p class="text-secondary">{{ t('auth.registration.intro') }}</p>
      </div>
      <p class="text-sm text-secondary">
        {{ t('auth.alreadyRegistered') }}
        <UiLink purpose="text" :to="{ name: 'login', query: route.query }">{{ t('auth.signIn') }}</UiLink>
      </p>
    </header>

    <ul class="grid gap-4 md:grid-cols-2" role="list">
      <li v-for="role in roles" :key="role.id" class="min-w-0">
        <UiCard variant="surface" as="article" class="flex h-full min-w-0 flex-col gap-5 p-4 sm:p-6">
          <div class="flex items-start gap-3">
            <UiIcon :name="role.icon" size="navigation" class="mt-1 text-primary" />
            <div class="min-w-0 space-y-1 wrap-anywhere">
              <UiHeading as="h2" class="font-semibold">{{ t(role.title) }}</UiHeading>
              <p class="text-sm text-secondary">{{ t(role.detail) }}</p>
            </div>
          </div>

          <ul class="list-disc space-y-2 ps-5 text-sm text-secondary">
            <li v-for="benefit in role.benefits" :key="benefit">{{ t(benefit) }}</li>
          </ul>

          <div class="mt-auto space-y-1 border-t border-subtle pt-4 text-sm">
            <p class="font-semibold text-strong">{{ t('auth.registration.requirements') }}</p>
            <p class="text-secondary">{{ t(role.requirements) }}</p>
          </div>

          <UiButton :to="{ name: role.route, query: route.query }" class="max-w-full self-start">
            <span class="min-w-0 text-start font-semibold wrap-anywhere">{{ t(role.action) }}</span>
            <template #trailing><UiIcon name="forward" class="rtl:rotate-180" /></template>
          </UiButton>
        </UiCard>
      </li>
    </ul>

    <RegistrationDetails class="md:grid-cols-2" />
  </div>
</template>

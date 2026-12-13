<script setup lang="ts">
import { useRoute } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import roles from '../content/registration-roles.json';
import RegistrationDetails from './RegistrationDetails.vue';

const route = useRoute();
const { text: t } = useLanguageStore();
</script>

<template>
  <div class="registration-overview">
    <header class="registration-intro">
      <div>
        <div class="flex items-center gap-3">
          <span class="auth-panel-icon"><UiIcon name="register" size="primary" /></span>
          <UiHeading as="h1" size="xl" class="min-w-0 text-balance">{{ t('auth.registerTitle') }}</UiHeading>
        </div>
        <p class="mt-2 text-secondary">{{ t('auth.registration.intro') }}</p>
      </div>
      <div class="registration-signin">
        <span>{{ t('auth.alreadyRegistered') }}</span>
        <UiButton icon="login" variant="secondary" :to="{ name: 'login', query: route.query }">{{ t('auth.signIn') }}</UiButton>
      </div>
    </header>

    <div class="registration-choices">
      <UiCard v-for="role in roles" :key="role.id" variant="surface" class="registration-option"
        :data-role="role.id" :aria-labelledby="'choose-' + role.id">
        <div class="registration-pitch">
          <div class="min-w-0">
            <UiHeading as="h2" :id="'choose-' + role.id">{{ t(role.title) }}</UiHeading>
            <p class="mt-2 text-secondary">{{ t(role.detail) }}</p>
          </div>
          <div class="registration-art" aria-hidden="true">
            <span class="role-sheet">
              <UiIcon :name="role.id === 'candidate' ? 'profile' : 'companies'" size="category" />
            </span>
            <span class="role-emblem">
              <UiIcon :name="role.id === 'candidate' ? 'search' : 'candidates'" size="primary" />
            </span>
          </div>
        </div>
        <UiButton class="registration-start" size="lg" :to="{ name: role.route, query: route.query }">
          <span class="min-w-0 font-semibold">{{ t(role.action) }}</span>
          <template #trailing><UiIcon name="forward" size="navigation" class="rtl:rotate-180" /></template>
        </UiButton>
      </UiCard>

      <div v-for="role in roles" :key="'summary-' + role.id" class="registration-summary" :data-role="role.id">
        <UiHeading as="h3" class="role-label">{{ t(role.title) }}</UiHeading>
        <ul role="list" :aria-labelledby="'choose-' + role.id">
          <li v-for="benefit in role.benefits" :key="benefit">
            <UiIcon name="confirm" size="button" /><span>{{ t(benefit) }}</span>
          </li>
        </ul>
        <div class="registration-requirements">
          <p class="font-semibold text-strong">{{ t('auth.registration.requirements') }}</p>
          <p>{{ t(role.requirements) }}</p>
        </div>
      </div>
    </div>

    <RegistrationDetails class="registration-help" />
  </div>
</template>

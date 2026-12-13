<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();
const id = useId();
const open = ref<string[]>([]);
const steps = [
    { icon: 'email', title: 'auth.verifyEmail', detail: 'auth.registration.emailStep' },
    { icon: 'tasks', title: 'auth.registration.workspaceTitle', detail: 'auth.registration.workspaceStep' },
] as const;
const questions = computed(() => [
    { id: 'privacy', label: t('auth.registration.privacyQuestion'), content: t('auth.registration.privacyAnswer') },
    { id: 'company', label: t('auth.registration.companyQuestion'), content: t('auth.registration.companyAnswer') },
    { id: 'marketing', label: t('auth.registration.marketingQuestion'), content: t('auth.registration.marketingAnswer') },
]);
type Question = (typeof questions.value)[number];
</script>

<template>
  <div class="registration-details grid min-w-0 items-start gap-4">
    <UiCard class="registration-next" :aria-labelledby="`${id}-next`">
      <div class="space-y-4">
        <UiHeading as="h2" :id="`${id}-next`">{{ t('auth.registration.next') }}</UiHeading>
        <ol class="space-y-4" role="list">
          <li v-for="step in steps" :key="step.title" class="flex items-center gap-3">
            <span class="registration-step-icon"><UiIcon :name="step.icon" size="navigation" /></span>
            <div class="min-w-0 space-y-1 wrap-anywhere">
              <UiHeading as="h3" size="sm">{{ t(step.title) }}</UiHeading>
              <p class="text-sm text-secondary">{{ t(step.detail) }}</p>
            </div>
          </li>
        </ol>
      </div>
    </UiCard>

    <UiCard :aria-labelledby="`${id}-questions`">
      <div class="space-y-4">
        <UiHeading as="h2" :id="`${id}-questions`">{{ t('auth.registration.faqTitle') }}</UiHeading>
        <UiAccordion v-model="open" :items="questions" multiple class="faq-accordion text-sm text-secondary">
          <template #title="{ item }">
            <span class="faq-accordion__title wrap-anywhere">{{ (item as Question).label }}</span>
          </template>
        </UiAccordion>
        <UiButton icon="help" :to="{ name: 'faq' }" variant="secondary" size="sm">{{ t('public.faq.all') }}</UiButton>
      </div>
    </UiCard>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { faqLink } from '../footerLinks';

const auth = useAuthStore();
const { text: t } = useLanguageStore();
const links = computed(() => [
    { icon: 'help', label: faqLink.labelKey, description: 'public.contact.faqHelp', to: faqLink.to },
    {
        icon: 'password',
        ...(auth.isAuthenticated
            ? { label: 'auth.factor.security', description: 'public.contact.accountHelp', to: { name: 'account-security' } }
            : { label: 'auth.forgotPassword', description: 'public.contact.passwordHelp', to: { name: 'forgot-password' } }),
    },
    { icon: 'jobs', label: 'navigation.public.jobs', description: 'public.contact.reportHelp', to: { name: 'jobs' } },
] as const);
</script>

<template>
  <aside class="grid gap-5 rounded-lg border border-subtle bg-surface-muted p-4 sm:p-5" aria-labelledby="contact-help-title">
    <UiHeading as="h2" id="contact-help-title" class="wrap-anywhere">{{ t('public.contact.quickHelp') }}</UiHeading>
    <ul class="space-y-4" role="list">
      <li v-for="item in links" :key="item.label" class="ui-section-flow">
        <UiButton :to="item.to" :icon="item.icon" variant="secondary" size="sm" class="justify-self-start">{{ t(item.label) }}</UiButton>
        <p class="text-sm text-secondary wrap-anywhere">{{ t(item.description) }}</p>
      </li>
    </ul>
    <div class="grid gap-2 border-t border-subtle pt-4">
      <UiHeading as="h3" size="sm">{{ t('public.contact.nextTitle') }}</UiHeading>
      <p class="text-sm text-secondary">{{ t('public.contact.nextDescription') }}</p>
    </div>
  </aside>
</template>

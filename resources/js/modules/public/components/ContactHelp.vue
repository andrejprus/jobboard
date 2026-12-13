<script setup lang="ts">
import { computed } from 'vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import SupportTopics, { type SupportTopic } from './SupportTopics.vue';
import { faqLink } from '../footerLinks';

const auth = useAuthStore();
const { text: t } = useLanguageStore();
const links = computed<readonly SupportTopic[]>(() => [
    { ...faqLink, detail: 'public.contact.faqHelp', route: 'faq' },
    auth.isAuthenticated
        ? { icon: 'security', labelKey: 'auth.factor.security', detail: 'public.contact.accountHelp', route: 'account-security' }
        : { icon: 'password', labelKey: 'auth.forgotPassword', detail: 'public.contact.passwordHelp', route: 'forgot-password' },
    { icon: 'jobs', labelKey: 'navigation.public.jobs', detail: 'public.contact.reportHelp', route: 'jobs' },
]);
</script>

<template>
  <aside class="support-aside" aria-labelledby="contact-help-title">
    <UiCard variant="surface" class="support-panel" as="div">
      <UiHeading as="h2" id="contact-help-title" class="support-heading">
        <UiIcon name="help" size="primary" />{{ t('public.contact.quickHelp') }}
      </UiHeading>
      <SupportTopics :topics="links" compact />
    </UiCard>
    <div class="support-reply">
      <UiHeading as="h3" size="sm" class="support-heading">
        <UiIcon name="messages" size="navigation" />{{ t('public.contact.nextTitle') }}
      </UiHeading>
      <p>{{ t('public.contact.nextDescription') }}</p>
    </div>
  </aside>
</template>

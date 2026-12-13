<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import SupportTopics from '../components/SupportTopics.vue';
import SupportHeader from '../components/SupportHeader.vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';
import { legalDocuments, publicLinks } from '../nav';
import { accessibilityLink, cookieLink, faqLink, reportLink } from '../footerLinks';

const { text: t } = useLanguageStore();
const topics = [
    { ...faqLink, detail: 'public.faq.description', icon: 'help' },
    { ...publicLinks.contact, detail: 'public.contact.description', icon: 'email' },
    { ...reportLink, detail: 'public.support.reportDescription', icon: 'warning' },
    { ...accessibilityLink, detail: 'public.support.accessibilityDescription', icon: 'info' },
] as const;
</script>

<template>
  <UiRegion as="section" class="grid gap-6 py-8 sm:py-12" aria-labelledby="help-title">
    <SupportHeader heading-id="help-title" :title="t('navigation.footer.helpCenter')" :description="t('public.support.description')" />
    <SupportTopics :topics="topics" />
    <UiRegion class="flex flex-wrap gap-4">
      <UiButton v-for="link in [...legalDocuments, cookieLink]" :key="link.to" :to="link.to" :icon="link.icon" variant="secondary">{{ t(link.labelKey) }}</UiButton>
    </UiRegion>
  </UiRegion>
</template>

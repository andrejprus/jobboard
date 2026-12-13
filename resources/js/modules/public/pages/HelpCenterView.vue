<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import SupportTopics from '../components/SupportTopics.vue';
import SupportHeader from '../components/SupportHeader.vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { legalDocuments, publicLinks } from '../nav';
import { accessibilityLink, cookieLink, faqLink, reportLink } from '../footerLinks';

const { text: t } = useLanguageStore();
const topics = [
    { ...faqLink, route: 'faq', detail: 'public.faq.description' },
    { ...publicLinks.contact, route: 'contact', detail: 'public.contact.description' },
    { ...reportLink, route: 'report-content', detail: 'public.support.reportDescription' },
    { ...accessibilityLink, route: 'accessibility', detail: 'public.support.accessibilityDescription' },
] as const;
const documents = [...legalDocuments, { ...cookieLink, slug: 'cookies' }] as const;
</script>

<template>
  <UiRegion as="section" class="policy-page support-page py-8" aria-labelledby="help-title">
    <SupportHeader banner heading-id="help-title" icon="lucide:headset" :title="t('navigation.footer.helpCenter')" :description="t('public.support.description')" />
    <SupportTopics :topics="topics" />
    <UiRegion as="nav" class="support-documents" aria-labelledby="support-documents-title">
      <UiHeading as="h2" id="support-documents-title" class="support-heading" size="sm">
        <UiIcon name="document" size="navigation" />{{ t('public.documents.title') }}
      </UiHeading>
      <UiButton v-for="link in documents" :key="link.slug" :to="{ name: link.slug }" :icon="link.icon" variant="ghost">{{ t(link.labelKey) }}</UiButton>
    </UiRegion>
  </UiRegion>
</template>

<script setup>
import { useLanguageStore } from '@/stores/language';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { legalDocuments, publicLinks } from '../nav';
import { accessibilityLink, cookieLink, faqLink, reportLink } from '../footerLinks';

const { text: t } = useLanguageStore();
const topics = [
    { ...faqLink, detail: 'public.faq.description', icon: 'help' },
    { ...publicLinks.contact, detail: 'public.contact.description', icon: 'email' },
    { ...reportLink, detail: 'public.support.reportDescription', icon: 'warning' },
    { ...accessibilityLink, detail: 'public.support.accessibilityDescription', icon: 'info' },
];
</script>

<template>
  <section class="grid gap-6 py-8 sm:py-12" aria-labelledby="help-title">
    <header class="ui-section-flow wrap-anywhere">
      <UiHeading as="h1" id="help-title" size="xl">{{ t('navigation.footer.helpCenter') }}</UiHeading>
      <p class="text-secondary">{{ t('public.support.description') }}</p>
    </header>
    <ul class="divide-y divide-subtle border-y border-subtle" role="list">
      <li v-for="item in topics" :key="item.to" class="ui-section-flow py-4">
        <UiHeading as="h2" size="sm">
          <UiButton :to="item.to" :icon="item.icon" variant="secondary">{{ t(item.labelKey) }}</UiButton>
        </UiHeading>
        <p class="text-secondary wrap-anywhere">{{ t(item.detail) }}</p>
      </li>
    </ul>
    <div class="flex flex-wrap gap-4">
      <UiButton v-for="link in [...legalDocuments, cookieLink]" :key="link.to" :to="link.to" :icon="link.icon" variant="secondary">{{ t(link.labelKey) }}</UiButton>
    </div>
  </section>
</template>

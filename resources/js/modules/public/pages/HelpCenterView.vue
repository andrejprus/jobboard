<script setup>
import { useLanguageStore } from '@/stores/language';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiLink from '@/components/ui/UiLink.vue';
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
      <li v-for="item in topics" :key="item.to" class="flex items-start gap-4 py-4">
        <UiIcon :name="item.icon" class="shrink-0 text-primary" size="navigation" />
        <div class="ui-section-flow min-w-0 flex-1 wrap-anywhere">
          <UiHeading as="h2" size="sm"><UiLink :to="item.to">{{ t(item.labelKey) }}</UiLink></UiHeading>
          <p class="text-secondary">{{ t(item.detail) }}</p>
        </div>
      </li>
    </ul>
    <div class="flex flex-wrap gap-4">
      <UiLink v-for="link in [...legalDocuments, cookieLink]" :key="link.to" :to="link.to">{{ t(link.labelKey) }}</UiLink>
    </div>
  </section>
</template>

<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import { faqLink } from '../footerLinks';

const { text: t } = useLanguageStore();
</script>

<template>
    <div class="grid gap-8 lg:grid-cols-2">
        <section class="ui-section-flow" aria-labelledby="home-guides">
            <UiHeading id="home-guides" as="h2">{{ t('home.guides') }}</UiHeading>
            <article class="ui-section-flow border-b border-subtle pb-4">
                <UiHeading as="h3" size="sm">{{ t('home.guides.resumeTitle') }}</UiHeading>
                <p class="text-secondary">{{ t('home.guides.resumeText') }}</p>
            </article>
            <article class="ui-section-flow">
                <UiHeading as="h3" size="sm">{{ t('home.guides.jobTitle') }}</UiHeading>
                <p class="text-secondary">{{ t('home.guides.jobText') }}</p>
            </article>
        </section>
        <UiCard variant="surface" class="grid content-start gap-3 p-5" aria-labelledby="home-faq">
            <UiHeading id="home-faq" as="h2">{{ t(faqLink.labelKey) }}</UiHeading>
            <p class="text-secondary">{{ t('public.contact.faqHelp') }}</p>
            <UiButton icon="help" :to="faqLink.to" variant="secondary" class="justify-self-start">{{ t('public.faq.open') }}</UiButton>
        </UiCard>
    </div>
</template>

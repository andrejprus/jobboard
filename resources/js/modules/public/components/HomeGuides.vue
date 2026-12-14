<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import { faqLink } from '../footerLinks';

const { text: t } = useLanguageStore();
const guides = [
    { icon: 'lucide:file-check-2', title: 'home.guides.resumeTitle', body: 'home.guides.resumeText' },
    { icon: 'lucide:clipboard-list', title: 'home.guides.jobTitle', body: 'home.guides.jobText' },
] as const;
</script>

<template>
    <UiCard variant="surface" class="home-guides" aria-labelledby="home-guides">
        <UiHeading id="home-guides" as="h2">{{ t('home.guides') }}</UiHeading>
        <div class="home-pair">
            <article v-for="guide in guides" :key="guide.title" class="home-tip">
                <UiIcon :name="guide.icon" size="primary" />
                <div>
                    <UiHeading as="h3">{{ t(guide.title) }}</UiHeading>
                    <p class="mt-2 text-secondary">{{ t(guide.body) }}</p>
                </div>
            </article>
        </div>
        <section class="home-guides-faq" aria-labelledby="home-faq">
            <div>
                <UiHeading id="home-faq" as="h3">{{ t(faqLink.labelKey) }}</UiHeading>
                <p class="mt-1 text-secondary">{{ t('public.contact.faqHelp') }}</p>
            </div>
            <UiButton icon="help" :to="faqLink.to" variant="secondary">{{ t('public.faq.open') }}</UiButton>
        </section>
    </UiCard>
</template>

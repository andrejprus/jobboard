<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();
</script>

<template>
    <header class="about-introduction">
        <div class="ui-section-flow">
            <UiHeading as="h1" size="xl" id="about-title">{{ t('navigation.public.about') }}</UiHeading>
            <p class="about-lead">{{ t('public.about.intro') }}</p>
            <p class="text-secondary">{{ t('public.about.body') }}</p>
            <div class="about-actions">
                <UiButton icon="jobs" :to="{ name: 'jobs' }">{{ t('navigation.public.jobs') }}</UiButton>
                <UiButton icon="companies" :to="{ name: 'companies' }" variant="secondary">{{ t('navigation.public.companies') }}</UiButton>
            </div>
        </div>
        <div class="about-illustration" aria-hidden="true">
            <span><UiIcon name="resume" size="category" /></span>
            <span><UiIcon name="lucide:handshake" size="empty" :stroke="1.5" /></span>
            <span><UiIcon name="companies" size="category" /></span>
        </div>
    </header>
</template>

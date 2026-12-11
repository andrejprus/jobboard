<script setup>
import { useLanguageStore } from '@/stores/language';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section class="grid gap-6 py-8 sm:py-12" aria-labelledby="about-title">
    <header class="ui-section-flow">
      <UiHeading as="h1" size="xl" id="about-title">{{ uiText('navigation.public.about') }}</UiHeading>
      <div class="space-y-4 wrap-anywhere text-secondary">
        <p>{{ uiText('public.about.intro') }}</p>
        <p>{{ uiText('public.about.body') }}</p>
      </div>
    </header>
    <div class="flex flex-wrap gap-3">
      <UiButton icon="jobs" :to="{ name: 'jobs' }">{{ uiText('navigation.public.jobs') }}</UiButton>
      <UiButton icon="email" :to="{ name: 'contact' }" variant="secondary">{{ uiText('navigation.public.contact') }}</UiButton>
    </div>
  </section>
</template>

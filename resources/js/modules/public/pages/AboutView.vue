<script setup>
import { useLanguageStore } from '@/stores/language';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';

const { text: uiText } = useLanguageStore();
</script>

<template>
  <UiContainer as="section" size="md" class="space-y-6 py-8 sm:py-12" aria-labelledby="about-title">
    <UiHeading as="h1" size="xl" id="about-title">{{ uiText('navigation.public.about') }}</UiHeading>
    <div class="max-w-2xl space-y-4 text-secondary">
      <p>{{ uiText('public.about.intro') }}</p>
      <p>{{ uiText('public.about.body') }}</p>
    </div>
    <div class="flex flex-wrap gap-3">
      <UiButton :to="{ name: 'jobs' }">{{ uiText('navigation.public.jobs') }}</UiButton>
      <UiButton :to="{ name: 'contact' }" variant="secondary">{{ uiText('navigation.public.contact') }}</UiButton>
    </div>
  </UiContainer>
</template>

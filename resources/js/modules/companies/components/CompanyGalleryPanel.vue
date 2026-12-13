<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import { computed } from 'vue';
import MediaGallery from '@/components/data-display/MediaGallery.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({ gallery: Array, synthetic: Boolean });
const language = useLanguageStore();
const label = (key) => language.text(`company.public.${key}`);
const galleryNotes = computed(() => props.gallery.filter((image) => image.caption || image.description));
</script>

<template>
    <section class="ui-section-flow py-4">
      <UiHeading as="h2" size="md">{{ label('gallery') }}</UiHeading>
      <MediaGallery :images="gallery" :title="label('gallery')" :synthetic="synthetic" />
      <ul v-if="galleryNotes.length" class="grid gap-3 sm:grid-cols-2 sm:[&>:last-child:nth-child(odd)]:col-span-full">
        <UiCard variant="surface" as="li" v-for="image in galleryNotes" :key="image.url" class="ui-section-flow content-start p-4">
          <UiHeading v-if="image.title" as="h3" size="sm">{{ image.title }}</UiHeading>
          <p class="whitespace-pre-line text-secondary wrap-anywhere">{{ image.caption || image.description }}</p>
        </UiCard>
      </ul>
    </section>
</template>

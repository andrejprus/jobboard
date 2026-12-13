<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import MediaGallery from '@/components/data-display/MediaGallery.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({ company: Object, narrativeFields: Array, officeGallery: Array });
const language = useLanguageStore();
const label = (key) => language.text(`company.public.${key}`);
const profile = computed(() => props.company?.profile ?? {});
</script>

<template>
    <section class="grid min-w-0 gap-5 py-4">
      <UiRegion layout="flow">
        <UiHeading as="h2" size="md">{{ label('about') }}</UiHeading>
        <RichTextContent v-if="company.description" :value="company.description_document ?? company.description"
          class="wrap-anywhere text-body text-secondary" />
      </UiRegion>
      <div v-if="narrativeFields.length" class="grid gap-4 sm:gap-5 md:grid-cols-2 md:[&>:last-child:nth-child(odd)]:col-span-full">
        <UiCard variant="surface" v-for="item in narrativeFields" :key="item.field" class="ui-section-flow content-start p-4 sm:p-5">
          <UiHeading as="h3" size="sm" class="flex items-center gap-2">
            <UiIcon :name="item.icon" size="navigation" class="shrink-0 text-primary" />
            {{ label(`field.${item.field}`) }}
          </UiHeading>
          <RichTextContent :value="profile[`${item.field}_document`] ?? profile[item.field]" class="wrap-anywhere text-secondary" />
        </UiCard>
      </div>
      <UiRegion as="section" v-if="officeGallery.length" layout="flow">
        <UiHeading as="h3" size="sm">{{ label('officePhotos') }}</UiHeading>
        <MediaGallery :images="officeGallery"
          :title="label('officePhotos')" :synthetic="company.demonstration" />
      </UiRegion>
    </section>
</template>

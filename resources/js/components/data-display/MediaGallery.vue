<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { imageVariant } from './imageVariants';
import UiImage from './UiImage.vue';
import UiModal from '@/components/overlays/UiModal.vue';

type GalleryImage = {
    url: string;
    alt?: string;
    width?: number;
    height?: number;
    focal_x?: number | null;
    focal_y?: number | null;
    credit?: { name: string; source_url: string; license: string; license_url: string };
};

const props = defineProps<{ images: GalleryImage[]; title: string; synthetic?: boolean; featured?: boolean }>();
const { text: t } = useLanguageStore();
const active = ref<number | null>(null);
const selection = computed(() => active.value === null ? null : props.images[active.value]);

function showImage(index: number, event: MouseEvent) {
    if (event.currentTarget instanceof HTMLButtonElement) event.currentTarget.focus({ preventScroll: true });
    active.value = index;
}

function imageSources(item: GalleryImage) {
    if (!item.width) return { src: imageVariant(item.url, 480) };
    const widths = [160, 256, 320, 480, 768].filter((width) => width < (item.width ?? 0));
    if (!widths.length || imageVariant(item.url, widths[0]) === item.url) return { src: item.url };
    return {
        src: imageVariant(item.url, widths[0]),
        srcset: [...widths.map((width) => `${imageVariant(item.url, width)} ${width}w`), `${item.url} ${item.width}w`].join(', '),
        sizes: props.images.length === 1 ? '(min-width: 64rem) 70vw, 100vw' : '(min-width: 64rem) 30vw, (min-width: 40rem) 48vw, 100vw',
    };
}
const label = (item: GalleryImage, index: number) => item.alt || t('media.imageNumber', undefined, { number: index + 1 });
watch(() => props.images.map((image) => image.url).join('\0'), () => { active.value = null; });
</script>

<template>
    <figure v-if="images.length" data-test="media-gallery" class="space-y-2">
        <ul class="grid gap-3" :class="{ 'sm:grid-cols-2 lg:grid-cols-3': images.length > 1 }" role="list">
            <li v-for="(image, index) in images" :key="image.url">
                <UiButton unstyled type="button" class="block w-full rounded-lg text-start" :aria-label="label(image, index)" @click="showImage(index, $event)">
                    <UiIcon name="view" size="inline" /> <UiImage v-bind="imageSources(image)" alt="" :width="image.width ?? 480" :height="image.height ?? 270"
                        :focal-x="image.focal_x ?? undefined" :focal-y="image.focal_y ?? undefined"
                        :aspect-ratio="featured && image.credit ? undefined : '16/9'"
                        :loading="featured && index === 0 ? 'eager' : 'lazy'" />
                </UiButton>
            </li>
        </ul>
        <figcaption v-if="synthetic || images[0]?.credit" class="text-sm text-secondary">
            <span v-if="synthetic" class="block">{{ t('media.synthetic') }}</span>
            <template v-if="images[0]?.credit">
                <UiLink purpose="reference" :href="images[0].credit.source_url" target="_blank" rel="noopener noreferrer">{{ images[0].credit.name }}</UiLink>
                <span> · </span>
                <UiLink purpose="reference" :href="images[0].credit.license_url" target="_blank" rel="noopener noreferrer">{{ images[0].credit.license }}</UiLink>
                <span> · {{ t('media.imageAdaptation') }}</span>
            </template>
        </figcaption>
        <UiModal :open="selection !== null" :title="title" size="lg" @update:open="active = null">
            <UiImage v-if="selection" :src="selection.url" :alt="label(selection, active ?? 0)"
                :width="selection.width" :height="selection.height" fit="contain" loading="eager" />
        </UiModal>
    </figure>
</template>

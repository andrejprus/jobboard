<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { imageVariant } from './imageVariants';

const namedSizes = { sm: 32, md: 40, lg: 64, xl: 96, '2xl': 128 } as const;
const pixelSizes = [24, 32, 40, 48, 64, 96, 128, 160] as const;
type PixelSize = typeof pixelSizes[number];

const props = withDefaults(defineProps<{
    name?: string | null;
    src?: string | null;
    size?: keyof typeof namedSizes | PixelSize | `${PixelSize}`;
    initials?: string;
    decorative?: boolean;
    loadWhenVisible?: boolean;
}>(), { size: 'md' });

const failed = ref(false);
const avatar = useTemplateRef<HTMLElement>('avatar');
const isVisible = ref(!props.loadWhenVisible || typeof IntersectionObserver !== 'function');
let observer: IntersectionObserver | undefined;
onMounted(() => {
    if (isVisible.value || !avatar.value) return;
    observer = new IntersectionObserver(([entry]) => {
        if (!entry?.isIntersecting) return;
        isVisible.value = true;
        observer?.disconnect();
    });
    observer.observe(avatar.value);
});
onUnmounted(() => observer?.disconnect());

const sizePixels = computed(() => {
    const size = props.size;
    if (Object.hasOwn(namedSizes, size)) return namedSizes[size as keyof typeof namedSizes];
    return pixelSizes.find((pixels) => String(pixels) === String(size)) ?? namedSizes.md;
});
const source = computed(() => imageVariant(props.src ?? '', sizePixels.value));
const double = computed(() => imageVariant(props.src ?? '', sizePixels.value * 2));
watch(source, () => { failed.value = false; });
const monogram = computed(() => props.initials || (props.name ?? '').trim().split(/\s+/u).slice(0, 2).map((part) => [...part][0]).join('').toLocaleUpperCase());
</script>

<template>
  <span ref="avatar" class="ui-avatar" :data-size="size" :aria-hidden="decorative || undefined" :role="!decorative && name ? 'img' : undefined" :aria-label="!decorative && name ? name : undefined">
    <img v-if="source && !failed && isVisible" :key="source" :width="sizePixels" :height="sizePixels" alt="" loading="lazy" decoding="async"
      :srcset="source !== double ? `${source} 1x, ${double} 2x` : undefined" :src="source" @error="failed = true">
    <span v-else aria-hidden="true"><slot>{{ monogram }}</slot></span>
  </span>
</template>

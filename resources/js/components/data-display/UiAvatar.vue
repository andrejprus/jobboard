<script setup lang="ts">
import { AvatarFallback, AvatarRoot } from 'reka-ui';
import { computed, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { imageVariant } from './imageVariants';

defineOptions({ inheritAttrs: false });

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
const image = useTemplateRef<HTMLImageElement>('image');
const isVisible = ref(!props.loadWhenVisible || typeof IntersectionObserver !== 'function');
let observer: IntersectionObserver | undefined;
function reveal() {
    isVisible.value = true;
    observer?.disconnect();
    observer = undefined;
}
watch(() => props.loadWhenVisible, (deferred) => { if (!deferred) reveal(); });
onMounted(() => {
    if (isVisible.value || !avatar.value) return;
    observer = new IntersectionObserver(([entry]) => {
        if (entry?.isIntersecting) reveal();
    });
    observer.observe(avatar.value);
});
onUnmounted(() => observer?.disconnect());

const sizePixels = computed(() => {
    const size = props.size;
    if (Object.hasOwn(namedSizes, size)) return namedSizes[size as keyof typeof namedSizes];
    return pixelSizes.find((pixels) => String(pixels) === String(size)) ?? namedSizes.md;
});
const url = computed(() => {
    const value = typeof props.src === 'string' ? props.src.trim() : '';
    if (!value || /^(?:blob:|data:image\/(?:png|webp|jpeg|gif|avif);base64,)/iu.test(value)) return value;
    try {
        const target = new URL(value, window.location.href);
        if (!['http:', 'https:'].includes(target.protocol) || target.username || target.password) return '';
        return target.origin === window.location.origin && target.pathname.startsWith('/api/v1/')
            ? target.pathname + target.search : value;
    } catch {
        return '';
    }
});
const source = computed(() => imageVariant(url.value, sizePixels.value));
const double = computed(() => imageVariant(url.value, sizePixels.value * 2));
watch(source, () => { failed.value = false; });
function unavailable(event: Event) {
    if (event.currentTarget === image.value) failed.value = true;
}
const monogram = computed(() => props.initials || (props.name ?? '').trim().split(/\s+/u).slice(0, 2).map((part) => [...part][0]).join('').toLocaleUpperCase());
</script>

<template>
  <AvatarRoot as-child>
    <span ref="avatar" class="ui-avatar" :data-size="size" :aria-hidden="decorative || undefined" :role="!decorative && name ? 'img' : undefined" :aria-label="!decorative && name ? name : undefined" v-bind="$attrs">
      <img v-if="source && !failed && isVisible" ref="image" :key="source" :width="sizePixels" :height="sizePixels"
        alt="" loading="lazy" decoding="async" referrerpolicy="same-origin"
        :srcset="source !== double ? `${source} 1x, ${double} 2x` : undefined" :src="source" @error="unavailable">
      <AvatarFallback v-else aria-hidden="true"><slot>{{ monogram }}</slot></AvatarFallback>
    </span>
  </AvatarRoot>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { imageVariant } from './imageVariants';

const props = defineProps({
    name: { type: String, default: '' },
    src: { type: String, default: '' },
    size: { type: String, default: 'md' },
    initials: { type: String, default: '' },
    decorative: Boolean,
});
const failed = ref(false);
const avatarSizes = { sm: 32, md: 40, lg: 64, xl: 96, '2xl': 128 };
const sizePixels = computed(() => avatarSizes[props.size] ?? avatarSizes.md);
const source = computed(() => imageVariant(props.src ?? '', sizePixels.value));
const double = computed(() => imageVariant(props.src ?? '', sizePixels.value * 2));
watch(source, () => { failed.value = false; });
const monogram = computed(() => props.initials || props.name.trim().split(/\s+/u).slice(0, 2).map((part) => [...part][0]).join('').toLocaleUpperCase());
</script>

<template>
  <span class="ui-avatar" :data-size="size" :aria-hidden="decorative || undefined" :role="!decorative && name ? 'img' : undefined" :aria-label="!decorative && name ? name : undefined">
    <img v-if="source && !failed" :src="source" :srcset="source !== double ? `${source} 1x, ${double} 2x` : undefined"
      :width="sizePixels" :height="sizePixels" alt="" loading="lazy" decoding="async" @error="failed = true">
    <span v-else aria-hidden="true"><slot>{{ monogram }}</slot></span>
  </span>
</template>

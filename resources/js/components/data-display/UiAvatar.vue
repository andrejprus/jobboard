<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    name: { type: String, default: '' },
    src: { type: String, default: '' },
    size: { type: String, default: 'md' },
    initials: { type: String, default: '' },
    decorative: Boolean,
});
const failed = ref(false);
watch(() => props.src, () => { failed.value = false; });
const monogram = computed(() => props.initials || props.name.trim().split(/\s+/u).slice(0, 2).map((part) => [...part][0]).join('').toLocaleUpperCase());
</script>

<template>
  <span class="ui-avatar" :data-size="size" :aria-hidden="decorative || undefined" :role="!decorative && name ? 'img' : undefined" :aria-label="!decorative && name ? name : undefined">
    <img v-if="src && !failed" :src="src" alt="" loading="lazy" decoding="async" @error="failed = true">
    <span v-else aria-hidden="true"><slot>{{ monogram }}</slot></span>
  </span>
</template>

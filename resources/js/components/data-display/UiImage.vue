<script setup>
import '../../../scss/components/_image.scss';
import { ref, watch } from 'vue';

const props = defineProps({
    src: { type: String, required: true },
    srcset: String,
    sizes: String,
    alt: { type: String, required: true },
    width: { type: [Number, String], default: undefined },
    height: { type: [Number, String], default: undefined },
    aspectRatio: { type: String, default: '' },
    fit: { type: String, default: 'cover' },
    loading: { type: String, default: 'lazy' },
    radius: { type: String, default: 'md' },
});
const emit = defineEmits(['load', 'error']);
const failed = ref(false);
watch(() => props.src, () => { failed.value = false; });
</script>

<template>
  <div class="ui-image" :data-radius="radius" :data-ratio="aspectRatio.replace(/\s+/g, '')" :data-fit="fit">
    <img v-if="!failed" :loading="loading" :width="width" :height="height" :sizes="sizes" :srcset="srcset" :src="src" :alt="alt" decoding="async"
      @load="emit('load', $event)" @error="failed = true; emit('error', $event)">
    <div v-else class="ui-image-fallback" :role="alt ? 'img' : undefined" :aria-label="alt || undefined" :aria-hidden="alt ? undefined : true">
      <slot name="fallback" />
    </div>
  </div>
</template>

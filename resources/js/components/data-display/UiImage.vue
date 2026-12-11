<script setup>
import '../../../scss/components/_image.scss';
import { ref, watch, watchEffect } from 'vue';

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
    focalX: { type: Number, default: null },
    focalY: { type: Number, default: null },
});
const emit = defineEmits(['load', 'error']);
const frame = ref(null);
const failed = ref(false);
watch(() => props.src, () => { failed.value = false; });
watchEffect(() => {
    if (!frame.value) return;
    const { focalX, focalY } = props;
    if (Number.isFinite(focalX) && Number.isFinite(focalY)) {
        const percentage = (value) => `${Math.max(0, Math.min(100, value))}%`;
        frame.value.style.setProperty('--ui-image-position', `${percentage(focalX)} ${percentage(focalY)}`);
    } else {
        frame.value.style.removeProperty('--ui-image-position');
    }
});
</script>

<template>
  <div ref="frame" class="ui-image" :data-radius="radius" :data-ratio="aspectRatio.replace(/\s+/g, '')" :data-fit="fit">
    <img v-if="!failed" :loading="loading" :width="width" :height="height" :sizes="sizes" :srcset="srcset" :src="src" :alt="alt" decoding="async"
      @load="emit('load', $event)" @error="failed = true; emit('error', $event)">
    <div v-else class="ui-image-fallback" :role="alt ? 'img' : undefined" :aria-label="alt || undefined" :aria-hidden="alt ? undefined : true">
      <slot name="fallback" />
    </div>
  </div>
</template>

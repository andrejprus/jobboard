<script setup lang="ts">
import { computed } from 'vue';
import UiImage from '@/components/data-display/UiImage.vue';
import { responsiveMedia } from '@/components/data-display/imageVariants';

const props = defineProps<{ src: string; revision?: number }>();
const source = computed(() => {
    if (!props.revision) return props.src;
    const [url, query] = props.src.split('?', 2);
    const params = new URLSearchParams(query);
    params.set('v', String(props.revision));
    return url + '?' + params;
});
</script>

<template>
    <UiImage v-bind="responsiveMedia(source, [320, 480, 768, 1024, 1440])" class="mb-4" alt=""
        sizes="(max-width: 1024px) 100vw, 1024px" :width="1600" :height="500" aspect-ratio="16/5" loading="eager" />
</template>

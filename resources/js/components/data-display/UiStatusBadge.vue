<script setup>
import { computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiBadge from './UiBadge.vue';
import { getStatusPresentation } from './enumStatus';

const props = defineProps({
    status: { type: String, required: true },
    label: { type: String, default: '' },
    variant: { type: String, default: '' },
    dot: { type: Boolean, default: true },
    icon: { type: String, default: '' },
});
const presentation = computed(() => getStatusPresentation(props.status));
const tone = computed(() => props.variant || presentation.value?.variant || 'neutral');
const glyph = computed(() => props.icon || (props.dot ? presentation.value?.icon : undefined));
const statusLabel = computed(() => props.label || props.status.replaceAll('_', ' ').replace(/^./u, (character) => character.toUpperCase()));
</script>

<template>
  <UiBadge :variant="tone" :dot="dot && !glyph" data-test="status-badge">
    <UiIcon v-if="glyph" :name="glyph" />
    <slot>{{ statusLabel }}</slot>
  </UiBadge>
</template>

<script setup>
import { computed } from 'vue';
import UiBadge from './UiBadge.vue';

const props = defineProps({
    status: { type: String, required: true },
    label: { type: String, default: '' },
    variant: { type: String, default: '' },
    dot: { type: Boolean, default: true },
});
const tones = {
    approved: 'success', active: 'success', accepted: 'success', verified: 'success', hired: 'success', completed: 'success',
    pending: 'warning', on_hold: 'warning', paused: 'warning', reschedule_requested: 'warning',
    rejected: 'danger', blocked: 'danger', declined: 'danger', cancelled: 'danger', error: 'danger',
    interview: 'info', reviewed: 'info', reviewing: 'info', shortlisted: 'info', viewed: 'info', sent: 'info', submitted: 'info', invited: 'info', offer: 'info',
};
const tone = computed(() => props.variant || tones[props.status] || 'neutral');
const statusLabel = computed(() => props.label || props.status.replaceAll('_', ' ').replace(/^./u, (character) => character.toUpperCase()));
</script>

<template>
  <UiBadge :variant="tone" :dot="dot" data-test="status-badge"><slot>{{ statusLabel }}</slot></UiBadge>
</template>

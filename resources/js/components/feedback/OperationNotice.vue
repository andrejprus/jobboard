<script setup>
import UiAlert from './UiAlert.vue';

defineProps({
    notice: { type: String, default: '' },
    problem: { type: String, default: '' },
});
</script>

<template>
  <UiAlert v-if="problem" variant="danger" :message="problem" announce />
  <UiAlert v-else-if="notice" variant="success" :message="notice" announce />
</template>

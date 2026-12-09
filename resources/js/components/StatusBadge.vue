<script setup>
import UiStatusBadge from '@/components/ui/UiStatusBadge.vue';

defineProps({ status: { type: String, required: true } });
</script>

<template>
  <UiStatusBadge :status="status" :label="status" />
</template>

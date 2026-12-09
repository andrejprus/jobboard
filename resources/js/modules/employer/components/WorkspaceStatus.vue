<script setup>
import StateBlock from '@/components/feedback/StateBlock.vue';

defineProps({
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
});
defineEmits(['retry']);
</script>

<template>
  <StateBlock v-if="loading" state="loading" />
  <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="$emit('retry')" />
  <slot v-else />
</template>

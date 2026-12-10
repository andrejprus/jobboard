<script setup>
import UiButton from './UiButton.vue';

defineProps({ label: { type: String, required: true } });
</script>

<template>
  <UiButton class="ui-icon-button" :aria-label="label" :title="label"><slot /></UiButton>
</template>

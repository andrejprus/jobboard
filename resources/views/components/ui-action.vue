<script setup>
defineProps(['href', 'icon', 'variant', 'rel']);
</script>

<template>
  <a v-if="href != null" :rel="rel" :href="href" :class="variant === 'recovery' ? 'recovery-action' : 'ui-button'" v-bind="$attrs">
    <LucideIcon :name="icon" class="recovery-icon" /><slot />
  </a>
  <button v-else type="button" :class="variant === 'recovery' ? 'recovery-action' : 'ui-button'" v-bind="$attrs">
    <LucideIcon :name="icon" class="recovery-icon" /><slot />
  </button>
</template>

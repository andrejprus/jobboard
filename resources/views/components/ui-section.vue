<script setup>
defineProps(['title']);
</script>

<template>
  <section class="ui-section-flow">
    <h2 class="text-section-heading">{{ title }}</h2>
    <slot />
  </section>
</template>

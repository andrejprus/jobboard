<script setup>
defineProps(['breadcrumbs']);
</script>

<template>
  <main v-bind="$attrs">
    <Breadcrumbs :items="breadcrumbs" />
    <slot />
  </main>
</template>

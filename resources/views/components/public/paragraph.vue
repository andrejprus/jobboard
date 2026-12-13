<script setup>
defineProps(['text']);
</script>

<template>
  <p v-html="lines(text)" />
</template>

<script setup>
defineProps(['summary', 'formatted', 'body']);
</script>

<template>
  <PublicParagraph v-if="summary !== ''" :text="summary" />
  <template v-if="formatted !== null">{{ formatted }}</template>
  <p v-else-if="body !== ''" class="whitespace-pre-line">{{ body }}</p>
</template>

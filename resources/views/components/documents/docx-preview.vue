<script setup>
defineProps(['locale', 'title', 'paragraphs']);
</script>

<template>
  <DocumentsLayout :locale="locale" :title="title" sheet="docx-preview">
    <p v-for="(paragraph, index) in paragraphs" :key="index">{{ paragraph }}</p>
  </DocumentsLayout>
</template>

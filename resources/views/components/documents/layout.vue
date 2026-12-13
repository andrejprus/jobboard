<script setup>
defineProps(['locale', 'title', 'sheet', 'classes']);
</script>

<template>
  <html :lang="languageTag(locale)" :dir="direction(locale)">
    <head>
      <meta charset="UTF-8">
      <meta name="color-scheme" content="only light">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>{{ title }}</title>
      <!-- Предпросмотр и PDF должны работать без загрузки внешних стилей. -->
      <component is="style">{{ documentStyles(sheet) }}</component>
    </head>
    <body :class="classes">
      <main><slot /></main>
    </body>
  </html>
</template>

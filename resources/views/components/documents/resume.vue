<script setup>
defineProps(['locale', 'title', 'name', 'headline', 'occupations', 'sections', 'template', 'pdf']);
</script>

<template>
  <DocumentsLayout :locale="locale" :title="title" sheet="resume" :classes="template.value + (pdf ? ' pdf' : '')">
    <header>
      <h1>{{ name }}</h1>
      <p>{{ headline }}</p>
      <p v-for="(line, index) in occupations" :key="index">{{ line }}</p>
    </header>
    <section v-for="(section, index) in sections" :key="index">
      <h2>{{ section.label }}</h2>
      <template v-if="section.formatted !== null">{{ section.formatted }}</template>
      <p v-else>{{ section.text }}</p>
    </section>
  </DocumentsLayout>
</template>

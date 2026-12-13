<script setup>
defineProps(['locale', 'title', 'rows']);
</script>

<template>
  <DocumentsLayout :locale="locale" :title="title" sheet="report">
    <h1>{{ title }}</h1>
    <table>
      <tbody>
        <tr v-for="(row, index) in rows" :key="index">
          <td v-for="(value, column) in row" :key="column">{{ value }}</td>
        </tr>
      </tbody>
    </table>
  </DocumentsLayout>
</template>

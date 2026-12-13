<script setup>
defineProps(['message', 'title']);
</script>

<template>
  <template v-if="mailText()">
    <template v-for="(part, index) in splitPosition(message)" :key="index">{{ index ? title : '' }}{{ part }}</template>{{ '\n' }}
  </template>
  <p v-else>
    <template v-for="(part, index) in splitPosition(message)" :key="index"><strong v-if="index">{{ title }}</strong>{{ part }}</template>
  </p>
</template>

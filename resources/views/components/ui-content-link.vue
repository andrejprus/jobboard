<script setup>
defineProps(['href', 'purpose']);
</script>

<template>
  <a :href="href" :data-purpose="purpose" class="ui-link" v-bind="$attrs"><slot /></a>
</template>

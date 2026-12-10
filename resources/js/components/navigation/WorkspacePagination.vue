<script setup>
import UiPagination from './UiPagination.vue';

defineProps({
    page: { type: Number, required: true },
    lastPage: { type: Number, default: 1 },
});
defineEmits(['page']);
</script>

<template>
  <UiPagination class="mt-4" :page="page" :last-page="lastPage" size="md" compact @update:page="$emit('page', $event)" />
</template>

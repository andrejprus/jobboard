<script setup>
import UiPagination from './UiPagination.vue';

defineProps({ meta: { type: Object, required: true }, busy: { type: Boolean, default: false } });
defineEmits(['page']);
</script>

<template>
  <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md"
    compact @update:page="$emit('page', $event)" />
</template>

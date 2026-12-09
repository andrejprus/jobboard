<script setup>
import { secondaryButton } from '../workspace';

defineProps({
    page: { type: Number, required: true },
    lastPage: { type: Number, default: 1 },
});
defineEmits(['page']);
</script>

<template>
  <nav v-if="lastPage > 1" aria-label="Pagination" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-secondary">
    <span>Page {{ page }} of {{ lastPage }}</span>
    <div class="flex gap-2">
      <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="$emit('page', page - 1)">Previous</button>
      <button type="button" :class="secondaryButton" :disabled="page >= lastPage" @click="$emit('page', page + 1)">Next</button>
    </div>
  </nav>
</template>

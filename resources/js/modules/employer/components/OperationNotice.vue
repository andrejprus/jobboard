<script setup>
defineProps({
    notice: { type: String, default: '' },
    problem: { type: String, default: '' },
});
</script>

<template>
  <p v-if="problem" role="alert" class="rounded-md border border-red-200 bg-danger-surface px-3 py-2 text-sm text-danger">{{ problem }}</p>
  <p v-else-if="notice" role="status" class="rounded-md border border-emerald-200 bg-success-surface px-3 py-2 text-sm text-success">{{ notice }}</p>
</template>

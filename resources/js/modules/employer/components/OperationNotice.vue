<script setup>
defineProps({
    notice: { type: String, default: '' },
    problem: { type: String, default: '' },
});
</script>

<template>
  <p v-if="problem" role="alert" class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">{{ problem }}</p>
  <p v-else-if="notice" role="status" class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ notice }}</p>
</template>

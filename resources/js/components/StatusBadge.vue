<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        required: true
    }
});

// Application statuses (pending | reviewed | rejected | hired); anything else renders neutral.
const STATUS_CLASSES = {
    pending: 'bg-yellow-100 text-yellow-800',
    reviewed: 'bg-blue-100 text-blue-800',
    rejected: 'bg-red-100 text-red-800',
    hired: 'bg-green-100 text-green-800',
};

const statusClass = computed(() => STATUS_CLASSES[props.status] ?? 'bg-gray-100 text-gray-800');
</script>

<template>
  <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full" :class="statusClass" data-test="status-badge">
    {{ status }}
  </span>
</template>

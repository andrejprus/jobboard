<script setup>
import { button } from '../career';

defineProps({ meta: { type: Object, required: true }, busy: { type: Boolean, default: false } });
defineEmits(['page']);
</script>

<template>
    <nav v-if="meta.last_page > 1" class="mt-5 flex items-center justify-between gap-2" aria-label="Pagination">
        <button type="button" :class="button" :disabled="busy || meta.current_page <= 1" @click="$emit('page', meta.current_page - 1)">Previous</button>
        <span class="text-sm text-slate-700">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
        <button type="button" :class="button" :disabled="busy || meta.current_page >= meta.last_page" @click="$emit('page', meta.current_page + 1)">Next</button>
    </nav>
</template>

<script setup>
import { computed } from 'vue';
import UiButton from '../ui/UiButton.vue';
import { useComponentCopy } from '../copy';

const props = defineProps({
    page: { type: Number, default: 1 },
    lastPage: { type: Number, default: 1 },
    size: { type: String, default: 'sm' },
    label: String,
    previousLabel: String,
    nextLabel: String,
    pageLabel: Function,
    compact: Boolean,
    disabled: Boolean,
    loading: Boolean,
});
const emit = defineEmits(['update:page', 'change']);
const copy = useComponentCopy();
const pages = computed(() => {
    const last = Math.max(1, props.lastPage);
    const start = Math.max(1, Math.min(props.page - 1, last - 2));
    const end = Math.min(last, Math.max(props.page + 1, 3));
    const values = [...new Set([1, ...Array.from({ length: end - start + 1 }, (_, index) => start + index), last])];
    return values.flatMap((page, index) => index > 0 && page - values[index - 1] > 1 ? [`gap-${page}`, page] : [page]);
});

function go(page) {
    if (props.disabled || props.loading || page < 1 || page > props.lastPage || page === props.page) return;
    emit('update:page', page);
    emit('change', page);
}
</script>

<template>
  <nav v-if="lastPage > 1" class="ui-pagination" :aria-label="label ?? copy.table.pagination" :aria-busy="loading || undefined">
    <UiButton icon="back" variant="secondary" :size="size" :disabled="disabled || loading || page <= 1" @click="go(page - 1)">{{ previousLabel ?? copy.table.previous }}</UiButton>
    <span v-if="compact" class="text-sm text-secondary">{{ copy.table.page(page, lastPage) }}</span>
    <template v-else>
      <template v-for="item in pages" :key="item">
        <span v-if="typeof item === 'string'" aria-hidden="true">…</span>
        <UiButton icon="document" v-else variant="ghost" :size="size" :aria-label="pageLabel?.(item) ?? copy.table.page(item, lastPage)" :aria-current="item === page ? 'page' : undefined"
          :disabled="disabled || loading" @click="go(item)">{{ copy.table.number(item) }}</UiButton>
      </template>
    </template>
    <UiButton icon="forward" variant="secondary" :size="size" :disabled="disabled || loading || page >= lastPage" @click="go(page + 1)">{{ nextLabel ?? copy.table.next }}</UiButton>
  </nav>
</template>

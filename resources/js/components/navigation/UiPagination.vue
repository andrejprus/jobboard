<script setup>
import { PaginationList, PaginationListItem, PaginationNext, PaginationPrev, PaginationRoot } from 'reka-ui';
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

function go(page) {
    if (props.disabled || props.loading || page < 1 || page > props.lastPage || page === props.page) return;
    emit('update:page', page);
    emit('change', page);
}
</script>

<template>
  <PaginationRoot v-if="lastPage > 1" as="nav" class="ui-pagination" :page="page" :items-per-page="1"
    :total="lastPage" show-edges :disabled="disabled || loading" :aria-label="label ?? copy.table.pagination"
    :aria-busy="loading || undefined" @update:page="go">
    <PaginationPrev as-child>
      <UiButton icon="back" variant="secondary" :size="size" :disabled="disabled || loading || page <= 1">{{ previousLabel ?? copy.table.previous }}</UiButton>
    </PaginationPrev>
    <span v-if="compact" class="text-sm text-secondary">{{ copy.table.page(page, lastPage) }}</span>
    <PaginationList v-else v-slot="{ items }" class="contents">
      <template v-for="(item, index) in items" :key="item.value ?? 'gap-' + index">
        <span v-if="item.type === 'ellipsis'" aria-hidden="true">…</span>
        <PaginationListItem v-else as-child :value="item.value">
          <UiButton icon="document" variant="ghost" :size="size" :aria-label="pageLabel?.(item.value) ?? copy.table.page(item.value, lastPage)"
            :disabled="disabled || loading">{{ copy.table.number(item.value) }}</UiButton>
        </PaginationListItem>
      </template>
    </PaginationList>
    <PaginationNext as-child>
      <UiButton icon="forward" variant="secondary" :size="size" :disabled="disabled || loading || page >= lastPage">{{ nextLabel ?? copy.table.next }}</UiButton>
    </PaginationNext>
  </PaginationRoot>
</template>

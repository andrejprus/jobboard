<script setup>
import { computed, nextTick, ref, useId, watch } from 'vue';
import UiModal from './UiModal.vue';
import UiSpinner from '../feedback/UiSpinner.vue';

const props = defineProps({
    open: Boolean,
    title: { type: String, default: 'Go to' },
    items: { type: Array, required: true },
    placeholder: { type: String, default: 'Search commands' },
    emptyText: { type: String, default: 'No matching commands' },
    loading: Boolean,
    disabled: Boolean,
});
const emit = defineEmits(['update:open', 'select', 'query']);
const id = useId();
const query = ref('');
const active = ref(0);
const normalized = computed(() => query.value.trim().toLocaleLowerCase());
const found = computed(() => props.items.filter((item) => [item.label, item.description, ...(item.keywords ?? [])]
    .some((value) => typeof value === 'string' && value.toLocaleLowerCase().includes(normalized.value))));
const enabled = computed(() => found.value.filter((item) => !item.disabled));
const current = computed(() => enabled.value[active.value]);
const optionId = (item) => `${id}-option-${found.value.indexOf(item)}`;

watch(() => props.open, (open) => {
    if (!open) query.value = '';
});
watch(query, (value) => emit('query', value));
watch(found, () => { active.value = 0; });

function select(item) {
    if (!item || item.disabled || props.disabled || props.loading) return;
    emit('select', item);
    emit('update:open', false);
}

function keydown(event) {
    if (event.isComposing || props.disabled || !enabled.value.length) return;
    if (event.key === 'Enter') {
        event.preventDefault();
        select(current.value);
        return;
    }
    if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;

    event.preventDefault();
    const step = event.key === 'ArrowDown' ? 1 : -1;
    active.value = (active.value + step + enabled.value.length) % enabled.value.length;
    nextTick(() => document.getElementById(optionId(current.value))?.scrollIntoView?.({ block: 'nearest' }));
}
</script>

<template>
  <UiModal :open="open" :title="title" size="md" @update:open="emit('update:open', $event)">
    <input v-model="query" class="ui-command-input" type="search" role="combobox" data-autofocus
      :placeholder="placeholder" :aria-label="placeholder" aria-autocomplete="list" :aria-controls="id" :aria-expanded="open"
      :aria-activedescendant="current ? optionId(current) : undefined" :disabled="disabled" @keydown="keydown">
    <UiSpinner v-if="loading" />
    <ul :id="id" class="ui-command-results" role="listbox" :aria-label="title" :aria-busy="loading || undefined">
      <li v-for="item in found" :id="optionId(item)" :key="item.id ?? item.label" class="ui-command-option" role="option"
        :aria-selected="current === item" :aria-disabled="item.disabled || undefined"
        @mousemove="!item.disabled && (active = enabled.indexOf(item))" @mousedown.prevent @click="select(item)">
        <slot name="item" :item="item"><span>{{ item.label }}</span><small v-if="item.description">{{ item.description }}</small></slot>
      </li>
    </ul>
    <p v-if="!found.length && !loading" class="ui-command-empty" role="status">{{ emptyText }}</p>
  </UiModal>
</template>

<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref, useId, watch } from 'vue';
import UiModal from './UiModal.vue';
import UiSpinner from '../feedback/UiSpinner.vue';
import FormInput from '../forms/FormInput.vue';
import UiIcon from '../icons/UiIcon.vue';

const { text: t } = useLanguageStore();
const props = defineProps({
    open: Boolean,
    title: String,
    items: { type: Array, required: true },
    placeholder: String,
    emptyText: String,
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
  <UiModal :open="open" :title="title ?? t('components.command.title')" size="md" @update:open="emit('update:open', $event)">
    <FormInput v-model="query" type="search" role="combobox" data-autofocus
      :placeholder="placeholder ?? t('components.command.search')" :aria-label="placeholder ?? t('components.command.search')" aria-autocomplete="list" :aria-controls="id" :aria-expanded="open"
      :aria-activedescendant="current ? optionId(current) : undefined" :disabled="disabled" @keydown="keydown">
      <template #prefix><UiIcon name="search" size="button" /></template>
    </FormInput>
    <UiSpinner v-if="loading" />
    <ul :id="id" class="ui-command-results" role="listbox" :aria-label="title ?? t('components.command.title')" :aria-busy="loading || undefined">
      <li v-for="item in found" :id="optionId(item)" :key="item.id ?? item.label" class="ui-command-option" role="option"
        :aria-selected="current === item" :aria-disabled="item.disabled || undefined"
        @mousemove="!item.disabled && (active = enabled.indexOf(item))" @mousedown.prevent @click="select(item)">
        <slot name="item" :item="item"><span>{{ item.label }}</span><small v-if="item.description">{{ item.description }}</small></slot>
      </li>
    </ul>
    <p v-if="!found.length && !loading" class="ui-command-empty" role="status">{{ emptyText ?? t('components.command.empty') }}</p>
  </UiModal>
</template>

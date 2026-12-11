<script setup>
import '../../../scss/components/_command-palette.scss';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref, useId, watch } from 'vue';
import UiModal from './UiModal.vue';
import FormSearchInput from '../forms/FormSearchInput.vue';
import UiIcon from '../icons/UiIcon.vue';

const language = useLanguageStore();
const { text: t } = language;
const props = defineProps({
    open: Boolean,
    title: String,
    description: String,
    items: { type: Array, required: true },
    idleItems: Array,
    remoteItems: { type: Array, default: () => [] },
    placeholder: String,
    emptyText: String,
    loading: Boolean,
    searching: Boolean,
    disabled: Boolean,
    secondaryAction: Boolean,
});
const emit = defineEmits(['update:open', 'select', 'query', 'secondary']);
const id = useId();
const query = ref('');
const active = ref(null);
const optionKey = (item) => item.id ?? item.label;
const fold = (value) => value.toLocaleLowerCase(language.current).normalize('NFD').replace(/\p{M}/gu, '');
const terms = computed(() => fold(query.value.trim()).split(/\s+/u).filter(Boolean));
const groups = computed(() => {
    const grouped = new Map();
    function add(item) {
        const key = item.group?.id;
        if (!grouped.has(key)) grouped.set(key, { key, label: item.group?.label, items: [] });
        grouped.get(key).items.push(item);
    }
    const options = terms.value.length ? props.items : props.idleItems ?? props.items;
    for (const item of options) {
        const fields = [item.label, item.description, item.group?.label, ...(item.keywords ?? [])]
            .filter((value) => typeof value === 'string').map(fold);
        if (!terms.value.every((term) => fields.some((field) => field.includes(term)))) continue;

        add(item);
    }
    if (terms.value.length) props.remoteItems.forEach(add);
    return [...grouped.values()];
});
const found = computed(() => groups.value.flatMap((group) => group.items));
const enabled = computed(() => found.value.filter((item) => !item.disabled));
const current = computed(() => enabled.value.find((item) => optionKey(item) === active.value) ?? enabled.value[0]);
const optionId = (item) => `${id}-option-${found.value.indexOf(item)}`;

watch(() => props.open, (open) => {
    if (!open) {
        query.value = '';
        active.value = null;
    }
});
watch(query, (value) => {
    active.value = null;
    emit('query', value);
});

function highlight(label) {
    const folded = fold(label);
    const ranges = terms.value.flatMap((term) => {
        const start = folded.indexOf(term);
        return start < 0 ? [] : [[start, start + term.length]];
    });
    if (!ranges.length) return [{ text: label, match: false }];

    let start = 0;
    const parts = [];
    for (const letter of label.match(/\P{M}\p{M}*|\p{M}+/gu) ?? []) {
        const end = start + fold(letter).length;
        const match = ranges.some(([from, to]) => start < to && end > from);
        const previous = parts.at(-1);
        if (previous?.match === match) previous.text += letter;
        else parts.push({ text: letter, match });
        start = end;
    }
    return parts;
}

function select(item) {
    if (!item || item.disabled || props.disabled || props.loading) return;
    emit('select', item);
    emit('update:open', false);
}

function keydown(event) {
    if (event.isComposing || event.target.composing) {
        if (event.key === 'Escape') event.stopPropagation();
        return;
    }
    if (props.disabled || props.loading || !enabled.value.length) return;
    if (event.key === 'Enter') {
        event.preventDefault();
        if (props.secondaryAction && event.shiftKey && !event.altKey && !event.metaKey && !event.ctrlKey) {
            if (!event.repeat && current.value.secondaryAction !== false) {
                active.value = optionKey(current.value);
                emit('secondary', current.value);
            }
        } else select(current.value);
        return;
    }
    if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;

    event.preventDefault();
    const step = event.key === 'ArrowDown' ? 1 : -1;
    const index = enabled.value.indexOf(current.value);
    active.value = optionKey(enabled.value[(index + step + enabled.value.length) % enabled.value.length]);
    nextTick(() => document.getElementById(optionId(current.value))?.scrollIntoView?.({ block: 'nearest' }));
}
</script>

<template>
  <UiModal :open="open" :title="title ?? t('components.command.title')" :description="description" size="md" @update:open="emit('update:open', $event)">
    <!-- FormSearchInput draws the focus ring around the search icon and input together. -->
    <FormSearchInput v-model="query" role="combobox" class="focus:outline-none!" data-autofocus maxlength="120" autocomplete="off"
      :placeholder="placeholder ?? t('components.command.search')" :aria-label="placeholder ?? t('components.command.search')" aria-autocomplete="list"
      :aria-controls="found.length ? id : undefined" :aria-expanded="open && found.length > 0"
      :aria-activedescendant="current ? optionId(current) : undefined" :disabled="disabled" :pending="loading || searching" @keydown="keydown" />
    <div v-if="found.length" :id="id" class="ui-command-results" role="listbox" tabindex="-1"
      :aria-label="title ?? t('components.command.title')" :aria-busy="loading || searching || undefined">
      <div v-for="group in groups" :key="group.key" :role="group.label ? 'group' : undefined" :aria-label="group.label">
        <p v-if="group.label" aria-hidden="true" class="px-3 py-1 text-meta font-semibold text-secondary wrap-anywhere">{{ group.label }}</p>
        <div v-for="item in group.items" :id="optionId(item)" :key="optionKey(item)" class="ui-command-option" role="option"
          :aria-label="item.label" :aria-description="item.description" :aria-selected="current === item" :aria-disabled="item.disabled || undefined"
          @mousemove="!item.disabled && (active = optionKey(item))" @mousedown.prevent @click="select(item)">
          <slot name="item" :item="item">
            <span class="flex min-w-0 items-center gap-2">
              <UiIcon v-if="item.icon" :name="item.icon" size="inline" class="shrink-0" />
              <span class="min-w-0 wrap-anywhere">
                <template v-for="(part, index) in highlight(item.label)" :key="index"><mark v-if="part.match" class="rounded-sm bg-info-surface text-strong">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template>
              </span>
            </span>
            <small v-if="item.description" class="wrap-anywhere">{{ item.description }}</small>
          </slot>
        </div>
      </div>
    </div>
    <slot name="feedback" />
    <p v-if="!found.length && !loading && !searching && !$slots.feedback" class="ui-command-empty" role="status">{{ emptyText ?? t('components.command.empty') }}</p>
    <template v-if="$slots.footer && current && current.secondaryAction !== false && !disabled && !loading" #footer>
      <slot name="footer" :current="current" />
    </template>
  </UiModal>
</template>

<script setup>
import { computed, inject, nextTick, ref, useTemplateRef, watch, watchEffect } from 'vue';
import { ComboboxInput, ComboboxItem, ComboboxItemIndicator, ComboboxRoot, ComboboxTrigger, ListboxContent } from 'reka-ui';
import { useLanguageStore } from '@/stores/language';
import { fieldProps, formFieldKey, optionList, selectionValueType, selectSearchKey, useCompositeField, useFormControl } from './formContext';
import UiIcon from '../icons/UiIcon.vue';
import FormClearButton from './FormClearButton.vue';
import InputGroup from './InputGroup.vue';
import InputActionButton from './lazyInputActionButton';
import { fold } from './autocomplete';
import UiButton from '../ui/UiButton.vue';
import UiSpinner from '../feedback/UiSpinner.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: { type: Array, default: () => [] },
    selectedLabel: String,
    filter: { type: Boolean, default: true },
    clearable: { type: Boolean, default: true },
    clearableSelection: Boolean,
    clearRequired: Boolean,
    optionsLoading: Boolean,
    optionsFailed: Boolean,
    hasMore: Boolean,
    resetOnSelect: Boolean,
    selectionValues: Array,
    searchPanel: Boolean,
    listboxId: String,
    allowCustomValue: Boolean,
    satisfied: Boolean,
    emptyMessage: String,
    requiredMessage: String,
    clearLabel: String,
    clearSelectionLabel: String,
});
const model = defineModel({ type: selectionValueType, default: null });
const emit = defineEmits(['search', 'select', 'clear', 'clear-selection', 'open', 'close', 'more', 'retry', 'cancel']);
const control = useFormControl(props);
const context = inject(formFieldKey, null);
const showOptionIcons = Boolean(inject(selectSearchKey, null));
const { text: t } = useLanguageStore();
const { id, name, unavailable, locked, required, readonly } = control;
const combobox = useTemplateRef('combobox');
const searchInput = useTemplateRef('searchInput');
// Search text is a draft. A reset-on-select picker either supplies its selected ids
// or registers the selection itself (FormMultiSelect can also use a native select).
const field = props.resetOnSelect && !props.selectionValues ? null : useCompositeField(
    control, () => searchInput.value, () => props.resetOnSelect ? props.selectionValues : model.value,
);
const text = ref('');
const opened = ref(false);
const filtered = ref(false);
const active = ref(-1);
let focusOpensList = true;
let pendingMove = 0;

const options = computed(() => optionList(props.options));
const selected = computed(() => options.value.find((option) => Object.is(option.value, model.value)));
const displayedValue = computed(() => props.searchPanel ? '' : selected.value?.label ?? props.selectedLabel ?? (model.value == null || model.value === ''
    ? '' : props.allowCustomValue ? String(model.value) : t('common.reference.unavailable')));
const visibleChoices = computed(() => {
    const term = props.filter && filtered.value ? fold(text.value) : '';
    if (!term) return options.value;
    const words = term.split(' ');
    return options.value.filter((option) => {
        const label = fold([option.label, option.description, option.sectionTitle].join(' '));
        return words.every((word) => label.includes(word));
    });
});
const listId = computed(() => props.listboxId ?? `${id.value}-listbox`);
// Reka reserves the empty string for clearing. Keep false, 0, "" and their text equivalents distinct.
const choiceKey = (value) => `${typeof value}:${String(value)}`;
const itemId = (index) => `${listId.value}-${index}`;
const activeId = computed(() => opened.value && active.value >= 0 ? itemId(active.value) : undefined);
const hasDraft = computed(() => filtered.value && (Boolean(text.value) || text.value !== displayedValue.value));
const hasSelection = computed(() => model.value != null && model.value !== '');
const canClear = computed(() => props.clearable && !locked.value
    && (hasDraft.value || ((!required.value || props.clearRequired) && (hasSelection.value || props.clearableSelection))));

watch(displayedValue, (value) => {
    if (!opened.value || !filtered.value) text.value = value;
}, { immediate: true });

watch(visibleChoices, (choices, before) => {
    if (!opened.value) return;
    if (active.value >= 0 && before[active.value]?.value === choices[active.value]?.value && choices[active.value] && !choices[active.value].disabled) return;
    if (pendingMove && choices.length) {
        const direction = pendingMove;
        pendingMove = 0;
        move(direction, true);
        return;
    }
    // A list loaded on open must not silently select its first entry on Enter.
    active.value = choices.findIndex((option) => !option.disabled
        && ((filtered.value && text.value.trim()) || Object.is(option.value, model.value)));
});

function more() {
    if (!locked.value && !props.optionsLoading && !props.optionsFailed) emit('more');
}

function retry() {
    focus(false);
    emit('retry');
}

function requestPage() {
    focus(false);
    more();
}

function onScroll(event) {
    const panel = event.currentTarget;
    if (panel.scrollHeight - panel.scrollTop <= panel.clientHeight * 1.5) more();
}

watch(locked, (value) => {
    if (value) close();
});

watchEffect(() => {
    const invalid = required.value && !props.satisfied && model.value == null && !locked.value;
    searchInput.value?.setCustomValidity(invalid ? props.requiredMessage ?? t('components.combobox.required') : '');
});

function begin() {
    if (locked.value || opened.value) return;
    opened.value = true;
    active.value = visibleChoices.value.findIndex((option) => !option.disabled && Object.is(option.value, model.value));
    emit('open');
    if (props.searchPanel) void nextTick(revealActive);
}

function close(keepDraft = false) {
    const wasOpen = opened.value;
    opened.value = false;
    pendingMove = 0;
    active.value = -1;
    if (!keepDraft) {
        filtered.value = false;
        text.value = displayedValue.value;
    }
    if (wasOpen) emit('close');
}

function dismiss() {
    if (opened.value && props.resetOnSelect) emit('search', '');
    close(props.allowCustomValue && hasDraft.value);
}

function leave(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) dismiss();
}

function search(query) {
    if (locked.value) return;
    begin();
    pendingMove = 0;
    text.value = query;
    filtered.value = true;
    emit('search', query);
}

function openSearchPanel({ query, key }) {
    searchInput.value.focus({ preventScroll: true });
    begin();
    if (query) {
        search(query);
    } else if (key === 'ArrowDown' || key === 'ArrowUp') {
        move(key === 'ArrowDown' ? 1 : -1);
    }
}

function choose(item) {
    if (!item || item.disabled || locked.value) return;
    if (!props.resetOnSelect) model.value = item.value;
    close();
    if (props.resetOnSelect) {
        text.value = '';
        emit('search', '');
    } else {
        text.value = item.label;
    }
    emit('select', item);
}

function clear() {
    if (!canClear.value) return;
    const clearSelection = !hasDraft.value && props.clearableSelection;
    const retainRequiredSelection = required.value && !props.clearRequired && hasSelection.value;
    if (!retainRequiredSelection) model.value = null;
    close();
    if (!retainRequiredSelection) text.value = '';
    emit('search', '');
    if (clearSelection) emit('clear-selection');
    else if (!retainRequiredSelection) emit('clear');
    focus(false);
}

function focus(open = true) {
    focusOpensList = open;
    searchInput.value?.focus();
    focusOpensList = true;
}

function onInputFocus() {
    field?.onFocus();
    if (focusOpensList) begin();
}

defineExpose({ focus, openSearchPanel, input: searchInput });

function revealActive() {
    const item = visibleChoices.value[active.value];
    if (opened.value && item) combobox.value?.highlightItem(choiceKey(item.value), { focus: false });
}

// Mirror keyboard moves after Reka handles them. Opening alone must not accept its default highlight.
function afterNavigation(event) {
    const item = combobox.value?.highlightedElement;
    if (!opened.value || !item) return;
    const index = Number(item.dataset.index);
    active.value = index;
    if (event.key !== 'ArrowDown') return;
    let remaining = 0;
    for (let next = index + 1; next < visibleChoices.value.length; next++) {
        if (!visibleChoices.value[next].disabled && ++remaining === 2) return;
    }
    more();
}

function move(direction, boundary = false) {
    begin();
    const available = visibleChoices.value.flatMap((choice, index) => choice.disabled ? [] : [index]);
    if (!available.length) {
        pendingMove = direction;
        return;
    }
    const position = available.indexOf(active.value);
    const next = boundary || position === -1
        ? (direction > 0 ? 0 : available.length - 1)
        : Math.max(0, Math.min(available.length - 1, position + direction));

    active.value = available[next];
    if (direction > 0 && next >= available.length - 2) more();
    void nextTick(revealActive);
}

function keyboard(event) {
    if (locked.value || event.isComposing) {
        if (['Enter', 'Home', 'End', 'ArrowUp', 'ArrowDown'].includes(event.key)) event.stopImmediatePropagation();
        return;
    }
    const highlighted = combobox.value?.highlightedElement;
    const aligned = opened.value && active.value >= 0 && highlighted?.id === activeId.value;
    if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
        if (event.altKey) {
            event.stopImmediatePropagation();
            event.preventDefault();
            if (event.key === 'ArrowDown') begin();
            else dismiss();
            return;
        }
        // The listbox handles ordinary navigation. Preserve a pending move while a page is loading.
        if (aligned) return;
        event.stopImmediatePropagation();
        event.preventDefault();
        move(event.key === 'ArrowDown' ? 1 : -1);
    } else if (['Home', 'End'].includes(event.key)) {
        event.stopImmediatePropagation();
        if (!opened.value || !(event.ctrlKey || event.metaKey)) return;
        event.preventDefault();
        move(event.key === 'Home' ? 1 : -1, true);
    } else if (event.key === 'Enter' && props.allowCustomValue && active.value < 0) {
        // Keep the text visible and allow the enclosing search form to submit it.
        if (highlighted) event.stopImmediatePropagation();
        dismiss();
    } else if (event.key === 'Enter' && (props.searchPanel || props.resetOnSelect || (opened.value && (active.value >= 0 || filtered.value)))) {
        if (aligned && highlighted.isConnected && !event.ctrlKey && !event.metaKey && !event.altKey) return;
        event.stopImmediatePropagation();
        event.preventDefault();
        if (opened.value) choose(visibleChoices.value[active.value]);
    } else if (event.key === 'Enter' && active.value < 0 && highlighted) {
        event.stopImmediatePropagation();
    } else if (opened.value && event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        if (props.allowCustomValue) {
            close();
            emit('cancel');
        } else dismiss();
    }
}
</script>

<template>
    <ComboboxRoot ref="combobox" class="form-combobox" :open="opened" :model-value="choiceKey(model)"
        :disabled="unavailable" ignore-filter :highlight-on-hover="false" :reset-search-term-on-select="false"
        :reset-search-term-on-blur="false"
        @update:open="$event ? begin() : dismiss()" @focusout="leave">
        <InputGroup :icon="$slots.leading || ($slots.prefix && model != null && !filtered) ? undefined : icon ?? 'search'">
            <template #prefix>
                <span v-if="$slots.prefix && model != null && !filtered" class="form-affix"><slot name="prefix" /></span>
            </template>
            <template v-if="$slots.leading" #leading><slot name="leading" /></template>
            <ComboboxInput as-child :model-value="text" :focus-on-open="false" @update:model-value="search">
                <input ref="searchInput" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :name="undefined"
                    :data-validation-field="$attrs['data-validation-field'] || name"
                    :required="required && !satisfied && !readonly" type="text"
                    :aria-controls="listId" :aria-activedescendant="activeId"
                    :aria-autocomplete="$attrs['aria-autocomplete'] || 'list'"
                    :aria-busy="optionsLoading || control.loading.value || $attrs['aria-busy'] || undefined"
                    class="form-control" @focus="onInputFocus" @blur="field?.onBlur()" @click="begin"
                    @keydown.capture="keyboard" @keydown.up.down="afterNavigation">
            </ComboboxInput>
            <template #actions>
                <UiSpinner v-if="optionsLoading" :label="opened ? '' : undefined" size="sm" class="form-input-spinner" />
                <slot name="retry">
                    <InputActionButton v-if="optionsFailed && !optionsLoading" action="refresh" :disabled="locked"
                        :label="t('common.retry')" keep-focus @click="retry" />
                </slot>
                <slot name="actions" :locked="locked" />
                <FormClearButton v-if="canClear"
                    :label="!hasDraft && clearableSelection && clearSelectionLabel ? clearSelectionLabel : clearLabel ?? t('components.combobox.clear')" @click="clear" />
                <ComboboxTrigger v-if="!searchPanel" as-child :disabled="locked">
                    <InputActionButton :action="opened ? 'collapse' : 'expand'" :disabled="locked" tabindex="0"
                        :aria-controls="listId" keep-focus @click="focus(false)" />
                </ComboboxTrigger>
            </template>
        </InputGroup>
        <div v-show="opened" class="form-option-panel" @scroll.passive="onScroll">
            <ListboxContent as="ul" @scroll.passive="onScroll" :id="listId"
                :aria-labelledby="$attrs['aria-labelledby'] || control.labelId?.value"
                :aria-label="$attrs['aria-labelledby'] || control.labelId?.value ? undefined : ($attrs['aria-label'] || t('components.combobox.options'))">
                <template v-for="(item, index) in visibleChoices" :key="choiceKey(item.value)">
                    <li v-if="item.sectionTitle && item.sectionId !== visibleChoices[index - 1]?.sectionId"
                        role="presentation" aria-hidden="true" class="profession-category-title ui-row">
                        <UiIcon name="category" decorative /><bdi>{{ item.sectionTitle }}</bdi>
                    </li>
                    <ComboboxItem :id="itemId(index)"
                        as="li" :value="choiceKey(item.value)" :disabled="item.disabled" :text-value="item.label"
                        class="form-option" :aria-label="item.ariaLabel" :aria-description="item.description ?? item.sectionTitle"
                        :data-index="index" :data-active="index === active" @mousedown.prevent @select.prevent="choose(item)">
                        <slot name="option" :option="item">
                            <span v-if="showOptionIcons" class="form-select-choice">
                                <UiIcon :name="item.icon ?? icon ?? context?.icon.value ?? 'search'" decorative />
                                <span>{{ item.label }}</span>
                            </span>
                            <template v-else>{{ item.label }}</template>
                        </slot>
                        <ComboboxItemIndicator class="form-option-indicator">
                            <UiIcon name="confirm" color="primary" decorative />
                        </ComboboxItemIndicator>
                    </ComboboxItem>
                </template>
            </ListboxContent>
            <p v-if="opened && (optionsLoading || optionsFailed || !visibleChoices.length)" class="form-hint px-3 py-2" role="status">
                <slot v-if="optionsLoading" name="loading">{{ t('common.ui.loading') }}</slot>
                <template v-else-if="optionsFailed">{{ t('common.reference.unavailable') }}</template>
                <slot v-else name="empty">{{ emptyMessage ?? t('components.ui.no-matching-options') }}</slot>
            </p>
            <UiButton v-if="opened && hasMore && !optionsLoading && !optionsFailed" type="button" icon="expand"
                variant="ghost" size="sm" :aria-controls="listId" @mousedown.prevent @click="requestPage">
                {{ t('components.combobox.more') }}
            </UiButton>
        </div>
        <input v-if="name && model != null && !unavailable" type="hidden" :name="name" :value="model">
    </ComboboxRoot>
</template>

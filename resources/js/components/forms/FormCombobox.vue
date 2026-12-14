<script setup>
import { computed, inject, nextTick, ref, useTemplateRef, watch, watchEffect } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { fieldProps, formFieldKey, optionList, selectSearchKey, useFormControl } from './formContext';
import UiIcon from '../icons/UiIcon.vue';
import FormClearButton from './FormClearButton.vue';
import InputGroup from './InputGroup.vue';
import InputActionButton from './lazyInputActionButton';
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
    resetOnSelect: Boolean,
    searchPanel: Boolean,
    listboxId: String,
    allowCustomValue: Boolean,
    satisfied: Boolean,
    emptyMessage: String,
    requiredMessage: String,
    clearLabel: String,
    clearSelectionLabel: String,
});
const model = defineModel({ type: [String, Number, Boolean], default: null });
const emit = defineEmits(['search', 'select', 'clear', 'clear-selection', 'open', 'close', 'more', 'cancel']);
const control = useFormControl(props);
const context = inject(formFieldKey, null);
const showOptionIcons = Boolean(inject(selectSearchKey, null));
const { text: t } = useLanguageStore();
const { id, name, unavailable, locked, required, readonly } = control;
const searchInput = useTemplateRef('searchInput');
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
    const term = props.filter && filtered.value ? text.value.trim().toLocaleLowerCase() : '';
    return term ? options.value.filter((option) => option.label.toLocaleLowerCase().includes(term)) : options.value;
});
const listId = computed(() => props.listboxId ?? `${id.value}-listbox`);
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
        void move(direction, true);
        return;
    }
    // A list loaded on open must not silently select its first entry on Enter.
    active.value = choices.findIndex((option) => !option.disabled
        && ((filtered.value && text.value.trim()) || Object.is(option.value, model.value)));
});

function onScroll(event) {
    const panel = event.currentTarget;
    if (panel.scrollHeight - panel.scrollTop <= panel.clientHeight * 1.5) emit('more');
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

function search(event) {
    if (locked.value) return;
    begin();
    pendingMove = 0;
    text.value = event.target.value;
    filtered.value = true;
    if (!event.isComposing) emit('search', text.value);
}

function openSearchPanel({ query, key }) {
    searchInput.value.focus({ preventScroll: true });
    begin();
    if (query) {
        text.value = query;
        filtered.value = true;
    } else if (key === 'ArrowDown' || key === 'ArrowUp') {
        void move(key === 'ArrowDown' ? 1 : -1);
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

function toggleList() {
    if (opened.value) dismiss();
    else begin();
    focus(false);
}

defineExpose({ focus, openSearchPanel });

function revealActive() {
    document.getElementById(itemId(active.value))?.scrollIntoView?.({ block: 'nearest' });
}

async function move(direction, boundary = false) {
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
    if (direction > 0 && next >= available.length - 2) emit('more');
    await nextTick();
    revealActive();
}

function keyboard(event) {
    if (locked.value || event.isComposing) return;
    if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventDefault();
        move(event.key === 'ArrowDown' ? 1 : -1);
    } else if (opened.value && ['Home', 'End'].includes(event.key) && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        move(event.key === 'Home' ? 1 : -1, true);
    } else if (event.key === 'Enter' && props.allowCustomValue && active.value < 0) {
        // Keep the text visible and allow the enclosing search form to submit it.
        dismiss();
    } else if (event.key === 'Enter' && (props.resetOnSelect || (opened.value && (active.value >= 0 || filtered.value)))) {
        event.preventDefault();
        if (opened.value) choose(visibleChoices.value[active.value]);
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
    <div class="form-combobox" @focusout="leave">
        <InputGroup :icon="$slots.leading || ($slots.prefix && model != null && !filtered) ? undefined : icon ?? 'search'">
            <template #prefix>
                <span v-if="$slots.prefix && model != null && !filtered" class="form-affix"><slot name="prefix" /></span>
            </template>
            <template v-if="$slots.leading" #leading><slot name="leading" /></template>
            <input ref="searchInput" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :name="undefined"
                :data-validation-field="$attrs['data-validation-field'] || name"
                :required="required && !satisfied && !readonly" autocomplete="off" type="text" role="combobox"
                :aria-expanded="opened" :aria-controls="listId" :aria-activedescendant="activeId"
                :aria-autocomplete="$attrs['aria-autocomplete'] || (filter ? 'list' : 'none')"
                :aria-busy="optionsLoading || control.loading.value || $attrs['aria-busy'] || undefined"
                class="form-control" :value="text"
                @focus="focusOpensList && begin()" @click="begin" @input="search" @keydown="keyboard"
                @compositionend="emit('search', text)">
            <template #actions>
                <UiSpinner v-if="optionsLoading" size="sm" class="form-input-spinner" />
                <slot name="actions" :locked="locked" />
                <FormClearButton v-if="canClear"
                    :label="!hasDraft && clearableSelection && clearSelectionLabel ? clearSelectionLabel : clearLabel ?? t('components.combobox.clear')" @click="clear" />
                <InputActionButton v-if="!searchPanel" :action="opened ? 'collapse' : 'expand'" :disabled="locked" :aria-expanded="opened"
                    :aria-controls="listId" keep-focus @click="toggleList" />
            </template>
        </InputGroup>
        <div v-show="opened" class="form-option-panel" @scroll.passive="onScroll">
            <ul :id="listId" role="listbox" :aria-labelledby="control.labelId?.value" :aria-label="control.labelId?.value ? undefined : ($attrs['aria-label'] || t('components.combobox.options'))">
                <li v-for="(item, index) in visibleChoices" :id="itemId(index)" :key="index" role="option"
                    class="form-option" :aria-label="item.ariaLabel" :aria-description="item.description" :aria-selected="Object.is(model, item.value)" :aria-disabled="item.disabled || undefined"
                    :data-active="index === active" @mousedown.prevent @click="choose(item)">
                    <slot name="option" :option="item">
                        <span v-if="showOptionIcons" class="form-select-choice">
                            <UiIcon :name="item.icon ?? icon ?? context?.icon.value ?? 'search'" decorative />
                            <span>{{ item.label }}</span>
                        </span>
                        <template v-else>{{ item.label }}</template>
                    </slot>
                </li>
            </ul>
            <p v-if="opened && !visibleChoices.length" class="form-hint px-3 py-2" role="status"><slot name="empty">{{ emptyMessage ?? t(optionsLoading ? 'common.ui.loading' : 'components.ui.no-matching-options') }}</slot></p>
        </div>
        <input v-if="name && model != null && !unavailable" type="hidden" :name="name" :value="model">
    </div>
</template>

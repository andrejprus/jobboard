<script setup>
import { computed, nextTick, ref, watch, watchEffect } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { fieldProps, optionList, useFormControl } from './formContext';
import FormClearButton from './FormClearButton.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: { type: Array, default: () => [] },
    selectedLabel: String,
    filter: { type: Boolean, default: true },
    clearable: Boolean,
    resetOnSelect: Boolean,
    satisfied: Boolean,
    emptyMessage: String,
    requiredMessage: String,
    clearLabel: String,
});
const model = defineModel({ type: [String, Number, Boolean], default: null });
const emit = defineEmits(['search', 'select', 'clear', 'open', 'close']);
const control = useFormControl(props);
const { text: t } = useLanguageStore();
const { id, name, unavailable, locked, required, readonly } = control;
const searchInput = ref(null);
const text = ref('');
const opened = ref(false);
const filtered = ref(false);
const active = ref(-1);

const options = computed(() => optionList(props.options));
const selected = computed(() => options.value.find((option) => Object.is(option.value, model.value)));
const displayedValue = computed(() => selected.value?.label ?? props.selectedLabel ?? (model.value == null ? '' : String(model.value)));
const visibleChoices = computed(() => {
    const term = props.filter && filtered.value ? text.value.trim().toLocaleLowerCase() : '';
    return term ? options.value.filter((option) => option.label.toLocaleLowerCase().includes(term)) : options.value;
});
const listId = computed(() => `${id.value}-listbox`);
const itemId = (index) => `${listId.value}-${index}`;
const activeId = computed(() => opened.value && active.value >= 0 ? itemId(active.value) : undefined);

watch(displayedValue, (value) => {
    if (!opened.value || !filtered.value) text.value = value;
}, { immediate: true });

watch(visibleChoices, () => {
    if (opened.value) active.value = visibleChoices.value.findIndex((option) => !option.disabled);
});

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
}

function close() {
    const wasOpen = opened.value;
    opened.value = false;
    filtered.value = false;
    active.value = -1;
    text.value = displayedValue.value;
    if (wasOpen) emit('close');
}

function dismiss() {
    if (opened.value && props.resetOnSelect) emit('search', '');
    close();
}

function leave(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) dismiss();
}

function search(event) {
    if (locked.value) return;
    begin();
    text.value = event.target.value;
    filtered.value = true;
    if (!event.isComposing) emit('search', text.value);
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
    if (locked.value) return;
    model.value = null;
    close();
    text.value = '';
    emit('search', '');
    emit('clear');
    searchInput.value?.focus();
}

async function move(direction, boundary = false) {
    begin();
    const available = visibleChoices.value.flatMap((choice, index) => choice.disabled ? [] : [index]);
    if (available.length === 0) return;
    const position = available.indexOf(active.value);
    const next = boundary || position === -1
        ? (direction > 0 ? 0 : available.length - 1)
        : Math.max(0, Math.min(available.length - 1, position + direction));

    active.value = available[next];
    await nextTick();
    document.getElementById(itemId(active.value))?.scrollIntoView?.({ block: 'nearest' });
}

function keyboard(event) {
    if (locked.value || event.isComposing) return;
    if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventDefault();
        move(event.key === 'ArrowDown' ? 1 : -1);
    } else if (opened.value && ['Home', 'End'].includes(event.key) && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        move(event.key === 'Home' ? 1 : -1, true);
    } else if (event.key === 'Enter' && (opened.value || props.resetOnSelect)) {
        event.preventDefault();
        if (opened.value) choose(visibleChoices.value[active.value]);
    } else if (opened.value && event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        dismiss();
    }
}
</script>

<template>
    <div class="form-combobox" @focusout="leave">
        <div class="form-input-layout">
            <span v-if="$slots.prefix && model != null && !filtered" class="form-affix"><slot name="prefix" /></span>
            <input ref="searchInput" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :name="undefined"
                :data-validation-field="$attrs['data-validation-field'] || name"
                :required="required && !satisfied && !readonly" autocomplete="off" type="text" role="combobox"
                :aria-expanded="opened" :aria-controls="listId" :aria-activedescendant="activeId"
                :aria-autocomplete="$attrs['aria-autocomplete'] || (filter ? 'list' : 'none')" class="form-control" :value="text"
                @focus="begin" @input="search" @keydown="keyboard"
                @compositionend="emit('search', text)">
            <FormClearButton v-if="clearable && (model != null || text) && !locked"
                :label="clearLabel ?? t('components.combobox.clear')" @click="clear" />
        </div>
        <div v-show="opened" class="form-option-panel">
            <ul :id="listId" role="listbox" :aria-labelledby="control.labelId?.value" :aria-label="control.labelId?.value ? undefined : ($attrs['aria-label'] || t('components.combobox.options'))">
                <li v-for="(item, index) in visibleChoices" :id="itemId(index)" :key="index" role="option"
                    class="form-option" :aria-selected="Object.is(model, item.value)" :aria-disabled="item.disabled || undefined"
                    :data-active="index === active" @mousedown.prevent @click="choose(item)">
                    <slot name="option" :option="item">{{ item.label }}</slot>
                </li>
            </ul>
            <p v-if="!visibleChoices.length" class="form-hint px-3 py-2" role="status"><slot name="empty">{{ emptyMessage ?? t('components.ui.no-matching-options') }}</slot></p>
        </div>
        <input v-if="name && model != null && !unavailable" type="hidden" :name="name" :value="model">
    </div>
</template>

<script setup>
import { computed, inject, shallowRef, useTemplateRef, watch } from 'vue';
import UiIcon from '../icons/UiIcon.vue';
import UiCountryFlag from '../data-display/UiCountryFlag.vue';
import { fieldProps, formFieldKey, optionList, selectSearchKey, slotOptions, useFormControl } from './formContext';
import FormClearButton from './FormClearButton.vue';
import InputGroup from './InputGroup.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: { type: Array, default: () => [] },
    placeholder: String,
    emptyValue: { type: [String, Number, Boolean, null], default: '' },
    clearable: { type: Boolean, default: true },
    clearRequired: Boolean,
    flagKind: String,
});
const model = defineModel();
const control = useFormControl(props);
const { locked, readonly, unavailable, required, name } = control;
const items = computed(() => optionList(props.options));
const field = useTemplateRef('field');
const currentOption = computed(() => items.value.find(({ value }) => Object.is(value, model.value)));
const SearchPanel = inject(selectSearchKey, null);
const context = inject(formFieldKey, null);
const opening = shallowRef(null);
const expanded = computed(() => Boolean(opening.value && !locked.value));
const listId = computed(() => control.id.value + '-options');

watch([model, locked], () => { opening.value = null; });

function openSearch(event) {
    if (locked.value || event.defaultPrevented || event.isComposing || event.ctrlKey || event.metaKey) return;
    const key = event.key;
    const typeAhead = key?.length === 1 && key !== ' ' && !event.altKey;
    if (key && !typeAhead && !['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(key)) return;
    event.preventDefault();
    opening.value = expanded.value ? null : { query: typeAhead ? key : '', key };
}

function closeSearch(restore = false) {
    opening.value = null;
    if (restore) field.value?.focus({ preventScroll: true });
}

function changeIndex(index) {
    const select = field.value;
    if (locked.value || !select || index < 0) return;
    closeSearch(true);
    if (select.selectedIndex === index) return;
    // Vue reads the original option value (including numbers, false and null) on change.
    select.selectedIndex = index;
    select.dispatchEvent(new Event('input', { bubbles: true }));
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

function flag(option) {
    const code = option?.code ?? option?.value;
    if (typeof code !== 'string') return {};
    return props.flagKind === 'language' ? { locale: code } : { code };
}

function emptyIndex(nodes) {
    if (props.placeholder) return 0;
    const choices = nodes ? slotOptions(nodes) : items.value;
    return choices.findIndex(({ value, disabled }) => !disabled && (value === null || Object.is(value, props.emptyValue)));
}

function clear(nodes) {
    const selected = emptyIndex(nodes);
    if (selected < 0 || !field.value || locked.value || (required.value && !props.clearRequired)) return;
    field.value.selectedIndex = selected;
    field.value.dispatchEvent(new Event('change', { bubbles: true }));
    field.value.focus();
}
</script>

<template>
    <InputGroup class="form-select-layout" :icon="flagKind ? undefined : icon ?? 'category'">
        <select ref="field" v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :disabled="locked" class="form-control" :data-flag-kind="flagKind"
            :aria-expanded="SearchPanel ? expanded : undefined" :aria-controls="expanded ? listId : undefined"
            @mousedown="SearchPanel && $event.button === 0 && $event.preventDefault()"
            @click="SearchPanel && openSearch($event)" @keydown="SearchPanel && openSearch($event)">
            <option v-if="placeholder" data-empty-option :value="emptyValue" :disabled="required">{{ placeholder }}</option>
            <slot name="options">
                <option v-for="(option, index) in items" :key="index" :value="option.value" :disabled="option.disabled" :lang="option.lang" :dir="option.dir"><UiCountryFlag
                    v-if="flagKind" v-bind="flag(option)" loading="lazy" />{{ option.label }}</option>
            </slot>
        </select>
        <UiCountryFlag v-if="flagKind" v-bind="flag(currentOption ?? { value: model })" class="form-select-flag">
            <UiIcon v-if="SearchPanel" class="form-select-flag" :name="flagKind === 'language' ? 'languages' : 'location'" size="button" />
        </UiCountryFlag>
        <UiIcon :name="expanded ? 'collapse' : 'expand'" class="form-select-indicator" />
        <template #actions>
            <FormClearButton v-if="clearable && (!required || clearRequired) && !locked && model != null && model !== '' && !Object.is(model, emptyValue) && emptyIndex($slots.options?.()) >= 0"
                @click="clear($slots.options?.())" />
            <slot name="actions" :locked="locked" />
        </template>
    </InputGroup>
    <component :is="SearchPanel" v-if="expanded && field" :trigger="field" :opening="opening" :list-id="listId"
        :options="$slots.options ? slotOptions($slots.options()) : items" :flag-kind="flagKind" :placeholder="placeholder"
        :icon="icon ?? context?.icon.value ?? 'category'" @choose="changeIndex" @close="closeSearch" />
    <input v-if="readonly && !unavailable && name" type="hidden" :name="name" :value="model">
</template>

<script setup>
import { computed, ref } from 'vue';
import UiIcon from '../icons/UiIcon.vue';
import UiCountryFlag from '../data-display/UiCountryFlag.vue';
import { fieldProps, optionList, useFormControl } from './formContext';
import FormClearButton from './FormClearButton.vue';
import InputGroup from './InputGroup.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: { type: Array, default: () => [] },
    placeholder: String,
    emptyValue: { default: '' },
    clearable: { type: Boolean, default: true },
    clearRequired: Boolean,
    flagKind: String,
});
const model = defineModel();
const control = useFormControl(props);
const { locked, readonly, unavailable, required, name } = control;
const items = computed(() => optionList(props.options));
const field = ref(null);
const currentOption = computed(() => items.value.find(({ value }) => Object.is(value, model.value)));

function flag(option) {
    const code = option?.code ?? option?.value;
    if (typeof code !== 'string') return {};
    return props.flagKind === 'language' ? { locale: code } : { code };
}

function slotChoices(nodes, disabled = false) {
    return nodes.flatMap(({ type, props: attributes, children }) => {
        const locked = disabled || attributes?.disabled === '' || Boolean(attributes?.disabled);
        if (type === 'option') return [{ value: attributes?.value, disabled: locked }];
        return Array.isArray(children) ? slotChoices(children, locked) : [];
    });
}

function emptyIndex(nodes) {
    if (props.placeholder) return 0;
    const choices = nodes ? slotChoices(nodes) : items.value;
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
        <select ref="field" v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :disabled="locked" class="form-control" :data-flag-kind="flagKind">
            <option v-if="placeholder" data-empty-option :value="emptyValue" :disabled="required">{{ placeholder }}</option>
            <slot name="options">
                <option v-for="(option, index) in items" :key="index" :value="option.value" :disabled="option.disabled" :lang="option.lang" :dir="option.dir"><UiCountryFlag
                    v-if="flagKind" v-bind="flag(option)" loading="lazy" />{{ option.label }}</option>
            </slot>
        </select>
        <UiCountryFlag v-if="flagKind" v-bind="flag(currentOption ?? { value: model })" class="form-select-flag" />
        <UiIcon name="expand" class="form-select-indicator" />
        <template #actions>
            <FormClearButton v-if="clearable && (!required || clearRequired) && !locked && model != null && model !== '' && !Object.is(model, emptyValue) && emptyIndex($slots.options?.()) >= 0"
                @click="clear($slots.options?.())" />
            <slot name="actions" :locked="locked" />
        </template>
    </InputGroup>
    <input v-if="readonly && !unavailable && name" type="hidden" :name="name" :value="model">
</template>

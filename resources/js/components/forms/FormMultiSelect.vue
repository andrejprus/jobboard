<script setup>
import { computed, useTemplateRef } from 'vue';
import { useLanguageStore } from '@/stores/language';
import FormCombobox from './FormCombobox.vue';
import InputActionButton from './InputActionButton.vue';
import InputGroup from './InputGroup.vue';
import InputSelections from './InputSelections.vue';
import { fieldProps, optionList, slotOptions, useCompositeField, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, searchable: Boolean, missingLabel: String, options: { type: Array, default: () => [] }, size: { type: Number, default: 5 }, clearable: { type: Boolean, default: true } });
const model = defineModel({ type: Array, default: () => [] });
const control = useFormControl(props);
const { locked, readonly, unavailable, required, name } = control;
const { text: t } = useLanguageStore();
const items = computed(() => optionList(props.options));
const field = useTemplateRef('field');
const combobox = useTemplateRef('combobox');
const { onFocus, onBlur } = useCompositeField(control, () => field.value ?? combobox.value?.input, () => model.value);
const remaining = computed(() => {
    const chosen = new Set(model.value);
    return items.value.filter(({ value }) => !chosen.has(value));
});
const selected = computed(() => (model.value ?? []).map((value) => items.value.find((option) => Object.is(option.value, value))
    ?? { value, label: props.missingLabel ?? t('common.reference.unavailable') }));
const canClear = computed(() => props.clearable && selected.value.length > 0 && !required.value && !locked.value);

function select({ value }) {
    if (locked.value || model.value?.includes(value)) return;
    model.value = [...(model.value ?? []), value];
}

function remove(value) {
    if (locked.value) return;
    model.value = model.value.filter((selectedValue) => !Object.is(selectedValue, value));
    if (combobox.value) combobox.value.focus(false);
    else field.value?.focus();
}

function clear() {
    if (!canClear.value) return;
    model.value = [];
    field.value?.focus();
}

function selectedOptions(nodes) {
    if (!nodes) return selected.value;
    const labels = new Map(slotOptions(nodes).map(({ value, label }) => [value ?? label, label]));
    return selected.value.map((item) => ({ ...item, label: labels.get(item.value) ?? item.label }));
}
</script>

<template>
    <div v-if="searchable || $slots.option" class="form-stack">
        <FormCombobox :icon="icon" ref="combobox" v-bind="{ ...$attrs, ...control.attributes($attrs) }" name="" :data-validation-field="name" reset-on-select
            @focus="onFocus" @blur="onBlur"
            :clearable="clearable" :clearable-selection="canClear" :clear-selection-label="t('components.selection.clearAll')"
            :options="remaining" :satisfied="selected.length > 0" @select="select" @clear-selection="clear">
            <template v-if="$slots.actions" #actions="actions"><slot name="actions" v-bind="actions" /></template>
            <template #option="{ option }"><slot name="option" :option="option">{{ option.label }}</slot></template>
        </FormCombobox>
        <InputSelections :items="selected" :locked="locked" @remove="remove($event.value)">
            <template #default="{ item }"><slot name="option" :option="item">{{ item.label }}</slot></template>
        </InputSelections>
    </div>
    <div v-else class="form-stack">
        <InputGroup :icon="icon ?? 'category'">
            <select ref="field" v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :disabled="locked" :size="size" multiple class="form-control"
                @focus="onFocus" @blur="onBlur">
                <slot name="options">
                    <option v-for="(option, index) in items" :key="index" :value="option.value" :disabled="option.disabled">{{ option.label }}</option>
                </slot>
            </select>
            <template v-if="canClear" #actions>
                <InputActionButton action="clear" :label="t('components.selection.clearAll')" @click="clear" />
            </template>
        </InputGroup>
        <InputSelections :items="selectedOptions($slots.options?.())" :locked="locked" @remove="remove($event.value)" />
    </div>
    <template v-if="(searchable || $slots.option || readonly) && !unavailable && name">
        <input v-for="(value, index) in model" :key="index" type="hidden" :name="name" :value="value">
    </template>
</template>

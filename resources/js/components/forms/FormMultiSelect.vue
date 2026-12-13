<script setup>
import { computed, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';
import FormCombobox from './FormCombobox.vue';
import InputActionButton from './InputActionButton.vue';
import InputGroup from './InputGroup.vue';
import InputSelections from './InputSelections.vue';
import { fieldProps, optionList, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, missingLabel: String, options: { type: Array, default: () => [] }, size: { type: Number, default: 5 }, clearable: { type: Boolean, default: true } });
const model = defineModel({ type: Array, default: () => [] });
const control = useFormControl(props);
const { locked, readonly, unavailable, required, name } = control;
const { text: t } = useLanguageStore();
const items = computed(() => optionList(props.options));
const field = ref(null);
const combobox = ref(null);
const remaining = computed(() => items.value.filter(({ value }) => !model.value?.includes(value)));
const selected = computed(() => (model.value ?? []).map((value) => items.value.find((option) => Object.is(option.value, value))
    ?? { value, label: props.missingLabel ?? String(value) }));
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

function slotChoices(nodes) {
    return nodes.flatMap(({ type, props: attrs, children }) => {
        if (type !== 'option') return Array.isArray(children) ? slotChoices(children) : [];
        const label = String(attrs?.label ?? children ?? attrs?.value ?? '');
        return [{ value: attrs?.value ?? label, label }];
    });
}

function selectedOptions(nodes) {
    if (!nodes) return selected.value;
    const labels = new Map(slotChoices(nodes).map((item) => [item.value, item.label]));
    return selected.value.map((item) => ({ ...item, label: labels.get(item.value) ?? item.label }));
}
</script>

<template>
    <div v-if="$slots.option" class="form-stack">
        <FormCombobox :icon="icon" ref="combobox" v-bind="{ ...$attrs, ...control.attributes($attrs) }" name="" :data-validation-field="name" reset-on-select
            :clearable="clearable" :clearable-selection="canClear" :clear-selection-label="t('components.selection.clearAll')"
            :options="remaining" :satisfied="selected.length > 0" @select="select" @clear-selection="clear">
            <template v-if="$slots.actions" #actions="actions"><slot name="actions" v-bind="actions" /></template>
            <template #option="{ option }"><slot name="option" :option="option" /></template>
        </FormCombobox>
        <InputSelections :items="selected" :locked="locked" @remove="remove($event.value)">
            <template #default="{ item }"><slot name="option" :option="item" /></template>
        </InputSelections>
    </div>
    <div v-else class="form-stack">
        <InputGroup :icon="icon ?? 'category'">
            <select ref="field" v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :disabled="locked" :size="size" multiple class="form-control">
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
    <template v-if="($slots.option || readonly) && !unavailable && name">
        <input v-for="(value, index) in model" :key="index" type="hidden" :name="name" :value="value">
    </template>
</template>

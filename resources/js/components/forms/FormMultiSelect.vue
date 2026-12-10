<script setup>
import { computed, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';
import FormCombobox from './FormCombobox.vue';
import FormClearButton from './FormClearButton.vue';
import { fieldProps, optionList, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, options: { type: Array, default: () => [] }, size: { type: Number, default: 5 } });
const model = defineModel({ type: Array, default: () => [] });
const control = useFormControl(props);
const { locked, readonly, unavailable, required, name, labelId } = control;
const { text: t } = useLanguageStore();
const items = computed(() => optionList(props.options));
const field = ref(null);
const remaining = computed(() => items.value.filter(({ value }) => !model.value?.includes(value)));
const selected = computed(() => (model.value ?? []).map((value) => items.value.find((option) => Object.is(option.value, value))
    ?? { value, label: String(value) }));

function select({ value }) {
    model.value = [...(model.value ?? []), value];
}

function remove(value) {
    model.value = model.value.filter((selectedValue) => !Object.is(selectedValue, value));
}

function clear() {
    model.value = [];
    field.value?.focus();
}
</script>

<template>
    <div v-if="$slots.option" class="form-stack">
        <FormCombobox v-bind="{ ...$attrs, ...control.attributes($attrs) }" name="" :data-validation-field="name" reset-on-select clearable
            :options="remaining" :satisfied="selected.length > 0" @select="select">
            <template #option="{ option }"><slot name="option" :option="option" /></template>
        </FormCombobox>
        <ul v-if="selected.length" class="form-chip-list" :aria-labelledby="labelId">
            <li v-for="option in selected" :key="option.value" class="form-chip">
                <slot name="option" :option="option" />
                <FormClearButton v-if="!locked" :label="t('common.actions.removeNamed', undefined, { name: option.label })"
                    @click="remove(option.value)" />
                <input v-if="name && !unavailable" type="hidden" :name="name" :value="option.value">
            </li>
        </ul>
    </div>
    <div v-else class="form-input-layout items-start">
        <select ref="field" v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :disabled="locked" :size="size" multiple class="form-control">
            <slot name="options">
                <option v-for="(option, index) in items" :key="index" :value="option.value" :disabled="option.disabled">{{ option.label }}</option>
            </slot>
        </select>
        <FormClearButton v-if="model?.length && !required && !locked" @click="clear" />
    </div>
    <template v-if="!$slots.option && readonly && !unavailable && name">
        <input v-for="(value, index) in model" :key="index" type="hidden" :name="name" :value="value">
    </template>
</template>

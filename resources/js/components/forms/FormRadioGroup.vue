<script setup>
import { computed } from 'vue';
import UiIcon from '../icons/UiIcon.vue';
import { fieldProps, optionList, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, options: { type: Array, default: () => [] }, label: String });
const model = defineModel();
const control = useFormControl(props);
const { id, name, locked, readonly, unavailable, required } = control;
const options = computed(() => optionList(props.options));

function optionId(index) {
    return index === 0 ? id.value : `${id.value}-option-${index}`;
}

function ids() {
    return props.label ? `${id.value}-legend` : control.labelId?.value;
}
</script>

<template>
    <fieldset v-bind="{ ...$attrs, ...control.attributes($attrs, { labelId: ids() }) }" :id="`${id}-group`"
        :disabled="locked" class="form-choice-list form-stack">
        <legend v-if="label" :id="ids()" class="form-legend"><UiIcon :name="icon ?? 'category'" class="me-1" decorative /> {{ label }}</legend>
        <label v-for="(option, index) in options" :key="index" class="form-choice" :for="optionId(index)">
            <input v-model="model" :id="optionId(index)" type="radio" class="form-choice-input" :name="name || id"
                :value="option.value" :disabled="option.disabled" :required="required">
            <UiIcon v-if="!$slots.option || option.icon || icon" :name="option.icon ?? icon ?? 'category'" decorative />
            <span><slot name="option" :option="option">{{ option.label }}</slot></span>
        </label>
    </fieldset>
    <input v-if="readonly && !unavailable && name && model != null" type="hidden" :name="name" :value="model">
</template>

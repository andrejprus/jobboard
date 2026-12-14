<script setup>
import { computed, useTemplateRef } from 'vue';
import { Label, RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import UiIcon from '../icons/UiIcon.vue';
import { fieldProps, optionList, useCompositeField, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, options: { type: Array, default: () => [] }, label: String });
const model = defineModel();
const control = useFormControl(props);
const { id, name, locked, readonly, unavailable, required } = control;
const options = computed(() => optionList(props.options));
const selectedIndex = computed(() => options.value.findIndex(({ value }) => Object.is(value, model.value)));
const firstAvailable = computed(() => Math.max(0, options.value.findIndex(option => !option.disabled)));
const group = useTemplateRef('group');
const { onFocus, onBlur } = useCompositeField(control,
    () => group.value?.querySelector('input:checked:not(:disabled)') ?? group.value?.querySelector('input:not(:disabled)'),
    () => model.value);

function optionId(index) {
    return index === firstAvailable.value ? id.value : `${id.value}-option-${index}`;
}

function ids() {
    return props.label ? `${id.value}-legend` : control.labelId?.value;
}
</script>

<template>
    <RadioGroupRoot as-child :model-value="selectedIndex" :disabled="locked" :required="required">
        <fieldset ref="group" v-bind="{ ...$attrs, ...control.attributes($attrs, { labelId: ids() }) }" :id="`${id}-group`"
            @focusin="onFocus" @focusout="onBlur"
            :disabled="locked" class="form-choice-list form-stack">
            <legend v-if="label" :id="ids()" class="form-legend"><UiIcon :name="icon ?? 'category'" class="me-1" decorative /> {{ label }}</legend>
            <Label v-for="(option, index) in options" :key="index" class="form-choice" :for="optionId(index)">
                <RadioGroupItem v-slot="{ checked, disabled }" as-child :value="index" :disabled="option.disabled">
                    <input :id="optionId(index)" type="radio" class="form-choice-input" :name="name || id"
                        v-bind="control.feedback($attrs)"
                        :value="option.value" :disabled="disabled" :required="required" :checked="checked"
                        @change="!disabled && $event.target.checked && (model = option.value)">
                </RadioGroupItem>
                <UiIcon v-if="!$slots.option || option.icon || icon" :name="option.icon ?? icon ?? 'category'" decorative />
                <span><slot name="option" :option="option">{{ option.label }}</slot></span>
            </Label>
        </fieldset>
    </RadioGroupRoot>
    <input v-if="readonly && !unavailable && name && model != null" type="hidden" :name="name" :value="model">
</template>

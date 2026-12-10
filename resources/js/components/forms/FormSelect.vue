<script setup>
import { computed, ref } from 'vue';
import { fieldProps, optionList, useFormControl } from './formContext';
import FormClearButton from './FormClearButton.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: { type: Array, default: () => [] },
    placeholder: String,
    emptyValue: { default: '' },
});
const model = defineModel();
const control = useFormControl(props);
const { locked, readonly, unavailable, required, name } = control;
const items = computed(() => optionList(props.options));
const field = ref(null);

function clear() {
    model.value = props.emptyValue;
    field.value?.focus();
}
</script>

<template>
    <div class="form-input-layout">
        <select ref="field" v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :disabled="locked" class="form-control">
            <option v-if="placeholder" :value="emptyValue" :disabled="required">{{ placeholder }}</option>
            <slot name="options">
                <option v-for="(option, index) in items" :key="index" :value="option.value" :disabled="option.disabled" :lang="option.lang" :dir="option.dir">{{ option.label }}</option>
            </slot>
        </select>
        <FormClearButton v-if="placeholder && !required && !locked && model != null && model !== '' && !Object.is(model, emptyValue)" @click="clear" />
    </div>
    <input v-if="readonly && !unavailable && name" type="hidden" :name="name" :value="model">
</template>

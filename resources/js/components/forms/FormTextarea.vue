<script setup>
import '../../../scss/components/_form-textarea.scss';
import { ref } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormClearButton from './FormClearButton.vue';
import FormFieldControl from './FormFieldControl.vue';
import InputGroup from './InputGroup.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, rows: { type: [Number, String], default: 4 }, clearable: { type: Boolean, default: true } });
const model = defineModel({ type: String, default: '' });
const control = useFormControl(props);
const field = ref(null);

function clear() {
    model.value = '';
    field.value?.focus();
}
</script>

<template>
    <InputGroup class="form-textarea-layout" :icon="icon ?? 'document'">
        <FormFieldControl :id="control.id.value" :value="model">
            <textarea ref="field" v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :rows="rows" class="form-control" />
        </FormFieldControl>
        <template #actions>
            <FormClearButton v-if="clearable && model && !control.locked.value" @click="clear" />
            <slot name="actions" :id="control.id.value" :locked="control.locked.value" />
        </template>
    </InputGroup>
</template>

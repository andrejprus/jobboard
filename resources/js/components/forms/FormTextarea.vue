<script setup>
import { ref } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormClearButton from './FormClearButton.vue';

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
    <div class="form-input-layout items-start">
        <textarea ref="field" v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :rows="rows" class="form-control" />
        <FormClearButton v-if="clearable && model && !control.locked.value" @click="clear" />
    </div>
</template>

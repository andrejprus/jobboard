<script setup>
import { fieldProps, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, rows: { type: [Number, String], default: 4 } });
const model = defineModel({ type: String, default: '' });
const control = useFormControl(props);
</script>

<template>
    <textarea v-model="model" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :rows="rows" class="form-control form-textarea" />
</template>

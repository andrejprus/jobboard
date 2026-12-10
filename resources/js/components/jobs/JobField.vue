<script setup>
import { computed } from 'vue';
import { FormField, FormInput } from '@/components/forms';
import { fieldId } from '@/modules/jobs/schemas/jobFormFields';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    control: { type: Object, default: undefined },
    description: { type: String, default: '' },
    errors: { type: Object, default: () => ({}) },
    required: Boolean,
    disabled: Boolean,
});
const model = defineModel();
const error = computed(() => props.errors[props.name] ?? Object.entries(props.errors).find(([key]) => key.startsWith(props.name + '.'))?.[1]);
</script>

<template>
  <FormField :id="fieldId(name)" :label="label" :name="name" :description="description" :error="error" :required="required" :disabled="disabled">
    <slot>
      <component :is="control ?? FormInput" v-model="model" v-bind="$attrs" />
    </slot>
  </FormField>
</template>

<script setup>
import { computed, defineAsyncComponent, inject } from 'vue';
import { FormField, FormInput } from '@/components/forms';
import InputActionButton from '@/components/forms/lazyInputActionButton';
import { jobFieldActionsKey, resolveJobFieldActions } from '@/modules/jobs/schemas/jobFieldActions';
import { fieldId } from '@/modules/jobs/schemas/jobFormFields';

defineOptions({ inheritAttrs: false });
const FormCopyAction = defineAsyncComponent(() => import('@/components/forms/FormCopyAction.vue'));
const props = defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    control: { type: Object, default: undefined },
    description: { type: String, default: '' },
    errors: { type: Object, default: () => ({}) },
    required: Boolean,
    disabled: Boolean,
    actionSettings: Object,
});
const model = defineModel();
const settings = inject(jobFieldActionsKey, null);
const actions = computed(() => resolveJobFieldActions(props.name, props.actionSettings ?? settings?.value));
const error = computed(() => props.errors[props.name] ?? Object.entries(props.errors).find(([key]) => key.startsWith(props.name + '.'))?.[1]);

function reset() {
    model.value = actions.value.reset;
    document.getElementById(fieldId(props.name))?.focus();
}
</script>

<template>
  <FormField :id="fieldId(name)" :label="label" :name="name" :description="description" :error="error" :required="required" :disabled="disabled"
    :action-appearance="actions">
    <slot>
      <component :is="control ?? FormInput" v-model="model" v-bind="$attrs" :clearable="actions?.clearable === false ? false : $attrs.clearable">
        <template v-if="actions?.copyable && actions.copyFirst" #before-actions="{ locked }">
          <FormCopyAction :value="model" :disabled="locked" />
        </template>
        <template v-if="actions?.copyable || actions?.reset !== undefined" #actions="{ locked }">
          <FormCopyAction v-if="actions.copyable && !actions.copyFirst" :value="model" :disabled="locked" />
          <InputActionButton v-if="actions.reset !== undefined && model !== actions.reset && !locked"
            action="reset" keep-focus @click="reset" />
        </template>
      </component>
    </slot>
  </FormField>
</template>

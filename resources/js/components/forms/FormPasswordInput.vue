<script setup>
import { ref } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormInput from './FormInput.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    showLabel: { type: String, default: 'Show password' },
    hideLabel: { type: String, default: 'Hide password' },
});
const model = defineModel();
const visible = ref(false);
const control = useFormControl(props);
const { id, unavailable } = control;
</script>

<template>
    <div class="form-actions">
        <div class="min-w-0 flex-1">
            <FormInput v-model="model" autocomplete="current-password" v-bind="{ ...$attrs, ...control.attributes($attrs) }"
                :id="id" :type="visible ? 'text' : 'password'" />
        </div>
        <button type="button" class="form-action" :disabled="unavailable" :aria-controls="id" :aria-pressed="visible"
            @click="visible = !visible">{{ visible ? hideLabel : showLabel }}</button>
    </div>
</template>

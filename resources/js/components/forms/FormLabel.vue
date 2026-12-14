<script setup>
import { inject } from 'vue';
import { Label } from 'reka-ui';
import UiIcon from '../icons/UiIcon.vue';
import { formFieldKey } from './formContext';

defineProps({ for: String, id: String, required: Boolean, icon: String });
const field = inject(formFieldKey, null);
function focusEditor(event) {
    const control = event.currentTarget.htmlFor ? document.getElementById(event.currentTarget.htmlFor) : null;
    if (control?.getAttribute('role') === 'textbox' && control.hasAttribute('contenteditable')) control.focus();
}
</script>

<template>
    <Label :id="$props.id || field?.labelId.value" :for="$props.for || field?.id.value" class="form-label" @click="focusEditor">
        <UiIcon v-if="!field?.inlineIcons?.value" :name="icon ?? field?.icon.value ?? 'edit'" class="me-1" decorative />
        <span><slot /><span v-if="required || field?.required.value" class="form-required" aria-hidden="true"> *</span></span>
    </Label>
</template>

<script setup>
import { useSlots } from 'vue';
import { descriptionIds, fieldProps, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, type: { type: String, default: 'text' } });
const [model, modifiers] = defineModel();
const slots = useSlots();
const control = useFormControl(props);
const { id } = control;

function update(event) {
    if (control.locked.value || event.target.composing) return;
    const value = event.target.value;
    if (props.type === 'number' || modifiers.number) {
        model.value = value !== '' && Number.isFinite(Number(value)) ? Number(value) : null;
    } else {
        model.value = modifiers.trim ? value.trim() : value;
    }
}

function finishComposition(event) {
    event.target.composing = false;
    update(event);
}
</script>

<template>
    <div class="form-input-layout">
        <span v-if="slots.prefix" :id="`${id}-prefix`" class="form-affix"><slot name="prefix" /></span>
        <input v-bind="{ ...$attrs, ...control.attributes($attrs, { describedBy: descriptionIds(slots.prefix && `${id}-prefix`, slots.suffix && `${id}-suffix`) }) }"
            :type="type" :value="model ?? ''" class="form-control" @input="update"
            @compositionstart="$event.target.composing = true" @compositionend="finishComposition">
        <span v-if="slots.suffix" :id="`${id}-suffix`" class="form-affix"><slot name="suffix" /></span>
    </div>
</template>

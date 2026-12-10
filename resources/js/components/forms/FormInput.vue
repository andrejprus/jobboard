<script setup>
import { computed, ref, useSlots } from 'vue';
import { descriptionIds, fieldProps, useFormControl } from './formContext';
import FormClearButton from './FormClearButton.vue';
import UiIcon from '../icons/UiIcon.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, type: { type: String, default: 'text' }, clearable: { type: Boolean, default: true } });
const [model, modifiers] = defineModel();
const slots = useSlots();
const control = useFormControl(props);
const { id, locked } = control;
const field = ref(null);
const typeIcons = { search: 'search', email: 'email', tel: 'phone' };
const prefixIcon = computed(() => typeIcons[props.type]);
const numeric = computed(() => props.type === 'number' || modifiers.number);
const clearableTypes = ['text', 'search', 'email', 'tel', 'url', 'password', 'number', 'date', 'time', 'datetime-local', 'month', 'week'];
const canClear = computed(() => props.clearable && clearableTypes.includes(props.type) && model.value != null && model.value !== '' && !locked.value);

function clear() {
    model.value = numeric.value ? null : '';
    field.value?.focus();
}

function update(event) {
    if (control.locked.value || event.target.composing) return;
    const value = event.target.value;
    if (numeric.value) {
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
        <span v-else-if="prefixIcon" class="form-affix" aria-hidden="true"><UiIcon :name="prefixIcon" size="button" /></span>
        <input ref="field" v-bind="{ ...$attrs, ...control.attributes($attrs, { describedBy: descriptionIds(slots.prefix && `${id}-prefix`, slots.suffix && `${id}-suffix`) }) }"
            :type="type" :value="model ?? ''" class="form-control" @input="update"
            @compositionstart="$event.target.composing = true" @compositionend="finishComposition">
        <span v-if="slots.suffix" :id="`${id}-suffix`" class="form-affix"><slot name="suffix" /></span>
        <FormClearButton v-if="canClear" @click="clear" />
    </div>
</template>

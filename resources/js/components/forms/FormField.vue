<script setup>
import { computed, provide, useId, useSlots } from 'vue';
import { fieldProps, formFieldKey } from './formContext';
import { fieldIcon } from './fieldIcons';
import FormLabel from './FormLabel.vue';
import FormDescription from './FormDescription.vue';
import FormError from './FormError.vue';

const props = defineProps({
    ...fieldProps,
    label: String,
    description: String,
    error: [String, Array],
    hideErrorText: Boolean,
    actionAppearance: Object,
});

const slots = useSlots();
const generatedId = useId();
const id = computed(() => props.id || generatedId);
const labelId = computed(() => props.label || slots.label ? `${id.value}-label` : undefined);
const descriptionId = computed(() => props.description || slots.description ? `${id.value}-description` : undefined);
const errors = computed(() => Array.isArray(props.error) ? props.error.filter(Boolean) : props.error ? [props.error] : []);
const errorId = computed(() => errors.value.length || slots.error ? `${id.value}-error` : undefined);
const invalid = computed(() => props.invalid || Boolean(errorId.value));

provide(formFieldKey, {
    id, labelId, descriptionId, errorId, invalid,
    icon: computed(() => props.icon ?? fieldIcon(props.name ?? props.id)),
    name: computed(() => props.name),
    disabled: computed(() => props.disabled),
    readonly: computed(() => props.readonly),
    loading: computed(() => props.loading),
    label: computed(() => props.label),
    actionAppearance: computed(() => props.actionAppearance),
    required: computed(() => props.required),
});
const controlProps = computed(() => ({
    id: id.value,
    name: props.name,
    disabled: props.disabled || props.loading,
    readonly: props.readonly,
    required: props.required,
    'aria-busy': props.loading || undefined,
    'aria-invalid': invalid.value || undefined,
    'aria-errormessage': errorId.value,
    'aria-describedby': [descriptionId.value, errorId.value].filter(Boolean).join(' ') || undefined,
}));
</script>

<template>
    <div class="form-field">
        <FormLabel v-if="labelId"><slot name="label">{{ label }}</slot></FormLabel>
        <FormDescription v-if="descriptionId"><slot name="description">{{ description }}</slot></FormDescription>
        <slot :control-props="controlProps" :id="id" />
        <FormError v-if="errorId" :messages="errors" :visually-hidden="hideErrorText">
            <template v-if="$slots.error" #default><slot name="error" :errors="errors" /></template>
        </FormError>
    </div>
</template>

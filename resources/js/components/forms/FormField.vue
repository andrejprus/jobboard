<script setup>
import { computed, inject, onUpdated, provide, ref, useId, useSlots, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { liveFormKey, useLiveValidation } from './liveValidation';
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
const root = ref(null);
const inherited = inject(liveFormKey, null);
const validation = inherited ?? useLiveValidation(root);
const language = useLanguageStore();
const liveErrors = computed(() => validation.issues.value.filter((entry) => entry.group === root.value && !entry.announced)
    .map(({ issue }) => issue.message ?? language.text(issue.key, undefined, issue.values)).filter(Boolean));
const externalErrors = computed(() => validation.stale(props.name || props.id) ? []
    : Array.isArray(props.error) ? props.error.filter(Boolean) : props.error ? [props.error] : []);
const errors = computed(() => props.hideErrorText && liveErrors.value.length ? liveErrors.value
    : [...new Set([...externalErrors.value, ...liveErrors.value])]);
onUpdated(validation.schedule);
if (!inherited) watch(() => language.current, validation.schedule, { flush: 'post' });
const errorId = computed(() => errors.value.length || slots.error ? `${id.value}-error` : undefined);
const invalid = computed(() => props.invalid || Boolean(errorId.value));
const guidance = computed(() => !invalid.value && validation.guidance.value?.group === root.value ? validation.guidance.value?.issue : undefined);
const descriptionId = computed(() => props.description || slots.description ? `${id.value}-description` : guidance.value ? `${id.value}-hint` : undefined);

let activeIcons = 0;
const inlineIcons = ref(false);
function useInlineIcon() {
    activeIcons++;
    inlineIcons.value = true;
    return () => { inlineIcons.value = --activeIcons > 0; };
}

provide(formFieldKey, {
    id, labelId, descriptionId, errorId, invalid,
    inlineIcons, useInlineIcon,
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
    <div ref="root" class="form-field" :data-form-field="name || id" v-on="inherited ? {} : validation.events">
        <FormLabel v-if="labelId"><slot name="label">{{ label }}</slot></FormLabel>
        <FormDescription v-if="description || $slots.description"><slot name="description">{{ description }}</slot></FormDescription>
        <slot :control-props="controlProps" :id="id" />
        <FormDescription v-if="guidance && !description && !$slots.description" data-live-guidance aria-live="polite">
            {{ language.text(guidance.key, undefined, guidance.values) }}
        </FormDescription>
        <FormError v-if="errorId" :messages="errors" :polite="!!liveErrors.length" :visually-hidden="hideErrorText && !liveErrors.length">
            <template v-if="$slots.error" #default><slot name="error" :errors="errors" /></template>
        </FormError>
    </div>
</template>

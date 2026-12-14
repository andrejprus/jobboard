<script setup>
import { computed, inject, onUpdated, provide, ref, useId, useSlots, watch } from 'vue';
import { FieldDescription, FieldError, FieldRoot, FieldValidity } from 'reka-ui';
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
    localError: String,
    hideErrorText: Boolean,
    actionAppearance: Object,
});

const slots = useSlots();
const generatedId = useId();
const id = computed(() => props.id || generatedId);
const parent = inject(formFieldKey, null);
// A group can point its label at the first control. Its own messages still need distinct ids.
const messageBase = computed(() => parent?.id.value === id.value ? generatedId : id.value);
const labelId = computed(() => props.label || slots.label ? `${messageBase.value}-label` : undefined);
const root = ref(null);
const inherited = inject(liveFormKey, null);
const validation = inherited ?? useLiveValidation(root);
if (!inherited) provide(liveFormKey, validation);
const language = useLanguageStore();
const localInvalid = ref(false);
const issues = computed(() => validation.issues.value.filter(entry => entry.group === root.value));
const liveErrors = computed(() => issues.value.filter(entry => !entry.announced)
    .map(({ issue }) => issue.message ?? language.text(issue.key, undefined, issue.values)).filter(Boolean));
const externalErrors = computed(() => validation.stale(props.name || props.id) ? []
    : Array.isArray(props.error) ? props.error.filter(Boolean) : props.error ? [props.error] : []);
const errors = computed(() => props.hideErrorText && liveErrors.value.length ? liveErrors.value
    : [...new Set([props.localError, ...externalErrors.value, ...liveErrors.value].filter(Boolean))]);
onUpdated(validation.schedule);
if (!inherited) watch(() => language.current, validation.schedule, { flush: 'post' });
const errorId = computed(() => errors.value.length || slots.error ? `${messageBase.value}-error` : undefined);
const invalid = computed(() => props.invalid || localInvalid.value || issues.value.length > 0 || Boolean(errorId.value));
const guidance = computed(() => !invalid.value && validation.guidance.value?.group === root.value ? validation.guidance.value?.issue : undefined);
const descriptionId = computed(() => props.description || slots.description ? `${messageBase.value}-description` : guidance.value ? `${messageBase.value}-hint` : undefined);

let activeIcons = 0;
const inlineIcons = ref(false);
function useInlineIcon() {
    activeIcons++;
    inlineIcons.value = true;
    return () => { inlineIcons.value = --activeIcons > 0; };
}

provide(formFieldKey, {
    id, labelId, descriptionId, errorId, invalid, localInvalid,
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
    <!-- Controls own their submitted names, including individual options and range bounds.
         UiForm owns rule timing and translations. Reka reflects the resulting validity. -->
    <FieldRoot as-child :required="required" :disabled="disabled || loading" :invalid="invalid" validation-mode="onSubmit">
        <div ref="root" class="form-field" :data-form-field="name || id" v-on="inherited ? {} : validation.events">
            <FormLabel v-if="labelId" :key="labelId" field-label><slot name="label">{{ label }}</slot></FormLabel>
            <FieldDescription v-if="description || $slots.description" :id="descriptionId" :key="descriptionId" as-child>
                <FormDescription><slot name="description">{{ description }}</slot></FormDescription>
            </FieldDescription>
            <FieldValidity v-slot="{ validity, initialValue }">
                <slot :control-props="controlProps" :id="id" :validity="validity" :initial-value="initialValue" :errors="errors" />
            </FieldValidity>
            <FieldDescription v-if="guidance && !description && !$slots.description" :id="descriptionId" :key="descriptionId" as-child>
                <FormDescription data-live-guidance aria-live="polite">
                    {{ language.text(guidance.key, undefined, guidance.values) }}
                </FormDescription>
            </FieldDescription>
            <FieldError v-if="errorId" :id="errorId" :key="errorId" :match="true" as-child>
                <FormError :messages="errors" :polite="!!liveErrors.length" :visually-hidden="hideErrorText && !liveErrors.length">
                    <template v-if="$slots.error" #default><slot name="error" :errors="errors" /></template>
                </FormError>
            </FieldError>
        </div>
    </FieldRoot>
</template>

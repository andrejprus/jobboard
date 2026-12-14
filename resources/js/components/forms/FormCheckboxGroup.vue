<script setup lang="ts" generic="T extends string | number">
import { computed, provide, shallowReactive, useTemplateRef } from 'vue';
import { CheckboxGroupRoot } from 'reka-ui';
import type { IconName } from '../icons/registry';
import { useLanguageStore } from '@/stores/language';
import FormCheckbox from './FormCheckbox.vue';
import { checkboxGroupKey, formFieldKey, useCompositeField, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{
    values: readonly T[];
    label?: string;
    allLabel?: string;
    icon?: IconName;
    id?: string;
    name?: string;
    disabled?: boolean;
    readonly?: boolean;
    loading?: boolean;
    invalid?: boolean;
    required?: boolean;
    rovingFocus?: boolean;
}>(), { rovingFocus: undefined });
const model = defineModel<T[]>({ required: true });
const { text: t } = useLanguageStore();
const control = useFormControl(props);
const { id: parentId, locked, unavailable } = control;
// Fields can become unavailable after a server response. Keep their saved values out of the action.
const excluded = shallowReactive(new Map<symbol, unknown>());
const values = computed(() => {
    const blocked = new Set(excluded.values());
    return [...new Set(props.values)].filter(key => !blocked.has(key));
});
const selection = computed(() => [...new Set(model.value)]);
const missing = computed(() => control.required.value && !values.value.some(value => selection.value.includes(value)));
const parent = useTemplateRef<{ input: HTMLInputElement | null }>('parent');
// Reka reports focus on each checkbox. The group owns the selected values.
useCompositeField(control, () => parent.value?.input, () => selection.value);

// Each child has its own id and a named native input. The parent only controls the set.
provide(formFieldKey, null);
provide(checkboxGroupKey, { ...control, excluded, sync });

function sync(value: unknown, checked: boolean) {
    const current = new Set(selection.value);
    for (const key of values.value) {
        if (value !== undefined && key !== value) continue;
        if (checked) current.add(key);
        else current.delete(key);
    }
    update([...current]);
}

function update(next: T[]) {
    if (!locked.value) model.value = next;
}
</script>

<template>
    <CheckboxGroupRoot class="form-checkbox-group" :class="$attrs.class" :role="label || control.labelId?.value ? 'group' : undefined"
        v-bind="control.feedback($attrs)"
        :aria-label="label" :aria-labelledby="label ? undefined : control.labelId?.value" :model-value="selection"
        :all-values="values" :roving-focus="rovingFocus ?? Boolean($slots.default)" :disabled="unavailable"
        @update:model-value="update">
        <FormCheckbox ref="parent" :id="parentId" parent data-checkbox-parent v-bind="{ ...$attrs, class: undefined }"
            :label="allLabel ?? t('components.selection.all')" :icon="icon ?? 'lucide:list-checks'"
            :disabled="unavailable || !values.length" :required="missing" />
        <slot />
    </CheckboxGroupRoot>
</template>

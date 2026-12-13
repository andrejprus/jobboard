<script setup lang="ts">
import { computed, defineAsyncComponent, inject, nextTick, ref, watch, type Ref } from 'vue';
import UiSpinner from '@/components/feedback/UiSpinner.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import FormClearButton from './FormClearButton.vue';
import InputActionButton from './lazyInputActionButton';
import { formFieldKey, useFormControl } from './formContext';
import { keys, levels, useOccupationLabels, type OccupationProps, type OccupationSelection } from './occupationSelection';

const OccupationFilterDialog = defineAsyncComponent(() => import('./OccupationFilterDialog.vue'));
const props = withDefaults(defineProps<OccupationProps & {
    display?: 'category' | 'subcategory' | 'both';
    id?: string;
    name?: string;
    disabled?: boolean;
    readonly?: boolean;
    loading?: boolean;
    required?: boolean;
    clearable?: boolean;
    placeholder?: string;
    filter?: boolean;
}>(), { clearable: true });
const emit = defineEmits<{ apply: [selection: OccupationSelection]; resolved: [selection: OccupationSelection] }>();
const { text: t } = useLanguageStore();
const control = useFormControl(props);
const field = inject<{ actionAppearance: Ref<{ clearable?: boolean } | undefined> } | null>(formFieldKey, null);
const open = ref(false);
const values = computed(() => ({ categories: keys(props.category), subcategories: keys(props.subcategory) }));
const { result, failed, retry, resolving, remember } = useOccupationLabels(props, () => values.value);
const selected = computed(() => result(values.value));
const shown = computed(() => [
    ...(props.display === 'subcategory' ? [] : values.value.categories.map(key => ({ key, label: selected.value.categoryLabels[key] }))),
    ...(props.display === 'category' ? [] : values.value.subcategories.map(key => ({ key, label: selected.value.subcategoryLabels[key] }))),
]);
const value = computed(() => shown.value.map(item => item.key).join(','));
const text = computed(() => shown.value.map(item => item.label).join(' · '));
const placeholderLabel = computed(() => {
    if (props.placeholder) return props.placeholder;
    if (props.multiple && props.filter && !props.categoryOnly) return t('jobs.search.categoryPicker');
    return props.display === 'subcategory' ? t('jobs.discovery.subcategories') : t('jobs.discovery.categories');
});
const trigger = () => document.getElementById(control.id.value);
watch(() => control.locked.value, locked => { if (locked) open.value = false; });
watch([selected, resolving], ([selection, pending]) => {
    if (!pending) emit('resolved', selection);
}, { immediate: true });

function apply(selection: OccupationSelection) {
    open.value = false;
    if (control.locked.value) return;
    for (const kind of levels) remember(kind, selection.selectedEntries?.[kind] ?? []);
    emit('apply', selection);
    void nextTick(() => trigger()?.dispatchEvent(new Event('change', { bubbles: true })));
}

function clear() {
    apply(result({ categories: props.display === 'subcategory' ? values.value.categories : [], subcategories: [] }));
    trigger()?.focus();
}
</script>

<template>
    <div class="flex min-w-0 items-center gap-1">
        <UiButton v-bind="control.attributes()" type="button" variant="secondary" icon="category"
            class="min-w-0 flex-1 whitespace-normal text-start" data-test="occupation-filter-open"
            :required="control.required.value || undefined" data-picker-control :value="value" :disabled="control.locked.value" aria-haspopup="dialog"
            :aria-expanded="open" :aria-labelledby="[control.labelId?.value, control.id.value + '-value'].filter(Boolean).join(' ')"
            @click="open = true">
            <template v-if="resolving && value" #leading><UiSpinner size="sm" label="" /></template>
            <span :id="control.id.value + '-value'" class="min-w-0 wrap-anywhere">
                {{ resolving && value ? t('components.loading') : text || placeholderLabel }}
            </span>
        </UiButton>
        <InputActionButton v-if="failed" action="refresh" :disabled="control.locked.value" @click="retry++" />
        <FormClearButton v-if="value && clearable && field?.actionAppearance.value?.clearable !== false && !control.locked.value" @click="clear" />
        <OccupationFilterDialog v-if="open" :config="props" :initial="values" :filter="filter" @close="open = false" @apply="apply" />
    </div>
</template>

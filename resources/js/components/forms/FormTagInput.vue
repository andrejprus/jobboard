<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, ref, watchEffect } from 'vue';
import { TagsInputInput, TagsInputItem, TagsInputItemDelete, TagsInputItemText, TagsInputRoot } from 'reka-ui';
import { fieldProps, useCompositeField, useFormControl } from './formContext';
import FormError from './FormError.vue';
import InputActionButton from './InputActionButton.vue';
import InputGroup from './InputGroup.vue';
import InputSelections from './InputSelections.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    addLabel: String,
    maxLength: { type: Number, default: 100 },
    caseSensitive: Boolean,
    clearable: { type: Boolean, default: true },
});
const model = defineModel({ type: Array, default: () => [] });
const control = useFormControl(props);
const { id, name, required, locked, unavailable } = control;
const input = ref(null);
const draft = ref('');
const { text: t } = useLanguageStore();
const issue = ref('');
const errors = computed(() => ({
    duplicate: t('components.tags.duplicate'),
    length: t('components.tags.maxLength', undefined, { limit: props.maxLength }),
}));
const error = computed(() => errors.value[issue.value]);
const { onFocus, onBlur } = useCompositeField(control, () => input.value, () => [...model.value], () => Boolean(error.value));
const selections = computed(() => model.value.map((tag, index) => ({
    value: index, label: tag, removeLabel: t('common.actions.removeNamed', undefined, { name: tag }),
})));

watchEffect(() => {
    const message = error.value || (required.value && !model.value.length ? t('components.tags.required') : '');
    input.value?.setCustomValidity(locked.value ? '' : message);
});

function add() {
    if (locked.value) return;
    const tag = draft.value.trim();
    if (!tag) return;
    const normalize = (value) => props.caseSensitive ? value : String(value).toLocaleLowerCase();
    if (model.value.some((value) => normalize(value) === normalize(tag))) {
        issue.value = 'duplicate';
        return;
    }
    if (tag.length > props.maxLength) {
        issue.value = 'length';
        return;
    }
    draft.value = '';
    updateTags([...model.value, tag]);
}

function updateTags(values) {
    if (locked.value) return;
    model.value = values;
    issue.value = '';
    input.value?.focus();
}

function clear() {
    if (!draft.value && !required.value) model.value = [];
    draft.value = '';
    issue.value = '';
    input.value?.focus();
}

function onKeydown(event) {
    if (locked.value || event.isComposing) {
        if (['Backspace', 'Delete', 'Enter'].includes(event.key)) event.stopImmediatePropagation();
        return;
    }
    if ((event.key === 'Enter' || event.key === ',') && draft.value.trim()) {
        event.preventDefault();
        add();
    } else if (event.key === 'Backspace' && draft.value === '' && model.value.length) {
        // Reka deletes a highlighted chip. Without a highlight, remove the last submitted tag,
        // including tags outside the collapsed preview.
        if (input.value.closest('.form-stack')?.querySelector('.form-chip[data-state="active"]')) return;
        event.stopImmediatePropagation();
        event.preventDefault();
        updateTags(model.value.slice(0, -1));
    }
}
</script>

<template>
    <TagsInputRoot class="form-stack" :model-value="model" :disabled="locked" delimiter="" @update:model-value="updateTags">
        <InputGroup :icon="icon ?? 'category'">
            <TagsInputInput as-child>
                <input ref="input" v-model="draft" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-tag-error` : undefined }) }"
                    :name="undefined" data-tag-input :data-validation-field="name" :required="false" :aria-required="required || undefined"
                    type="text" class="form-control" @focus="onFocus" @blur="onBlur" @keydown.capture="onKeydown" @input="issue = ''">
            </TagsInputInput>
            <template v-if="!locked" #actions>
                <InputActionButton v-if="clearable && (draft || (model.length && !required))" action="clear"
                    :label="draft ? t('components.clearField') : t('components.selection.clearAll')" @click="clear" />
                <InputActionButton action="add" :label="addLabel ?? t('components.tags.add')" :disabled="!draft.trim()" @click="add" />
            </template>
        </InputGroup>
        <FormError v-if="error" :id="`${id}-tag-error`" :messages="error" data-control-error />
        <InputSelections :items="selections" :locked="locked" :label="t('components.ui.added-tags')">
            <template #entry="{ item }">
                <TagsInputItem as="li" class="form-chip" :value="item.label" :model-index="item.value">
                    <TagsInputItemText class="min-w-0 wrap-anywhere"><slot name="tag" :tag="item.label">{{ item.label }}</slot></TagsInputItemText>
                    <TagsInputItemDelete v-if="!locked" as-child :aria-label="item.removeLabel">
                        <InputActionButton action="remove" :label="item.removeLabel" tabindex="0" />
                    </TagsInputItemDelete>
                </TagsInputItem>
            </template>
        </InputSelections>
        <template v-if="name && !unavailable">
            <input v-for="(tag, index) in model" :key="index" type="hidden" :name="name" :value="tag">
        </template>
    </TagsInputRoot>
</template>

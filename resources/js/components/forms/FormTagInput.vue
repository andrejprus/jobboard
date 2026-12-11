<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, ref, watchEffect } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormError from './FormError.vue';
import InputActionButton from './InputActionButton.vue';
import InputGroup from './InputGroup.vue';
import InputSelections from './InputSelections.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    addLabel: String,
    maxTags: Number,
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
    count: t('components.tags.maxTags', undefined, { limit: props.maxTags }),
}));
const error = computed(() => errors.value[issue.value]);
const selections = computed(() => model.value.map((tag, index) => ({ value: index, label: tag })));

watchEffect(() => input.value?.setCustomValidity(required.value && !model.value.length && !locked.value ? t('components.tags.required') : ''));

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
    if (props.maxTags && model.value.length >= props.maxTags) {
        issue.value = 'count';
        return;
    }
    model.value = [...model.value, tag];
    draft.value = '';
    issue.value = '';
    input.value?.focus();
}

function remove(index) {
    if (locked.value) return;
    model.value = model.value.filter((_, position) => position !== index);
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
    if (locked.value || event.isComposing) return;
    if ((event.key === 'Enter' || event.key === ',') && draft.value.trim()) {
        event.preventDefault();
        add();
    } else if (event.key === 'Backspace' && draft.value === '' && model.value.length) {
        event.preventDefault();
        remove(model.value.length - 1);
    }
}


</script>

<template>
    <div class="form-stack">
        <InputGroup :icon="icon ?? 'category'">
            <input ref="input" v-model="draft" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-tag-error` : undefined }) }"
                :name="undefined" data-tag-input :data-validation-field="name" :required="false" :aria-required="required || undefined"
                type="text" class="form-control" @keydown="onKeydown" @input="issue = ''">
            <template v-if="!locked" #actions>
                <InputActionButton v-if="clearable && (draft || (model.length && !required))" action="clear"
                    :label="draft ? t('components.clearField') : t('components.selection.clearAll')" @click="clear" />
                <InputActionButton action="add" :label="addLabel ?? t('components.tags.add')" :disabled="!draft.trim()" @click="add" />
            </template>
        </InputGroup>
        <FormError v-if="error" :id="`${id}-tag-error`" :messages="error" />
        <InputSelections :items="selections" :locked="locked" :label="t('components.ui.added-tags')" @remove="remove($event.value)">
            <template #default="{ item }"><slot name="tag" :tag="item.label">{{ item.label }}</slot></template>
        </InputSelections>
        <template v-if="name && !unavailable">
            <input v-for="(tag, index) in model" :key="index" type="hidden" :name="name" :value="tag">
        </template>
    </div>
</template>

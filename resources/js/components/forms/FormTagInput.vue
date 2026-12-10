<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, ref, watchEffect } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormError from './FormError.vue';
import FormClearButton from './FormClearButton.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    addLabel: String,
    maxTags: Number,
    maxLength: { type: Number, default: 100 },
    caseSensitive: Boolean,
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
}

function remove(index) {
    if (locked.value) return;
    model.value = model.value.filter((_, position) => position !== index);
    issue.value = '';
}

function clearDraft() {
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
        <div class="form-input-layout">
            <input ref="input" v-model="draft" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-tag-error` : undefined }) }"
                :name="undefined" :required="false" :aria-required="required || undefined"
                type="text" class="form-control" @keydown="onKeydown" @input="issue = ''">
            <FormClearButton v-if="draft && !locked" @click="clearDraft" />
            <button v-if="!locked" type="button" class="form-action" :disabled="!draft.trim()" @click="add">{{ addLabel ?? t('components.tags.add') }}</button>
        </div>
        <FormError v-if="error" :id="`${id}-tag-error`" :messages="error" />
        <ul v-if="model.length" class="form-chip-list" :aria-label="t('components.ui.added-tags')">
            <li v-for="(tag, index) in model" :key="index" class="form-chip">
                <slot name="tag" :tag="tag">{{ tag }}</slot>
                <button v-if="!locked" type="button" class="form-action" :aria-label="t('common.actions.removeNamed', undefined, { name: tag })" @click="remove(index)">{{ t('common.ui.remove') }}</button>
                <input v-if="name && !unavailable" type="hidden" :name="name" :value="tag">
            </li>
        </ul>
    </div>
</template>

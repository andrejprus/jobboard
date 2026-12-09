<script setup>
import { ref, watchEffect } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormError from './FormError.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    addLabel: { type: String, default: 'Add tag' },
    maxTags: Number,
    maxLength: { type: Number, default: 100 },
    caseSensitive: Boolean,
});
const model = defineModel({ type: Array, default: () => [] });
const control = useFormControl(props);
const { id, name, required, locked, unavailable } = control;
const input = ref(null);
const draft = ref('');
const error = ref('');

watchEffect(() => input.value?.setCustomValidity(required.value && !model.value.length && !locked.value ? 'Add at least one tag.' : ''));

function add() {
    if (locked.value) return;
    const tag = draft.value.trim();
    if (!tag) return;
    const normalize = (value) => props.caseSensitive ? value : String(value).toLocaleLowerCase();
    if (model.value.some((value) => normalize(value) === normalize(tag))) {
        error.value = 'This tag is already added.';
        return;
    }
    if (tag.length > props.maxLength) {
        error.value = `Use ${props.maxLength} characters or fewer.`;
        return;
    }
    if (props.maxTags && model.value.length >= props.maxTags) {
        error.value = `Add up to ${props.maxTags} tags.`;
        return;
    }
    model.value = [...model.value, tag];
    draft.value = '';
    error.value = '';
}

function remove(index) {
    if (locked.value) return;
    model.value = model.value.filter((_, position) => position !== index);
    error.value = '';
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
                type="text" class="form-control" @keydown="onKeydown" @input="error = ''">
            <button v-if="!locked" type="button" class="form-action" :disabled="!draft.trim()" @click="add">{{ addLabel }}</button>
        </div>
        <FormError v-if="error" :id="`${id}-tag-error`" :messages="error" />
        <ul v-if="model.length" class="form-chip-list" aria-label="Added tags">
            <li v-for="(tag, index) in model" :key="index" class="form-chip">
                <slot name="tag" :tag="tag">{{ tag }}</slot>
                <button v-if="!locked" type="button" class="form-action" :aria-label="`Remove ${tag}`" @click="remove(index)">Remove</button>
                <input v-if="name && !unavailable" type="hidden" :name="name" :value="tag">
            </li>
        </ul>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import FormInput from './FormInput.vue';
import FormCopyAction from './FormCopyAction.vue';
import InputActionButton from './lazyInputActionButton';
import UiIcon from '../icons/UiIcon.vue';
import { fieldProps, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({ ...fieldProps, source: String, maxlength: Number });
const model = defineModel();
const input = ref(null);
const { locked, readonly, unavailable } = useFormControl(props);
const suggested = computed(() => (props.source ?? '').normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase()
    .replace(/[^a-z0-9]+/gu, '-').replace(/^-+|-+$/gu, '').slice(0, props.maxlength ?? Infinity).replace(/-+$/u, ''));

function generate() {
    if (locked.value || !suggested.value) return;
    model.value = suggested.value;
    input.value?.focus();
}
</script>

<template>
    <FormInput ref="input" v-model.trim="model" dir="ltr" autocomplete="off" autocapitalize="off" :spellcheck="false"
        v-bind="{ ...$attrs, ...$props, source: undefined }">
        <template #prefix><UiIcon :name="readonly ? 'tabler:lock' : 'tabler:hash'" size="button" /></template>
        <template #actions>
            <InputActionButton v-if="!locked && suggested && suggested !== model" action="generate" @click="generate" />
            <FormCopyAction v-if="!unavailable && model" :value="model" />
        </template>
    </FormInput>
</template>

<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref, useId, watch } from 'vue';
import { validationControl, validationFieldId } from './validationErrors';

const props = defineProps({
    errors: { type: [Array, Object], default: () => [] },
    fieldIds: { type: Object, default: () => ({}) },
    title: String,
    focusOnError: Boolean,
    onFieldFocus: Function,
});

const heading = ref(null);
const section = ref(null);
const id = useId();
const { text: t } = useLanguageStore();
const messages = computed(() => {
    if (Array.isArray(props.errors)) {
        return props.errors.map((entry) => typeof entry === 'string' ? { message: entry } : entry)
            .filter((entry) => entry?.message).map((entry) => ({ ...entry, id: entry.id ?? validationFieldId(entry.field, props.fieldIds) }));
    }

    return Object.entries(props.errors).flatMap(([field, value]) => (Array.isArray(value) ? value : [value])
        .filter(Boolean).map((message) => ({ field, message, id: validationFieldId(field, props.fieldIds) })));
});

watch(messages, async () => {
    if (props.focusOnError && messages.value.length) {
        await nextTick();
        (validationControl(scope(), messages.value) ?? heading.value)?.focus();
    }
}, { immediate: true });

function scope() {
    return section.value?.closest('form, [role="dialog"], main') ?? section.value?.parentElement;
}

function focusField(entry) {
    if (props.onFieldFocus && entry.field) {
        props.onFieldFocus(entry.field);
        return;
    }
    (validationControl(scope(), [entry]) ?? heading.value)?.focus();
}
</script>

<template>
    <section v-if="messages.length" ref="section" class="form-summary" role="alert" :aria-labelledby="id">
        <h2 :id="id" ref="heading" tabindex="-1" class="form-label"><slot name="title">{{ title ?? t('auth.failure.validation') }}</slot></h2>
        <ul>
            <li v-for="(entry, index) in messages" :key="index">
                <button v-if="entry.id" type="button" @click="focusField(entry)">{{ entry.message }}</button>
                <span v-else>{{ entry.message }}</span>
            </li>
        </ul>
        <slot />
    </section>
</template>

<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref, useId, watch } from 'vue';
import { validationControl, validationFieldId } from './validationErrors';
import UiAlert from '@/components/feedback/UiAlert.vue';

const props = defineProps({
    errors: { type: [Array, Object], default: () => [] },
    fieldIds: { type: Object, default: () => ({}) },
    title: String,
    message: String,
    focusOnError: Boolean,
    onFieldFocus: Function,
});

const heading = ref(null);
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

watch([messages, () => props.message], async () => {
    if (props.focusOnError && (messages.value.length || props.message)) {
        await nextTick();
        (validationControl(scope(), messages.value) ?? heading.value)?.focus();
    }
}, { immediate: true });

function scope() {
    return heading.value?.closest('form, [role="dialog"], main') ?? heading.value?.closest('.form-summary')?.parentElement;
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
    <UiAlert v-if="message || messages.length" class="form-summary" variant="danger" announce :aria-labelledby="id">
        <h2 :id="id" ref="heading" tabindex="-1" class="form-summary-title">
            <slot name="title">{{ title ?? (messages.length ? t('auth.failure.validation') : message) }}</slot>
        </h2>
        <p v-if="message && (title || messages.length || $slots.title)">{{ message }}</p>
        <ul v-if="messages.length" class="form-summary-list">
            <li v-for="(entry, index) in messages" :key="index">
                <UiButton unstyled v-if="entry.id" type="button" @click="focusField(entry)"><UiIcon name="warning" size="inline" /> {{ entry.message }}</UiButton>
                <span v-else>{{ entry.message }}</span>
            </li>
        </ul>
        <slot />
    </UiAlert>
</template>

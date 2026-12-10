<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref, useId, watch } from 'vue';
import { validationFieldId } from './validationErrors';

const props = defineProps({
    errors: { type: [Array, Object], default: () => [] },
    fieldIds: { type: Object, default: () => ({}) },
    title: String,
    focusOnError: Boolean,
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

watch(messages, async () => {
    if (props.focusOnError && messages.value.length) {
        await nextTick();
        heading.value?.focus();
    }
}, { immediate: true });

function focusField(event, targetId) {
    const element = document.getElementById(targetId);
    if (!element) return;
    event.preventDefault();
    element.focus();
}
</script>

<template>
    <section v-if="messages.length" class="form-summary" role="alert" :aria-labelledby="id">
        <h2 :id="id" ref="heading" tabindex="-1" class="form-label"><slot name="title">{{ title ?? t('auth.failure.validation') }}</slot></h2>
        <ul>
            <li v-for="(entry, index) in messages" :key="index">
                <a v-if="entry.id" :href="`#${encodeURIComponent(entry.id)}`" @click="focusField($event, entry.id)">{{ entry.message }}</a>
                <span v-else>{{ entry.message }}</span>
            </li>
        </ul>
        <slot />
    </section>
</template>

<script setup lang="ts">
import { defineAsyncComponent, nextTick, ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import InputActionButton from './InputActionButton.vue';

const CalendarDialog = defineAsyncComponent(() => import('./FormCalendarDialog.vue'));
const props = defineProps<{
    value?: string | null;
    min?: string;
    max?: string;
    step?: string | number;
    withTime?: boolean;
    disabled?: boolean;
    describedBy?: string;
    isDateUnavailable?: (day: string) => boolean;
}>();
const emit = defineEmits<{ select: [value: string] }>();
const { text: t } = useLanguageStore();
const open = ref(false);
let trigger: HTMLElement | null;

function show(event: MouseEvent) {
    if (props.disabled) return;
    trigger = event.currentTarget as HTMLElement;
    open.value = true;
}

function close() {
    open.value = false;
    void nextTick(() => trigger?.focus({ preventScroll: true }));
}

function select(value: string) {
    if (!props.disabled && open.value) emit('select', value);
    close();
}

watch(() => props.disabled, disabled => { if (disabled && open.value) close(); });
</script>

<template>
    <InputActionButton action="select_date" :label="t('components.calendar.open')" :disabled="disabled"
        aria-haspopup="dialog" :aria-expanded="open" :aria-describedby="describedBy" @click="show" />
    <CalendarDialog v-if="open" :value="value" :min="min" :max="max" :step="step" :with-time="withTime"
        :is-date-unavailable="isDateUnavailable" @select="select" @close="close" />
</template>

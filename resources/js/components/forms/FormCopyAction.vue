<script setup>
import { computed, ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import InputActionButton from './InputActionButton.vue';

const props = defineProps({ value: [String, Number], label: String, disabled: Boolean });
const { text: t } = useLanguageStore();
const status = ref('');
const content = computed(() => String(props.value ?? ''));

watch(content, () => { status.value = ''; });

async function copy() {
    const value = content.value;
    if (props.disabled || !value.trim()) return;
    let result;
    try {
        await navigator.clipboard.writeText(value);
        result = t('components.inputActions.copied');
    } catch {
        result = t('components.inputActions.copyFailed');
    }
    if (content.value === value) status.value = result;
}
</script>

<template>
    <template v-if="content.trim()">
        <InputActionButton action="copy" :label="label" :disabled="disabled" @click="copy" />
        <span class="sr-only" aria-live="polite">{{ status }}</span>
    </template>
</template>

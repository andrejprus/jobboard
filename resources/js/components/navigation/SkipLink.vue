<script setup>
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();

const props = defineProps({
    target: { type: String, default: 'main' },
    label: String,
});

function jump() {
    document.getElementById(props.target)?.focus();
}
</script>

<template>
  <button
    type="button"
    class="sr-only layer-skip-link rounded-md bg-surface px-4 py-2 text-sm font-semibold text-strong shadow-ui-overlay ring-2 ring-primary focus:not-sr-only focus:fixed focus:left-3 focus:top-3"
    data-test="skip-link"
    @click="jump"
  >{{ label ?? t('navigation.skip') }}</button>
</template>

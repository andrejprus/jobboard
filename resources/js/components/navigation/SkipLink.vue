<script setup>
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();

// "Skip to main content": the first focusable thing on a page. It moves the focus to the element
// with the target id (the layout's <main id="main" tabindex="-1">) without touching the URL, so
// the router never sees a hash change.
const props = defineProps({
    target: { type: String, default: 'main' },
    label: String,
});

function jump(event) {
    const element = document.getElementById(props.target);
    if (!element) return;
    event.preventDefault();
    element.focus();
}
</script>

<template>
  <a
    :href="`#${target}`"
    class="sr-only layer-skip-link rounded-md bg-surface px-4 py-2 text-sm font-semibold text-strong shadow-ui-overlay ring-2 ring-primary focus:not-sr-only focus:fixed focus:left-3 focus:top-3"
    data-test="skip-link"
    @click="jump"
  >{{ label ?? t('navigation.skip') }}</a>
</template>

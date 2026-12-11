<script setup>
import UiButton from '@/components/ui/UiButton.vue';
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
  <UiButton icon="forward"
    :href="'#' + target"
    class="sr-only layer-skip-link rounded-md bg-surface px-4 py-2 text-sm font-semibold text-strong shadow-ui-overlay ring-2 ring-primary focus:not-sr-only focus:fixed focus:start-3 focus:top-3"
    data-test="skip-link"
    @click.prevent="jump"
  >{{ label ?? t('navigation.skip') }}</UiButton>
</template>

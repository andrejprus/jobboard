<script setup lang="ts">
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import { useLanguageStore } from '@/stores/language';

const open = defineModel<boolean>('open', { required: true });
const { text: t } = useLanguageStore();
</script>

<template>
    <UiDrawer v-model:open="open" :title="t('home.search.filters')" :close-label="t('common.ui.close')">
        <slot />
    </UiDrawer>
</template>

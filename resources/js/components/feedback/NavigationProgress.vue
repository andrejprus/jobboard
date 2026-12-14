<script setup lang="ts">
import { navigationMotion } from '@/router/navigationMotion';
import { useLanguageStore } from '@/stores/language';
import UiProgress from './UiProgress.vue';

const { state } = navigationMotion;
const { text: t } = useLanguageStore();
</script>

<template>
    <UiProgress v-if="state" class="ui-navigation-progress" size="sm" :data-state="state" :label="t('components.loading')" />
</template>

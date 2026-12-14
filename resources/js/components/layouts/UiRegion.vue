<script setup lang="ts">
import { useTemplateRef } from 'vue';

const layouts = {
    flow: 'ui-section-flow',
    toolbar: 'ui-split gap-3',
    actions: 'ui-wrap',
    columns: 'grid gap-4 sm:grid-cols-2',
    pair: 'grid gap-5 lg:grid-cols-2',
    sidebar: 'grid items-start gap-5 xl:layout-main-side',
    account: 'w-full min-w-0 space-y-5 pb-6 sm:pb-8',
};

withDefaults(defineProps<{
    as?: 'div' | 'section' | 'header' | 'footer' | 'aside' | 'nav' | 'article' | 'main';
    layout?: keyof typeof layouts;
}>(), { as: 'div' });

const region = useTemplateRef<HTMLElement>('region');
defineExpose({ element: region, focus: (options?: FocusOptions) => region.value?.focus(options) });
</script>

<template>
    <component :is="as" ref="region" :class="layout && layouts[layout]">
        <slot />
    </component>
</template>

<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiSkeleton from './UiSkeleton.vue';
import UiSpinner from './UiSpinner.vue';

const props = withDefaults(defineProps<{
    label?: string;
    layout?: 'panel' | 'list' | 'cards' | 'detail' | 'form' | 'dashboard' | 'inline';
    count?: number;
}>(), { layout: 'panel' });
const { text: t } = useLanguageStore();
const rows = computed(() => {
    const fallback = ['dashboard', 'form'].includes(props.layout) ? 4 : 3;
    return typeof props.count === 'number' && Number.isFinite(props.count)
        ? Math.max(1, Math.min(8, Math.trunc(props.count)))
        : fallback;
});
</script>

<template>
    <div class="space-y-3" data-ui-loading>
        <p role="status" class="flex items-center gap-2 text-sm text-secondary" data-test="state-title">
            <UiSpinner v-if="layout === 'inline'" size="sm" label="" />
            <slot>{{ label || t('components.loading') }}</slot>
        </p>
        <div v-if="layout !== 'inline'" aria-hidden="true">
            <slot name="skeleton">
                <UiCard variant="surface" as="div" v-if="layout === 'form'" class="grid gap-4 p-5 sm:grid-cols-2">
                    <div v-for="row in rows" :key="row" class="space-y-2">
                        <UiSkeleton width="45%" />
                        <UiSkeleton shape="control" />
                    </div>
                </UiCard>
                <div v-else-if="layout === 'detail'" class="grid gap-4 xl:layout-main-side">
                    <UiCard variant="surface" as="div" class="space-y-4 p-5">
                        <UiSkeleton width="70%" shape="heading" />
                        <UiSkeleton width="40%" />
                        <UiSkeleton v-for="row in rows" :key="row" width="85%" />
                    </UiCard>
                    <UiCard variant="surface" as="div" class="space-y-3 p-5">
                        <UiSkeleton width="70%" />
                        <UiSkeleton shape="control" />
                    </UiCard>
                </div>
                <div v-else class="grid min-w-0 gap-3"
                    :class="{ 'sm:grid-cols-2': layout === 'cards', 'grid-cols-2 lg:grid-cols-4': layout === 'dashboard' }">
                    <UiCard variant="surface" as="div" v-for="row in (layout === 'panel' ? 1 : rows)" :key="row" class="space-y-3 p-4">
                        <UiSkeleton width="70%" />
                        <UiSkeleton width="45%" />
                        <UiSkeleton v-if="layout === 'list' || layout === 'cards'" width="85%" />
                    </UiCard>
                </div>
            </slot>
        </div>
    </div>
</template>

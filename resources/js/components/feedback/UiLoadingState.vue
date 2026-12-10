<script setup lang="ts">
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiSkeleton from './UiSkeleton.vue';

const props = withDefaults(defineProps<{
    label?: string;
    layout?: 'panel' | 'list' | 'cards' | 'detail' | 'form' | 'dashboard';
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
    <div class="space-y-3">
        <p role="status" class="text-sm text-secondary" data-test="state-title"><slot>{{ label || t('components.loading') }}</slot></p>
        <div aria-hidden="true">
            <slot name="skeleton">
                <div v-if="layout === 'form'" class="ui-surface grid gap-4 p-5 sm:grid-cols-2">
                    <div v-for="row in rows" :key="row" class="space-y-2">
                        <UiSkeleton width="45%" />
                        <UiSkeleton shape="control" />
                    </div>
                </div>
                <div v-else-if="layout === 'detail'" class="grid gap-4 xl:layout-main-side">
                    <div class="ui-surface space-y-4 p-5">
                        <UiSkeleton width="70%" shape="heading" />
                        <UiSkeleton width="40%" />
                        <UiSkeleton v-for="row in rows" :key="row" width="85%" />
                    </div>
                    <div class="ui-surface space-y-3 p-5">
                        <UiSkeleton width="70%" />
                        <UiSkeleton shape="control" />
                    </div>
                </div>
                <div v-else class="grid min-w-0 gap-3"
                    :class="{ 'sm:grid-cols-2': layout === 'cards', 'grid-cols-2 lg:grid-cols-4': layout === 'dashboard' }">
                    <div v-for="row in (layout === 'panel' ? 1 : rows)" :key="row" class="ui-surface space-y-3 p-4">
                        <UiSkeleton width="70%" />
                        <UiSkeleton width="45%" />
                        <UiSkeleton v-if="layout === 'list' || layout === 'cards'" width="85%" />
                    </div>
                </div>
            </slot>
        </div>
    </div>
</template>

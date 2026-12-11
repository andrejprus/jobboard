<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';

withDefaults(defineProps<{ label: string; columns?: 2 | 3; cards?: number; compact?: boolean }>(), { cards: 3 });
</script>

<template>
    <UiLoadingState :label="label">
      <template #skeleton>
        <div class="grid min-w-0 gap-4" :class="{ 'sm:grid-cols-2': columns, 'lg:grid-cols-3': columns === 3 }" aria-hidden="true">
            <UiCard variant="surface" as="div" v-for="card in cards" :key="card" class="space-y-3 p-4" :class="{ 'sm:p-5': !compact }">
                <div class="flex items-start gap-3">
                    <div class="shrink-0" :class="compact ? 'size-8' : 'size-10'">
                        <UiSkeleton shape="circle" class="min-h-full" />
                    </div>
                    <div class="min-w-0 flex-1 space-y-2">
                        <UiSkeleton width="70%" />
                        <UiSkeleton width="45%" />
                    </div>
                </div>
                <UiSkeleton width="40%" class="min-h-5" />
                <UiSkeleton width="85%" />
                <UiSkeleton width="70%" />
                <div class="flex min-h-11 items-center justify-between gap-3 border-t border-subtle pt-2">
                    <UiSkeleton width="40%" />
                    <UiSkeleton width="40%" />
                </div>
            </UiCard>
        </div>
      </template>
    </UiLoadingState>
</template>

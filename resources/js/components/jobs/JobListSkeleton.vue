<script setup lang="ts">
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';

withDefaults(defineProps<{ label: string; columns?: 2 | 3; cards?: number }>(), { cards: 3 });
</script>

<template>
    <UiLoadingState :label="label">
      <template #skeleton>
        <div class="grid min-w-0 gap-4" :class="{ 'sm:grid-cols-2': columns, 'lg:grid-cols-3': columns === 3 }" aria-hidden="true">
            <div v-for="card in cards" :key="card" class="ui-surface space-y-4 p-5">
                <div class="flex items-start gap-3">
                    <UiSkeleton width="3rem" height="3rem" shape="circle" />
                    <div class="min-w-0 flex-1 space-y-2">
                        <UiSkeleton width="70%" />
                        <UiSkeleton width="45%" />
                    </div>
                </div>
                <UiSkeleton width="85%" />
                <UiSkeleton width="70%" />
                <UiSkeleton width="40%" />
            </div>
        </div>
      </template>
    </UiLoadingState>
</template>

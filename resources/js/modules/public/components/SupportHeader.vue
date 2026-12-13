<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{ headingId: string; title: string; description: string; icon?: IconName; locale?: string; focusable?: boolean }>();
</script>

<template>
    <header class="ui-section-flow wrap-anywhere">
        <div class="flex items-center gap-3 sm:gap-4">
            <span v-if="icon" class="grid size-11 shrink-0 place-items-center rounded-lg border border-info-line bg-info-surface text-primary sm:size-14">
                <UiIcon :name="icon" size="primary" />
            </span>
            <UiHeading as="h1" size="xl" :id="headingId" :lang="locale" :tabindex="focusable ? -1 : undefined" class="min-w-0">{{ title }}</UiHeading>
        </div>
        <p class="text-secondary">{{ description }}</p>
    </header>
</template>

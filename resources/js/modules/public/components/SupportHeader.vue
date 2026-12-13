<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{ headingId: string; title: string; description: string; icon?: IconName; locale?: string; focusable?: boolean; banner?: boolean }>();
</script>

<template>
    <header :class="banner ? 'policy-banner support-banner' : 'ui-section-flow wrap-anywhere'">
        <div :class="banner ? 'policy-title' : 'flex items-center gap-3 sm:gap-4'">
            <span v-if="icon" :class="banner ? 'policy-mark' : 'grid size-11 shrink-0 place-items-center rounded-lg border border-info-line bg-info-surface text-primary sm:size-14'">
                <UiIcon :name="icon" :size="banner ? 'category' : 'primary'" />
            </span>
            <UiHeading as="h1" size="xl" :id="headingId" :lang="locale" :tabindex="focusable ? -1 : undefined" class="min-w-0">{{ title }}</UiHeading>
        </div>
        <p :class="{ 'text-secondary': !banner }">{{ description }}</p>
        <slot />
    </header>
</template>

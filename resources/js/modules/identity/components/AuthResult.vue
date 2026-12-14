<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiText from '@/components/ui/UiText.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{ icon: IconName; title: string; description: string }>();
</script>

<template>
    <UiCard class="auth-panel-standalone auth-result w-full" padding="none" aria-labelledby="auth-title">
        <div class="auth-result-content grid justify-items-center text-center">
            <div class="auth-result-symbol" aria-hidden="true">
                <UiIcon :name="icon" size="empty" :stroke="1.55" />
                <span><UiIcon name="lucide:check" size="primary" :stroke="3" /></span>
            </div>
            <div class="grid min-w-0 gap-3" role="status" aria-atomic="true">
                <UiHeading as="h1" size="xl" id="auth-title">{{ title }}</UiHeading>
                <UiText inherit class="text-secondary">{{ description }}</UiText>
            </div>
            <slot />
        </div>
    </UiCard>
</template>

<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import UiText from '@/components/ui/UiText.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ enabled: boolean }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <header class="security-summary">
        <div class="security-pair" aria-hidden="true">
            <span><UiIcon name="remote" size="category" :stroke="1.75" /></span>
            <span class="security-connection"><UiIcon :name="enabled ? 'security' : 'privacy'" size="primary" /></span>
            <span><UiIcon name="smartphone" size="category" :stroke="1.75" /></span>
        </div>
        <UiHeading as="h2" id="factor-heading" tabindex="-1">{{ t('auth.factor.title') }}</UiHeading>
        <UiText tone="secondary">{{ t(enabled ? 'auth.factor.enabled' : 'auth.factor.intro') }}</UiText>
    </header>
</template>

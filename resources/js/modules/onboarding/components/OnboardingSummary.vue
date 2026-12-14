<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { useLanguageStore } from '@/stores/language';
import type { OnboardingAudience } from '../api';

defineProps<{
    audience: OnboardingAudience;
    dashboard: RouteLocationRaw;
    value: number;
    total: number;
    finished: boolean;
    loading: boolean;
}>();
const { text: t } = useLanguageStore();
</script>

<template>
    <UiCard variant="surface" as="div" class="onboarding-summary" :aria-busy="loading || undefined">
        <PageHeader :title="finished ? t('onboarding.finished') : t('onboarding.title')"
            :description="finished ? t('onboarding.finishedDescription') : t('onboarding.description')">
            <template #leading>
                <UiIcon :name="finished ? 'success' : audience === 'employer' ? 'companies' : 'profile'"
                    size="primary" class="onboarding-glyph" decorative />
            </template>
            <template #actions>
                <UiButton icon="dashboard" :to="dashboard" :variant="finished ? 'primary' : 'secondary'">{{ t('onboarding.dashboard') }}</UiButton>
            </template>
        </PageHeader>
        <UiProgress v-if="total" :value="value" :max="total" :label="t('onboarding.progress')" show-value>
            <template #label>
                <span>{{ t('onboarding.progress') }} <strong class="ms-2 tabular-nums">{{ value }} / {{ total }}</strong></span>
            </template>
        </UiProgress>
    </UiCard>
</template>

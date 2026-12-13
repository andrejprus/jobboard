<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import type { AdminDashboardResponse } from '@/types/openapi.generated';

defineProps<{ technical: NonNullable<AdminDashboardResponse['data']['technical']> }>();
const language = useLanguageStore();
const { text: uiText } = language;
const healthLabels: Readonly<Record<string, string>> = {
    ok: 'admin.health.ok', error: 'admin.health.error',
    unavailable: 'admin.health.unavailable', read_only: 'admin.health.readOnly',
};
const health = (status: string) => Object.hasOwn(healthLabels, status) ? uiText(healthLabels[status]) : status;
</script>

<template>
  <UiCard variant="surface" class="flex flex-wrap gap-6 p-4 text-sm">
    <UiHeading as="h2" class="font-semibold text-strong">{{ uiText('admin.ui.system-health') }}</UiHeading>
    <p>{{ uiText('admin.ui.database') }} <strong class="ms-1">{{ health(technical.database.status) }}</strong></p>
    <p>{{ uiText('admin.ui.storage') }} <strong class="ms-1">{{ health(technical.storage.status) }}</strong></p>
    <p>{{ uiText('admin.ui.api-requests') }} <strong class="ms-1 tabular-nums">{{ formatNumber(technical.api_requests, undefined, language.current) }}</strong></p>
  </UiCard>
</template>

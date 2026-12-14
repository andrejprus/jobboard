<script setup lang="ts">
import { computed } from 'vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import type { AdminDashboardResponse } from '@/types/openapi.generated';

const props = defineProps<{ technical: NonNullable<AdminDashboardResponse['data']['technical']> }>();
const language = useLanguageStore();
const { text: t } = language;
const healthLabels: Record<string, { key: string; tone: string }> = {
    ok: { key: 'admin.health.ok', tone: 'success' },
    error: { key: 'admin.health.error', tone: 'danger' },
    unavailable: { key: 'admin.health.unavailable', tone: 'warning' },
    read_only: { key: 'admin.health.readOnly', tone: 'warning' },
};
const services = computed(() => (['database', 'storage'] as const).map((service) => {
    const { status } = props.technical[service];
    const label = Object.hasOwn(healthLabels, status) ? healthLabels[status] : null;
    return {
        service,
        title: service === 'database' ? t('admin.ui.database') : t('admin.ui.storage'),
        state: label ? t(label.key) : status,
        tone: label?.tone ?? 'neutral',
    };
}));
</script>

<template>
    <UiCard variant="surface" class="dashboard-health">
        <UiHeading as="h2" size="sm"><UiIcon name="lucide:server" /> {{ t('admin.ui.system-health') }}</UiHeading>
        <dl>
            <div v-for="item in services" :key="item.service">
                <dt><UiIcon :name="item.service === 'database' ? 'database' : 'lucide:hard-drive'" /> {{ item.title }}</dt>
                <dd><UiBadge :variant="item.tone" dot>{{ item.state }}</UiBadge></dd>
            </div>
            <div>
                <dt><UiIcon name="system-activity" /> {{ t('admin.ui.api-requests') }}</dt>
                <dd class="font-semibold tabular-nums text-strong">{{ formatNumber(technical.api_requests, undefined, language.current) }}</dd>
            </div>
        </dl>
    </UiCard>
</template>

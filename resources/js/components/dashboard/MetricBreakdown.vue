<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { CountedLabel } from '@/types/openapi.generated';

const { icon = 'statistics' } = defineProps<{ title: string; icon?: IconName; rows: (CountedLabel & { icon?: IconName })[] }>();
const language = useLanguageStore();
const { text: t } = language;
</script>

<template>
    <UiCard variant="surface" class="min-w-0 p-4">
        <UiHeading as="h2" size="sm" class="mb-3 flex items-center gap-2 wrap-anywhere">
            <UiIcon :name="icon" size="navigation" class="text-info" /> {{ title }}
        </UiHeading>
        <dl v-if="rows.length" class="divide-y divide-subtle">
            <div v-for="row in rows" :key="row.label" class="flex items-center justify-between gap-3 py-2 text-sm">
                <dt class="flex min-w-0 items-center gap-2 wrap-anywhere text-secondary">
                    <slot name="label" :row="row">
                        <UiIcon :name="row.icon ?? icon" size="inline" class="text-muted" /> {{ row.label }}
                    </slot>
                </dt>
                <dd class="shrink-0 font-semibold tabular-nums text-strong">{{ formatNumber(row.value, undefined, language.current) }}</dd>
            </div>
        </dl>
        <p v-else class="py-2 text-sm text-muted">{{ t('admin.ui.no-recorded-data') }}</p>
    </UiCard>
</template>

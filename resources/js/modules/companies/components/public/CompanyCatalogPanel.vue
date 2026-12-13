<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatCurrency } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';

defineProps({ heading: String, description: String, entries: { type: Array, required: true }, icon: { type: String, default: 'category' } });
const language = useLanguageStore();
const { text: t } = language;
function formatAmount(item) {
    if (!/^[A-Z]{3}$/i.test(item.currency ?? '') || !Number.isInteger(item.amount_minor)) return null;
    const { maximumFractionDigits } = new Intl.NumberFormat(language.current, { style: 'currency', currency: item.currency }).resolvedOptions();
    return formatCurrency(item.amount_minor / (10 ** maximumFractionDigits), item.currency, {}, language.current);
}
</script>

<template>
    <UiRegion as="section" layout="flow">
        <UiHeading as="h2" size="md">{{ heading }}</UiHeading>
        <p v-if="description" class="whitespace-pre-line text-secondary wrap-anywhere">{{ description }}</p>
        <ul v-if="entries.length" class="grid gap-3 sm:grid-cols-2 sm:max-lg:[&>:last-child:nth-child(odd)]:col-span-full lg:grid-cols-6">
            <UiCard variant="surface" as="li" v-for="item in entries" :key="item.id"
                class="ui-section-flow content-start p-4 lg:col-span-2 lg:[&:last-child:nth-child(3n+1)]:col-span-6 lg:[&:last-child:nth-child(3n+2)]:col-span-3 lg:[&:nth-last-child(2):nth-child(3n+1)]:col-span-3">
                <UiHeading as="h3" size="sm" class="flex items-center gap-2 wrap-anywhere">
                    <UiIcon :name="item.icon || icon" size="navigation" class="shrink-0 text-primary" />
                    {{ item.label }}
                </UiHeading>
                <p v-if="item.description" class="whitespace-pre-line text-sm text-secondary wrap-anywhere">{{ item.description }}</p>
                <p v-if="formatAmount(item) || item.frequency" class="text-sm text-strong">{{ [formatAmount(item), item.frequency && t('enums.salary_period.' + item.frequency + '.label')].filter(Boolean).join(' · ') }}</p>
                <p v-if="item.eligibility" class="text-sm text-secondary wrap-anywhere">{{ item.eligibility }}</p>
            </UiCard>
        </ul>
    </UiRegion>
</template>

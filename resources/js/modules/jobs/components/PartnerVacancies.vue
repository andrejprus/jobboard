<script setup lang="ts">
import ExternalVacancyCard from './ExternalVacancyCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import type { PartnerVacancy } from '@/types/openapi.generated';

defineProps<{ items: PartnerVacancy[] }>();
const license = 'CC0';
const language = useLanguageStore();
const { text: t } = language;
function salary(item: PartnerVacancy) {
    return [...new Set([item.pay_min, item.pay_max].filter(value => value !== null))]
        .map(value => Number(value).toLocaleString(language.current, { style: 'currency', currency: 'EUR' })).join(' – ');
}
</script>

<template>
    <section class="external-job-list" aria-labelledby="partner-jobs">
        <UiHeading as="h2" size="sm" id="partner-jobs">{{ t(items[0].country === 'LV' ? 'jobs.partners.sourceLv' : 'jobs.partners.sourceSe') }}</UiHeading>
        <ExternalVacancyCard v-for="item in items" :key="item.number" data-test="partner-vacancy"
            :item="item" :pay="salary(item)" :action="t('jobs.partners.open')">
            <UiLink purpose="reference" :href="item.source_url" external>{{ t(item.country === 'LV' ? 'jobs.partners.sourceLv' : 'jobs.partners.sourceSe') }}</UiLink>
            <UiLink purpose="reference" href="https://creativecommons.org/publicdomain/zero/1.0/" external class="ms-2">{{ license }}</UiLink>
        </ExternalVacancyCard>
    </section>
</template>

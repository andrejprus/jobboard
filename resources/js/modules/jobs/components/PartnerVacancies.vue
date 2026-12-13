<script setup lang="ts">
import { computed } from 'vue';
import ExternalVacancyCard from './ExternalVacancyCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import type { PartnerVacancy } from '@/types/openapi.generated';

const props = defineProps<{ items: PartnerVacancy[] }>();
const license = 'CC0';
const language = useLanguageStore();
const { text: t } = language;
const source = (item: PartnerVacancy) => t(item.country === 'LV' ? 'jobs.partners.sourceLv' : 'jobs.partners.sourceSe');
const title = computed(() => [...new Set(props.items.map(source))].join(' · '));

function salary(item: PartnerVacancy) {
    return [...new Set([item.pay_min, item.pay_max].filter(value => value !== null))]
        .map(value => Number(value).toLocaleString(language.current, { style: 'currency', currency: 'EUR' })).join(' – ');
}
</script>

<template>
    <section class="external-job-list" aria-labelledby="partner-jobs">
        <UiHeading as="h2" size="sm" id="partner-jobs">{{ title }}</UiHeading>
        <ExternalVacancyCard v-for="item in items" :key="item.url" data-test="partner-vacancy"
            :item="item" :pay="salary(item)" :action="t('jobs.partners.open')">
            <UiLink purpose="reference" :href="item.source_url" external>{{ source(item) }}</UiLink>
            <UiLink purpose="reference" href="https://creativecommons.org/publicdomain/zero/1.0/" external class="ms-2">{{ license }}</UiLink>
        </ExternalVacancyCard>
    </section>
</template>

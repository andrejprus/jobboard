<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import type { UztVacancy } from '@/types/openapi.generated';
import ExternalVacancyCard from './ExternalVacancyCard.vue';

defineProps<{ items: UztVacancy[] }>();
const language = useLanguageStore();
const { text: t } = language;
function basis(item: UztVacancy) {
    if (!item.pay || !item.currency) return t('jobs.uzt.unknown');
    return item.pay_basis === 'maks' ? t('jobs.uzt.maks') : item.pay_basis === 'vid' ? t('jobs.uzt.vid') : t('jobs.uzt.prelim');
}
</script>

<template>
    <section class="external-job-list" aria-labelledby="uzt-jobs">
        <UiHeading as="h2" size="sm" id="uzt-jobs">{{ t('jobs.uzt.heading') }}</UiHeading>
        <ExternalVacancyCard v-for="item in items" :key="item.number" data-test="uzt-vacancy" :item="item"
            :pay="item.pay && item.currency ? Number(item.pay).toLocaleString(language.current, { style: 'currency', currency: item.currency }) : ''"
            :basis="basis(item)" :action="t('jobs.uzt.apply')">
            <UiLink purpose="reference" :href="item.source_url" external>{{ t('jobs.uzt.source') }}</UiLink>
            <UiLink purpose="reference" :href="item.license_url" external class="mx-1">{{ t('jobs.uzt.license') }}</UiLink>
            {{ t('jobs.uzt.edited') }}
        </ExternalVacancyCard>
    </section>
</template>

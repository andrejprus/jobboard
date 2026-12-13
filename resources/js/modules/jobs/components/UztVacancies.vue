<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import type { UztVacancy } from '@/types/openapi.generated';

defineProps<{ items: UztVacancy[] }>();
const language = useLanguageStore();
const { text: t } = language;
const classification = (item: UztVacancy) => item.lpk ? 'LPK ' + item.lpk + ' · 1-SD K6 ' + item.sodra_k6 : '';
function payLabel(item: UztVacancy) {
    if (!item.pay || !item.currency) return t('jobs.uzt.unknown');
    const label = item.pay_basis === 'maks' ? t('jobs.uzt.maks') : item.pay_basis === 'vid' ? t('jobs.uzt.vid') : t('jobs.uzt.prelim');
    return label + ' · ' + Number(item.pay).toLocaleString(language.current, { style: 'currency', currency: item.currency });
}
</script>

<template>
    <section class="grid min-w-0 gap-4" aria-labelledby="uzt-jobs">
        <UiHeading as="h2" size="md" id="uzt-jobs">{{ t('jobs.uzt.heading') }}</UiHeading>
        <article v-for="item in items" :key="item.number" class="uzt-vacancy" data-test="uzt-vacancy">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-secondary">
                <span class="inline-flex items-center gap-2"><UiIcon name="lucide:calendar" size="inline" />
                    {{ t('jobs.uzt.until') }}
                    <time :datetime="item.expires_on">{{ new Date(item.expires_on).toLocaleDateString(language.current, { timeZone: 'UTC' }) }}</time>
                </span>
                <span>{{ item.number }}</span>
            </div>
            <div lang="lt">
                <UiHeading as="h3" size="lg">{{ item.title }}</UiHeading>
                <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2 text-secondary">
                    <span class="inline-flex items-center gap-1"><UiIcon name="companies" size="inline" /> {{ item.employer }}</span>
                    <span class="inline-flex items-center gap-1"><UiIcon name="location" size="inline" /> {{ item.municipality }}</span>
                </div>
            </div>
            <p class="flex items-center gap-1 font-semibold"><UiIcon name="lucide:banknote" size="inline" /> {{ payLabel(item) }}</p>
            <p v-if="item.summary" lang="lt">{{ item.summary }}</p>
            <UiRegion layout="toolbar">
                <span class="text-sm text-secondary">{{ classification(item) }}</span>
                <UiButton icon="external" :href="item.url" rel="noopener noreferrer" class="whitespace-normal">{{ t('jobs.uzt.apply') }}</UiButton>
            </UiRegion>
            <p class="border-t border-subtle pt-3 text-xs leading-relaxed text-secondary">
                <UiLink purpose="reference" :href="item.source_url" external>{{ t('jobs.uzt.source') }}</UiLink>
                <UiLink purpose="reference" :href="item.license_url" external class="mx-1">{{ t('jobs.uzt.license') }}</UiLink>
                {{ t('jobs.uzt.edited') }}
            </p>
        </article>
    </section>
</template>

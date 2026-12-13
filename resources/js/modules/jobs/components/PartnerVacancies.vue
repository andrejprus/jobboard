<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import type { PartnerVacancy } from '@/types/openapi.generated';

defineProps<{ items: PartnerVacancy[] }>();
const license = 'CC0';
const providers = { LV: 'NVA', SE: 'Arbetsförmedlingen · JobStream' };
const language = useLanguageStore();
const { text: t } = language;
function salary(item: PartnerVacancy) {
    return [...new Set([item.pay_min, item.pay_max].filter(value => value !== null))]
        .map(value => Number(value).toLocaleString(language.current, { style: 'currency', currency: 'EUR' })).join(' – ');
}
</script>

<template>
    <section class="grid min-w-0 gap-4" aria-labelledby="partner-jobs">
        <UiHeading as="h2" size="md" id="partner-jobs">{{ t(items[0].country === 'LV' ? 'jobs.partners.lv' : 'jobs.partners.se') }}</UiHeading>
        <article v-for="item in items" :key="item.number" class="uzt-vacancy" data-test="partner-vacancy">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-secondary">
                <span class="inline-flex items-center gap-1">
                    <UiIcon name="lucide:calendar" size="inline" />
                    <span>{{ t('jobs.uzt.until') }}
                        <time :datetime="item.expires_on">{{ new Date(item.expires_on).toLocaleDateString(language.current, { timeZone: 'UTC' }) }}</time>
                    </span>
                </span>
                <span>{{ item.number }}</span>
            </div>
            <div :lang="item.country === 'LV' ? 'lv' : 'sv'">
                <UiHeading as="h3" size="lg">{{ item.title }}</UiHeading>
                <p class="mt-2 text-secondary">{{ [item.employer, item.location, item.category].filter(Boolean).join(' · ') }}</p>
            </div>
            <p v-if="item.pay_min || item.pay_max" class="flex items-center gap-1 font-semibold"><UiIcon name="lucide:banknote" size="inline" /> {{ salary(item) }}</p>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="text-sm text-secondary">
                    <UiLink purpose="reference" :href="item.source_url" external>{{ item.country === 'LV' ? providers.LV : providers.SE }}</UiLink>
                    <UiLink purpose="reference" href="https://creativecommons.org/publicdomain/zero/1.0/" external class="ms-2">{{ license }}</UiLink>
                </span>
                <UiButton icon="external" :href="item.url" rel="noopener noreferrer" class="whitespace-normal">{{ t('jobs.partners.open') }}</UiButton>
            </div>
        </article>
    </section>
</template>

<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { onMounted } from 'vue';
import { inspectCompanyQuality } from '../api';
import { useAdminQuery } from '@/modules/admin/composables/useAdminQuery';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';

const language = useLanguageStore();
const { text: t } = language;
const { data, load, loading, error } = useAdminQuery((signal) => inspectCompanyQuality({ signal }));
onMounted(load);
</script>

<template>
    <UiCard variant="surface" class="space-y-4 p-4 sm:p-6">
        <UiRegion layout="toolbar">
            <UiHeading as="h2">{{ t('company.management.quality') }}</UiHeading>
            <UiButton icon="refresh" variant="secondary" :loading="loading" @click="load">{{ t('jobs.search.retry') }}</UiButton>
        </UiRegion>
        <StateBlock v-if="error" state="error" :message="error" />
        <StateBlock v-else-if="loading && !data" state="loading" />
        <template v-if="data">
            <p class="text-secondary">
                <time :datetime="data.checked_at">{{ formatDate(data.checked_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current) }}</time>
            </p>
            <div class="grid gap-3 sm:grid-cols-3">
                <UiStatCard :value="data.companies" :label="t('navigation.admin.companies')" />
                <UiStatCard :value="data.demo_companies" :label="t('company.management.demoCompanies')" />
                <UiStatCard :value="data.demo_with_logo" :label="t('company.management.demoCompaniesWithLogos')" />
            </div>
            <dl class="grid gap-3 sm:grid-cols-2">
                <div v-for="(count, issue) in data.issues" :key="issue" class="flex justify-between gap-3">
                    <dt><UiIcon name="verification" class="me-1" decorative /> {{ t(`company.management.audit.${issue}`) }}</dt>
                    <dd :class="count ? 'font-semibold text-danger' : 'text-secondary'">{{ count }}</dd>
                </div>
            </dl>
        </template>
    </UiCard>
</template>

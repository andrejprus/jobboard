<script setup>
import { computed, onMounted } from 'vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiText from '@/components/ui/UiText.vue';
import { formatDate, formatNumber } from '@/localization/format';
import { useAdminQuery } from '@/modules/admin/composables/useAdminQuery';
import { useLanguageStore } from '@/stores/language';
import { fetchSeoDashboard } from './api';

const emit = defineEmits(['open']);
const language = useLanguageStore();
const { text: t } = language;
const { data, error, load, loading } = useAdminQuery((signal) => fetchSeoDashboard({ signal }));
const audit = computed(() => data.value?.audit);
const issues = computed(() => Object.entries(audit.value?.issues ?? {})
    .filter(([, count]) => count > 0).sort((a, b) => b[1] - a[1]));
const metrics = {
    sitemap_urls: 'link', http_documents: 'document', indexable_documents: 'search',
    uninspected_sitemap_urls: 'time', active_jobs: 'jobs', job_postings: 'verification',
    jobs_without_publication_date: 'calendar', landing_urls: 'website',
};
const results = computed(() => Object.keys(metrics).filter((key) => Object.hasOwn(audit.value?.metrics ?? {}, key)));
const number = (value) => formatNumber(value, undefined, language.current);

onMounted(load);
</script>

<template>
    <UiRegion class="space-y-4" :aria-busy="loading">
        <UiRegion layout="toolbar">
            <UiHeading>{{ t('seo_admin.sections.dashboard') }}</UiHeading>
            <UiButton icon="refresh" variant="secondary" :loading="loading" :disabled="loading" @click="load">
                {{ t(error ? 'common.retry' : 'components.states.refresh') }}
            </UiButton>
        </UiRegion>
        <UiAlert v-if="error" variant="danger" :message="error" announce />
        <UiLoadingState v-if="loading && !data" layout="cards" :count="2" />
        <UiRegion v-if="data" class="seo-overview">
            <UiCard class="seo-panel">
                <template #header>
                    <UiHeading as="h3" size="md" class="seo-panel-title">
                        <UiIcon name="audit" class="text-brand" decorative /> {{ t('seo_admin.sections.audit') }}
                    </UiHeading>
                </template>
                <UiText v-if="!audit" inherit class="text-secondary">{{ t('seo_admin.dashboard.not_run') }}</UiText>
                <UiRegion v-else class="space-y-4">
                    <UiText inherit class="text-sm text-secondary">
                        {{ t('seo_admin.dashboard.observed') }}
                        <time :datetime="audit.observed_at">{{ formatDate(audit.observed_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current) }}</time>
                    </UiText>
                    <UiDescriptionList class="seo-metrics">
                        <UiDescriptionItem v-for="key in results" :key="key" :icon="metrics[key]" :label="t(`seo_admin.dashboard.${key}`)"
                            term-class="text-sm text-secondary" value-class="text-xl font-semibold tabular-nums">
                            {{ number(audit.metrics[key]) }}
                        </UiDescriptionItem>
                    </UiDescriptionList>
                    <UiHeading as="h4">{{ t('seo_admin.dashboard.findings') }}</UiHeading>
                    <UiText v-if="!issues.length" inherit class="text-secondary">{{ t('seo_admin.dashboard.no_issues') }}</UiText>
                    <UiRegion v-else layout="actions">
                        <UiButton v-for="[check, count] in issues" :key="check" icon="audit" variant="secondary" size="sm" @click="emit('open', 'audit', check)">
                            {{ t(`seo_admin.checks.${check}`) }} · {{ number(count) }}
                        </UiButton>
                    </UiRegion>
                </UiRegion>
                <template #footer>
                    <UiButton icon="view" variant="secondary" @click="emit('open', 'audit')">{{ t('seo_admin.sections.audit') }}</UiButton>
                </template>
            </UiCard>
            <UiCard class="seo-panel">
                <template #header>
                    <UiHeading as="h3" size="md" class="seo-panel-title">
                        <UiIcon name="search" class="text-brand" decorative /> {{ t('seo_admin.google_indexing') }}
                    </UiHeading>
                </template>
                <UiRegion layout="actions">
                    <UiButton v-for="status in ['pending', 'failed']" :key="status" :icon="status === 'failed' ? 'audit' : 'time'"
                        variant="secondary" @click="emit('open', 'indexing', status)">
                        {{ t(`seo_admin.indexing_status.${status}`) }} · {{ number(data.queue[status]) }}
                    </UiButton>
                </UiRegion>
                <template #footer>
                    <UiButton icon="analytics" variant="secondary" @click="emit('open', 'indexing')">{{ t('seo_admin.provider_reports') }}</UiButton>
                </template>
            </UiCard>
        </UiRegion>
    </UiRegion>
</template>

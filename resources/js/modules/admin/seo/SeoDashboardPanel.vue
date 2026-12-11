<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { computed, onMounted } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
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
const metrics = ['sitemap_urls', 'http_documents', 'indexable_documents', 'uninspected_sitemap_urls',
    'active_jobs', 'job_postings', 'jobs_without_publication_date', 'landing_urls'];
const queue = ['pending', 'failed'];
const number = (value) => formatNumber(value, undefined, language.current);

onMounted(load);
</script>

<template>
  <div class="space-y-5" :aria-busy="loading">
    <UiAlert v-if="error" variant="danger" :message="error" announce>
      <UiButton icon="refresh" variant="secondary" size="sm" @click="load">{{ t('common.retry') }}</UiButton>
    </UiAlert>
    <section v-if="data" class="space-y-3">
      <UiHeading>{{ t('seo_admin.sections.audit') }}</UiHeading>
      <p v-if="!audit" class="text-secondary">{{ t('seo_admin.dashboard.not_run') }}</p>
      <template v-else>
        <p class="text-sm text-secondary">{{ t('seo_admin.dashboard.observed') }}
          <time :datetime="audit.observed_at">{{ formatDate(audit.observed_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current) }}</time>
        </p>
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <UiDescriptionItem v-for="key in metrics.filter((key) => Object.hasOwn(audit.metrics, key))" :key="key"
            class="rounded-lg border border-subtle bg-surface-muted p-3" icon="statistics" :label="t(`seo_admin.dashboard.${key}`)" term-class="text-sm text-secondary" value-class="text-xl font-semibold tabular-nums">
              {{ number(audit.metrics[key]) }}
          </UiDescriptionItem>
        </dl>
        <UiHeading as="h3">{{ t('seo_admin.dashboard.findings') }}</UiHeading>
        <p v-if="!issues.length" class="text-secondary">{{ t('seo_admin.dashboard.no_issues') }}</p>
        <ul v-else class="flex flex-wrap gap-2">
          <li v-for="[check, count] in issues" :key="check">
            <UiButton icon="audit" variant="secondary" size="sm" @click="emit('open', 'audit', check)">
              {{ t(`seo_admin.checks.${check}`) }} · {{ number(count) }}
            </UiButton>
          </li>
        </ul>
      </template>
    </section>
    <section v-if="data" class="space-y-3">
      <UiHeading>{{ t('seo_admin.google_indexing') }}</UiHeading>
      <ul class="flex flex-wrap gap-2">
        <li v-for="status in queue" :key="status">
          <UiButton icon="analytics" variant="secondary" size="sm" @click="emit('open', 'indexing', status)">
            {{ t(`seo_admin.indexing_status.${status}`) }} · {{ number(data.queue[status]) }}
          </UiButton>
        </li>
      </ul>
      <UiButton icon="analytics" variant="ghost" size="sm" @click="emit('open', 'indexing')">{{ t('seo_admin.provider_reports') }}</UiButton>
    </section>
  </div>
</template>

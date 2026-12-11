<script setup>
import { computed, ref } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { processIndexing, refreshProviders } from './api';
import SeoSearchReports from './SeoSearchReports.vue';

const props = defineProps({ summary: { type: Object, required: true } });
const emit = defineEmits(['processed']);
const language = useLanguageStore();
const { text: t } = language;
const pending = ref('');
const error = ref('');
const batch = ref('');
const fetched = ref(null);
const providers = computed(() => fetched.value ?? props.summary.providers ?? {});

function number(value, options) {
    return formatNumber(value, options, language.current);
}

async function perform(operation) {
    pending.value = operation;
    error.value = '';
    try {
        if (operation === 'providers') fetched.value = await refreshProviders();
        else {
            const result = await processIndexing();
            batch.value = t('seo_admin.batch_result', undefined, result);
            emit('processed');
        }
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        pending.value = '';
    }
}
</script>

<template>
  <div class="grid min-w-0 items-start gap-4 xl:grid-cols-2">
    <UiCard :title="t('seo_admin.google_indexing')">
      <div class="space-y-3">
        <UiAlert v-if="!summary.enabled || !summary.configured" variant="warning" :message="t('seo_admin.indexing_unavailable')" />
        <dl class="flex flex-wrap gap-4">
          <div v-for="(count, key) in summary.counts" :key="key">
            <dt class="text-sm text-secondary">{{ t(`seo_admin.indexing_status.${key}`, key) }}</dt>
            <dd class="font-semibold">{{ number(count) }}</dd>
          </div>
          <div>
            <dt class="text-sm text-secondary">{{ t('seo_admin.daily_quota') }}</dt>
            <dd class="font-semibold">{{ number(summary.daily_used) }} / {{ number(summary.daily_limit) }}</dd>
          </div>
        </dl>
        <UiButton variant="secondary" :loading="pending === 'process'"
          :disabled="!!pending || !summary.enabled || !summary.configured" @click="perform('process')">
          {{ t('seo_admin.process_queue') }}
        </UiButton>
        <UiAlert v-if="batch" :message="batch" announce />
      </div>
    </UiCard>
    <UiCard :title="t('seo_admin.provider_reports')">
      <div class="space-y-3">
        <div v-for="(provider, key) in providers" :key="key" class="space-y-1">
          <p class="font-semibold">{{ t(`seo_admin.providers.${key}`, key) }}</p>
          <p class="text-sm text-secondary">{{ t(`seo_admin.provider_status.${provider.status}`, provider.status) }}</p>
          <template v-if="provider.metrics">
            <p class="text-sm text-secondary">{{ provider.metrics.start_date }} – {{ provider.metrics.end_date }}</p>
            <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
              <div v-for="metric in ['clicks', 'impressions', 'ctr', 'position'].filter(key => provider.metrics[key] !== null)" :key="metric">
                <dt class="text-secondary">{{ t(`seo_admin.metrics.${metric}`) }}</dt>
                <dd class="font-semibold">{{ number(provider.metrics[metric], metric === 'ctr'
                  ? { style: 'percent', maximumFractionDigits: 2 } : { maximumFractionDigits: 2 }) }}</dd>
              </div>
            </dl>
          </template>
        </div>
        <UiButton variant="secondary" :loading="pending === 'providers'" :disabled="!!pending" @click="perform('providers')">
          {{ t('seo_admin.refresh_provider_reports') }}
        </UiButton>
      </div>
    </UiCard>
    <UiAlert v-if="error" class="xl:col-span-2" variant="danger" :message="error" announce />
    <SeoSearchReports />
  </div>
</template>

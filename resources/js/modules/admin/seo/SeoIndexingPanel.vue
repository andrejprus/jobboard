<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { computed, ref, watch } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate, formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { processIndexing, refreshProviders } from './api';
import SeoSearchReports from './SeoSearchReports.vue';

const props = defineProps({ summary: { type: Object, required: true } });
const emit = defineEmits(['processed']);
const language = useLanguageStore();
const { text: t } = language;
const pending = ref('');
const error = ref('');
const batch = ref(null);
const fetched = ref(null);
const providers = computed(() => fetched.value ?? props.summary.providers ?? {});

watch(() => props.summary, () => { fetched.value = null; });

function period(metrics) {
    return [metrics.start_date, metrics.end_date]
        .map(date => formatDate(date, { dateStyle: 'medium' }, language.current)).join(' – ');
}

function number(value, options) {
    return formatNumber(value, options, language.current);
}

async function perform(operation) {
    if (pending.value) return;
    if (operation === 'process') batch.value = null;
    pending.value = operation;
    error.value = '';
    try {
        if (operation === 'providers') fetched.value = await refreshProviders();
        else {
            batch.value = await processIndexing();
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
  <UiRegion class="seo-diagnostics">
    <UiCard :title="t('seo_admin.google_indexing')">
      <UiRegion class="space-y-3">
        <UiAlert v-if="!summary.enabled || !summary.configured" variant="warning" :message="t('seo_admin.indexing_unavailable')" />
        <UiDescriptionList class="seo-metrics">
          <UiDescriptionItem v-for="(count, key) in summary.counts" :key="key" icon="verification" :label="t(`seo_admin.indexing_status.${key}`, key)" term-class="text-sm text-secondary" value-class="font-semibold">
              {{ number(count) }}
          </UiDescriptionItem>
          <UiDescriptionItem icon="statistics" :label="t('seo_admin.daily_quota')" term-class="text-sm text-secondary" value-class="font-semibold">
              {{ number(summary.daily_used) }} / {{ number(summary.daily_limit) }}
          </UiDescriptionItem>
        </UiDescriptionList>
        <UiButton icon="tasks" variant="secondary" :loading="pending === 'process'"
          :disabled="!!pending || !summary.enabled || !summary.configured" @click="perform('process')">
          {{ t('seo_admin.process_queue') }}
        </UiButton>
        <UiAlert v-if="batch" :message="t('seo_admin.batch_result', undefined, batch)" announce />
      </UiRegion>
    </UiCard>
    <UiCard :title="t('seo_admin.provider_reports')">
      <UiRegion class="space-y-3">
        <UiRegion v-for="(provider, key) in providers" :key="key" class="space-y-1 rounded-lg bg-surface-muted p-3">
          <UiText inherit class="font-semibold">{{ t(`seo_admin.providers.${key}`, key) }}</UiText>
          <UiText inherit class="text-sm text-secondary">{{ t(`seo_admin.provider_status.${provider.status}`, provider.status) }}</UiText>
          <template v-if="provider.metrics">
            <UiText inherit class="text-sm text-secondary">{{ period(provider.metrics) }}</UiText>
            <UiDescriptionList class="seo-metrics text-sm">
              <UiDescriptionItem v-for="metric in ['clicks', 'impressions', 'ctr', 'position'].filter(key => provider.metrics[key] != null)" :key="metric" icon="statistics" :label="t(`seo_admin.metrics.${metric}`)" term-class="text-secondary" value-class="font-semibold">
                  {{ number(provider.metrics[metric], metric === 'ctr'
                  ? { style: 'percent', maximumFractionDigits: 2 } : { maximumFractionDigits: 2 }) }}
              </UiDescriptionItem>
            </UiDescriptionList>
          </template>
        </UiRegion>
        <UiButton icon="refresh" variant="secondary" :loading="pending === 'providers'" :disabled="!!pending" @click="perform('providers')">
          {{ t('seo_admin.refresh_provider_reports') }}
        </UiButton>
      </UiRegion>
    </UiCard>
    <UiAlert v-if="error" class="col-span-full" variant="danger" :message="error" announce />
    <SeoSearchReports />
  </UiRegion>
</template>

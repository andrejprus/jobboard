<script setup>
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
defineProps({
    title: { type: String, required: true },
    rows: { type: Array, required: true },
});

const language = useLanguageStore();
const { text: uiText } = language;
</script>

<template>
  <section class="ui-surface p-4">
    <h2 class="mb-3 text-card-title text-strong">{{ title }}</h2>
    <dl v-if="rows.length" class="divide-y divide-subtle">
      <div v-for="row in rows" :key="row.label" class="flex items-center justify-between gap-6 py-2 text-sm">
        <dt class="text-secondary"><slot name="label" :row="row">{{ row.label }}</slot></dt>
        <dd class="font-medium tabular-nums text-strong">{{ formatNumber(row.value, undefined, language.current) }}</dd>
      </div>
    </dl>
    <p v-else class="py-2 text-sm text-muted">{{ uiText('admin.ui.no-recorded-data') }}</p>
  </section>
</template>

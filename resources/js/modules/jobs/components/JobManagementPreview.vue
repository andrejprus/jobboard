<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate, panel } from '@/composables/employerWorkspace';
import type { EmployerJob } from '@/types/openapi.generated';

defineProps<{ job: EmployerJob }>();

const { text: t } = useLanguageStore();
</script>

<template>
  <section :class="panel" class="ui-section-flow">
    <UiHeading as="h2" class="font-semibold">{{ t('employer.ui.vacancy-preview') }}</UiHeading>
    <p class="text-sm text-secondary">{{ t('employer.ui.published-value1-expires-value2', undefined, { value1: (formatDate(job.published_at)), value2: (formatDate(job.expires_at)) }) }}</p>
    <RichTextContent :value="job.form?.description ?? job.description" class="text-sm text-strong" />
    <UiRegion v-if="job.form?.hiring_process_document || job.form?.hiring_process" layout="flow">
      <UiHeading as="h3" class="text-card-title">{{ t('editor.hiringProcess') }}</UiHeading>
      <RichTextContent :value="job.form.hiring_process_document ?? job.form.hiring_process ?? undefined" class="text-sm text-strong" />
    </UiRegion>
  </section>
</template>

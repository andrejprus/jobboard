<script setup>
import { onMounted } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import SettingsSection from '@/components/ui/SettingsSection.vue';
import { adminApi } from '../api';
import { copy } from '../copy';
import { useAdminQuery } from '../useAdminQuery';

const { data, loading, error, load } = useAdminQuery((signal) => adminApi.get('/backup', { signal }));
onMounted(load);
</script>

<template>
  <section class="max-w-3xl space-y-4">
    <PageHeader :title="copy.pages.backup.title" :description="copy.pages.backup.description" />
    <StateBlock v-if="error" state="error" :message="error" action-label="Retry" @action="load" />
    <StateBlock v-else-if="loading" state="loading" />
    <SettingsSection v-else-if="data" title="Backup policy">
      <dl class="space-y-2 text-sm">
        <div class="flex justify-between gap-4"><dt>Scheduled backup jobs</dt><dd class="font-semibold">{{ data.scheduled ? 'Enabled' : 'Disabled' }}</dd></div>
        <div class="flex justify-between gap-4"><dt>Managed restore points</dt><dd class="font-semibold">{{ data.managed_restore_points }}</dd></div>
      </dl>
    </SettingsSection>
  </section>
</template>

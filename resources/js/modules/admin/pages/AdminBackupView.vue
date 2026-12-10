<script setup>
import { loadBackupStatus } from '@/modules/admin/api';
import { useLanguageStore } from '@/stores/language';
import { onMounted } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import SettingsSection from '@/modules/settings/components/SettingsSection.vue';
import { useCopy } from '../../../localization/cabinets/admin';
import { useAdminQuery } from '../composables/useAdminQuery';

const copy = useCopy();
const { data, loading, error, load } = useAdminQuery((signal) => loadBackupStatus({ signal }));
onMounted(load);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section class="max-w-3xl space-y-4">
    <PageHeader :title="copy.pages.backup.title" :description="copy.pages.backup.description" />
    <StateBlock v-if="error" state="error" :message="error" :action-label="uiText('common.retry')" @action="load" />
    <StateBlock v-else-if="loading" state="loading" />
    <SettingsSection v-else-if="data" :title="uiText('admin.ui.backup-policy')">
      <dl class="space-y-2 text-sm">
        <div class="flex justify-between gap-4"><dt>{{ uiText('admin.ui.scheduled-backup-jobs') }}</dt><dd class="font-semibold">{{ data.scheduled ? uiText('admin.ui.enabled') : uiText('admin.ui.disabled') }}</dd></div>
        <div class="flex justify-between gap-4"><dt>{{ uiText('admin.ui.managed-restore-points') }}</dt><dd class="font-semibold">{{ data.managed_restore_points }}</dd></div>
      </dl>
    </SettingsSection>
  </section>
</template>

<script setup>
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { loadBackupStatus } from '@/modules/admin/api';
import { useLanguageStore } from '@/stores/language';
import { onMounted } from 'vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import { useCopy } from '../../../localization/cabinets/admin';
import { useAdminQuery } from '../composables/useAdminQuery';

const copy = useCopy();
const { data, loading, error, load } = useAdminQuery((signal) => loadBackupStatus({ signal }));
onMounted(load);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <UiRegion as="section" class="space-y-4">
    <AdminPageHeader :title="copy.pages.backup.title" :description="copy.pages.backup.description" />
    <StateBlock v-if="error" state="error" :message="error" :action-label="uiText('common.retry')" @action="load" />
    <StateBlock v-else-if="loading" state="loading" />
    <SettingsSection v-else-if="data" :title="uiText('admin.ui.backup-policy')">
      <UiDescriptionList class="space-y-2 text-sm">
        <UiDescriptionItem class="flex justify-between gap-4" icon="backup" :label="uiText('admin.ui.scheduled-backup-jobs')" value-class="font-semibold">
            {{ data.scheduled ? uiText('admin.ui.enabled') : uiText('admin.ui.disabled') }}
        </UiDescriptionItem>
        <UiDescriptionItem class="flex justify-between gap-4" icon="backup" :label="uiText('admin.ui.managed-restore-points')" value-class="font-semibold">
            {{ data.managed_restore_points }}
        </UiDescriptionItem>
      </UiDescriptionList>
    </SettingsSection>
  </UiRegion>
</template>

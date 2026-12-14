<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import { useLanguageStore } from '@/stores/language';
import AvatarCatalogPanel from '../components/AvatarCatalogPanel.vue';
import AvatarAssignmentsPanel from '../components/AvatarAssignmentsPanel.vue';
import PublicImageLibraryPanel from '../components/PublicImageLibraryPanel.vue';
import AvatarMaintenancePanel from '../components/AvatarMaintenancePanel.vue';

const { text: t } = useLanguageStore();
const panel = ref('catalog');
const tabs = computed(() => [
    { id: 'catalog', icon: 'photo', label: t('admin.avatar-media.catalog') },
    { id: 'assignments', icon: 'profile', label: t('admin.avatar-media.assignments') },
    { id: 'public-images', icon: 'website', label: t('media.library') },
    { id: 'maintenance', icon: 'settings', label: t('admin.avatar-media.maintenance') },
]);
</script>

<template>
  <UiRegion as="section" class="space-y-4">
    <AdminPageHeader :title="t('admin.avatar-media.title')" :description="t('admin.avatar-media.description')" />
    <UiTabs v-model="panel" :items="tabs" :label="t('admin.avatar-media.title')">
      <template #catalog><AvatarCatalogPanel v-if="panel === 'catalog'" /></template>
      <template #assignments><AvatarAssignmentsPanel v-if="panel === 'assignments'" /></template>
      <template #public-images><PublicImageLibraryPanel v-if="panel === 'public-images'" /></template>
      <template #maintenance><AvatarMaintenancePanel v-if="panel === 'maintenance'" /></template>
    </UiTabs>
  </UiRegion>
</template>

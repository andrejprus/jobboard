<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import AdminPageHeader from '../components/AdminPageHeader.vue';
import AdminDashboardOverview from '../components/AdminDashboardOverview.vue';

const { page = 'dashboard' } = defineProps<{ page?: 'dashboard' | 'analytics' }>();
const auth = useAuthStore();
const { text: t } = useLanguageStore();
</script>

<template>
    <UiRegion as="section" class="space-y-4">
        <AdminPageHeader
            :title="page === 'dashboard' ? t('dashboard.admin.title') : t('navigation.admin.analytics')"
            :description="page === 'dashboard' ? t('dashboard.admin.description') : t('admin.pages.analytics.description')" />
        <AdminDashboardOverview v-if="auth.can('admin.overview')" />
        <StateBlock v-else :title="t('admin.ui.dashboard-access-is-restricted')" :message="t('admin.dashboard.permissionRequired')" />
    </UiRegion>
</template>

<script setup>
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import { useLanguageStore } from '@/stores/language';
import SeoDashboardPanel from '../seo/SeoDashboardPanel.vue';
import SeoRecordsPanel from '../seo/SeoRecordsPanel.vue';
import { sectionIcons } from '../seo/fields';
import '../../../../scss/layouts/_admin-catalog.scss';
import '../../../../scss/layouts/_admin-seo.scss';

const { text: t } = useLanguageStore();
const section = ref('dashboard');
const filter = ref('');
const records = useTemplateRef('records');
const tabs = computed(() => Object.entries(sectionIcons).map(([id, icon]) => ({
    id, icon, label: t(`seo_admin.sections.${id}`),
})));

async function openSection(id, value = '') {
    filter.value = value;
    section.value = id;
    await nextTick();
    records.value?.focus();
}
</script>

<template>
    <UiRegion as="section" class="seo-workspace space-y-4">
        <AdminPageHeader :title="t('seo_admin.title')" :description="t('seo_admin.description')" />
        <UiTabs v-model="section" class="admin-catalog-tabs seo-tabs" :items="tabs" :label="t('seo_admin.title')" @change="filter = ''">
            <template #shared>
                <SeoDashboardPanel v-if="section === 'dashboard'" @open="openSection" />
                <SeoRecordsPanel v-else ref="records" :key="section" :section="section" :initial-filter="filter" />
            </template>
        </UiTabs>
    </UiRegion>
</template>

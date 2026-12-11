<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import { computed, inject, ref } from 'vue';
import { useCompanyContext } from '@/composables/employerWorkspace';
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobDraftsTable from '../components/JobDraftsTable.vue';

const company = inject('selectedEmployerCompany', ref(null));
const canManage = computed(() => company.value?.abilities?.includes('jobs.manage') === true);
const { scoped } = useCompanyContext();
const { text: t } = useLanguageStore();
</script>

<template>
    <PageHeader :title="t('jobForm.ui.my-vacancy-drafts')">
        <template #actions>
            <UiButton icon="jobs" :to="scoped(pagePath('employer.jobs'), { lifecycle: 'draft' })" variant="secondary">{{ t('navigation.employer.jobs') }}</UiButton>
            <UiButton icon="add" v-if="company?.can_create_jobs" :to="scoped(pagePath('employer.jobs.new'))">{{ t('common.ui.create-vacancy') }}</UiButton>
        </template>
    </PageHeader>
    <JobDraftsTable v-if="canManage" />
    <StateBlock v-else state="empty" :title="t('errors.workspaceUnavailable')" />
</template>

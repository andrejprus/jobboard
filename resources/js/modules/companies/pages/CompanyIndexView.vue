<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { computed } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';
import CompanyDirectoryCard from '../components/CompanyDirectoryCard.vue';
import CompanyDirectoryFilters from '../components/CompanyDirectoryFilters.vue';
import CompanySavedSearches from '../components/public/CompanySavedSearches.vue';
import { useCompanyDirectory } from '../composables/useCompanyDirectory';

const { filters, filtered, page, result, loading, error, fieldErrors, retry, apply, clear, changePage } = useCompanyDirectory();
const language = useLanguageStore();
const { text: t } = language;
const lastPage = computed(() => result.value?.meta.last_page ?? 1);
const companies = computed(() => result.value?.data ?? []);
const canRetry = computed(() => Object.keys(fieldErrors.value).length === 0);
</script>

<template>
    <UiRegion class="space-y-6 py-8">
        <PageHeader :title="t('navigation.public.companies')" :description="t('company.directory.intro')">
            <template #actions><CompanySavedSearches :filters="filters" @apply="apply" /></template>
        </PageHeader>
        <CompanyDirectoryFilters :filters="filters" :errors="fieldErrors" :busy="loading" @apply="apply" @clear="clear" />
        <UiRegion as="section" class="space-y-4" :aria-label="t('navigation.public.companies')" :aria-busy="loading || undefined">
            <StateBlock v-if="error" state="error" :message="error" :action-label="canRetry ? t('common.retry') : t('jobs.search.reset')"
                @action="canRetry ? retry() : clear()" />
            <StateBlock v-else-if="loading && !result" layout="cards" state="loading" />
            <template v-else>
                <StateBlock v-if="loading" layout="inline" state="loading" :title="t('common.ui.loading')" />
                <UiText inherit v-else class="text-sm text-secondary" role="status">
                    {{ t('company.directory.total', undefined, { count: result?.meta.total ?? 0 }) }}
                </UiText>
                <StateBlock v-if="!loading && page > lastPage" :action-label="t('jobs.search.previous')" @action="changePage(lastPage)" />
                <StateBlock v-else-if="!loading && !companies.length" :title="t(filtered ? 'company.directory.noMatches' : 'company.ui.no-companies-yet')"
                    :action-label="filtered ? t('jobs.search.reset') : ''" @action="clear" />
                <UiRecordList v-else-if="companies.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="list" :items="companies" item-class="min-w-0" v-slot="{ item: company }">
                    <CompanyDirectoryCard :company="company" variant="detailed" />
                </UiRecordList>
                <UiPagination :page="page" :last-page="lastPage" size="md" compact :loading="loading" @update:page="changePage" />
            </template>
        </UiRegion>
    </UiRegion>
</template>

<script setup>
import { computed, onMounted, ref, useTemplateRef } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useAdminQuery } from '@/modules/admin/composables/useAdminQuery';
import { useLanguageStore } from '@/stores/language';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import SeoDocumentEditor from './SeoDocumentEditor.vue';
import SeoFilters from './SeoFilters.vue';
import SeoIndexingPanel from './SeoIndexingPanel.vue';
import SeoRecordDetails from './SeoRecordDetails.vue';
import { listSeo, retryIndexing } from './api';
import { fields, sectionIcons, tableFields } from './fields';
import { useSeoLabels } from './useSeoLabels';

const { section, initialFilter } = defineProps({
    section: { type: String, required: true },
    initialFilter: { type: String, default: '' },
});
const language = useLanguageStore();
const { text: t } = language;
const { sectionLabel, rowLabel, fieldLabel, valueLabel } = useSeoLabels(section);
const heading = useTemplateRef('heading');
const editable = Object.hasOwn(fields, section);
const tableKeys = tableFields[section];
const columns = computed(() => [
    ...tableKeys.map((key) => ({ key, label: fieldLabel(key) })),
    { key: 'actions', labelKey: 'common.ui.action' },
]);
const selected = ref(null);
const page = ref(1);
const filters = ref(initialFilter ? { [section === 'audit' ? 'check' : 'status']: initialFilter } : {});
const summary = ref(null);
const retrying = ref(null);
const error = ref('');
const feedback = ref('');
const { load, data, meta, loading, error: listError, errorState } = useAdminQuery(async (signal) => {
    const response = await listSeo(section, { signal, params: { page: page.value, ...filters.value } });
    if (!signal.aborted) summary.value = response.summary ?? null;
    return response;
});

async function showPage(next) {
    page.value = next;
    await load();
    if (!listError.value && !loading.value && meta.value && page.value > meta.value.last_page) {
        page.value = meta.value.last_page;
        await load();
    }
}

// Only include visible text columns which the search endpoint matches.
const searchColumns = {
    metadata: ['path'], landings: ['title', 'slug'], redirects: ['source_path', 'target_path'], audit: ['path'],
}[section];
const suggestions = computed(() => {
    if (!searchColumns) return undefined;
    if (loading.value || listError.value) return [];
    return searchColumns.flatMap(key => (data.value ?? []).flatMap(row => {
        const value = row[key];
        return typeof value === 'string' && value.trim()
            ? [{ value, group: fieldLabel(key), icon: key === 'title' ? 'document' : 'link' }] : [];
    }));
});

function apply(filtersToApply) {
    filters.value = filtersToApply;
    error.value = '';
    feedback.value = '';
    return showPage(1);
}

async function retry(row) {
    if (retrying.value !== null) return;
    retrying.value = row.id;
    error.value = '';
    feedback.value = '';
    try {
        const result = await retryIndexing(row.id);
        feedback.value = result.queued > 0 ? 'seo_admin.retry_success' : 'seo_admin.retry_skipped';
        await showPage(page.value);
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        retrying.value = null;
    }
}

onMounted(load);
defineExpose({ focus: () => heading.value?.$el.focus() });
</script>

<template>
    <UiRegion class="space-y-4">
        <UiRegion layout="toolbar">
            <UiHeading ref="heading" tabindex="-1" class="flex min-w-0 items-center gap-2 wrap-anywhere">
                <UiIcon :name="sectionIcons[section]" class="text-brand" decorative />
                {{ sectionLabel(section) }}
                <UiBadge v-if="meta" class="tabular-nums" aria-hidden="true">{{ formatNumber(meta.total, undefined, language.current) }}</UiBadge>
            </UiHeading>
            <UiRegion layout="actions">
                <UiButton icon="refresh" variant="secondary" :loading="loading" :disabled="loading" @click="showPage(page)">
                    {{ t('components.states.refresh') }}
                </UiButton>
                <UiButton v-if="editable" icon="add" aria-haspopup="dialog" @click="selected = {}">{{ t('admin.ui.add-entry') }}</UiButton>
            </UiRegion>
        </UiRegion>
        <SeoFilters :section="section" :suggestions="suggestions" :applied="filters" :loading="loading" @apply="apply" />
        <UiAlert v-if="error" variant="danger" :message="error" announce />
        <UiAlert v-if="feedback" :message="t(feedback)" announce />
        <UiDataTable :table-key="`admin.seo.${section}`" :caption="sectionLabel(section)" :columns="columns" :rows="data ?? []" :row-label="rowLabel"
            :page="meta?.current_page ?? 1" :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null"
            :loading="loading" :error="listError" :error-state="errorState" @retry="showPage(page)" @update:page="showPage">
            <template v-for="key in tableKeys" :key="key" #[`cell-${key}`]="{ row, value }">
                <UiBadge v-if="section === 'landings' && key === 'published_at'" :variant="row.approved ? 'success' : 'neutral'" dot>
                    {{ t(row.approved ? 'seo_admin.landing_published' : row.published_at ? 'seo_admin.landing_pending' : 'seo_admin.landing_draft') }}
                </UiBadge>
                <UiFlagLabel v-else-if="key === 'locale'" :locale="value" />
                <UiBadge v-else-if="typeof value === 'boolean'" :variant="value ? 'success' : 'neutral'" dot>{{ valueLabel(key, value) }}</UiBadge>
                <UiText v-else as="span" inherit class="wrap-anywhere">{{ valueLabel(key, value) }}</UiText>
            </template>
            <template #cell-actions="{ row }">
                <UiButton v-if="section !== 'indexing'" :icon="editable ? 'edit' : 'view'" variant="secondary" size="sm"
                    aria-haspopup="dialog" @click="selected = row">{{ t(editable ? 'common.ui.edit' : 'common.ui.open') }}</UiButton>
                <UiButton v-else-if="row.status === 'failed'" icon="refresh" variant="secondary" size="sm" :loading="retrying === row.id"
                    :disabled="retrying !== null" @click="retry(row)">{{ t('common.retry') }}</UiButton>
                <UiText v-else as="span" inherit aria-hidden="true">—</UiText>
            </template>
        </UiDataTable>
        <SeoIndexingPanel v-if="section === 'indexing' && summary" :summary="summary" @processed="showPage(page)" />
        <SeoDocumentEditor v-if="selected && editable" :section="section" :document="selected" @changed="showPage(page)" @close="selected = null" />
        <SeoRecordDetails v-else-if="selected" :detail="selected" :title="sectionLabel(section)" :fields="tableKeys"
            :field-label="fieldLabel" :value-label="valueLabel" @close="selected = null" />
    </UiRegion>
</template>

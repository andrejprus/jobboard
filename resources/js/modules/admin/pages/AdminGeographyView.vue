<script setup>
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed, ref, shallowRef } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiBreadcrumbs from '@/components/navigation/UiBreadcrumbs.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { exportGeography } from '@/modules/geography/api';
import GeographyBranch from '@/modules/geography/components/GeographyBranch.vue';
import GeographyEditor from '@/modules/geography/components/GeographyEditor.vue';
import { geographicName, useGeographyLabels } from '@/modules/geography/labels';
import { download } from '../download';

const { text } = useGeographyLabels();
const query = ref('');
const term = computed(() => query.value.trim());
const selected = ref([]);
const matches = shallowRef({ options: [], pending: false, failed: false });
const picked = shallowRef(null);
const editor = ref(null);
const revision = ref(0);
const exporting = ref(false);
const exportError = ref(false);
const crumbs = computed(() => [{ label: text('title') }, ...selected.value.map((row) => ({
    label: geographicName(row), country: 'phone_code' in row ? row.code : undefined,
}))]);

function search(value) {
    picked.value = null;
    selected.value = [];
    query.value = value;
}

function choose(option) {
    picked.value = option;
    selected.value = option?.trail ?? [];
}

function updateMatches(page) {
    matches.value = page;
    if (picked.value && !page.pending && !page.failed) {
        choose(page.options.find(({ value }) => value === picked.value.value));
    }
}

function edit(kind, record, trail) {
    selected.value = trail;
    editor.value = { kind, record, trail };
}

function add(kind, trail = []) {
    editor.value = { kind: { countries: 'country', regions: 'region', cities: 'city' }[kind], trail };
}

function refresh() {
    revision.value += 1;
}

function saved() {
    editor.value = null;
    refresh();
}

async function exportRows() {
    const country = selected.value[0]?.code;
    exporting.value = true;
    exportError.value = false;
    try {
        const file = await exportGeography(country);
        download(file, `geography${country ? '-' + country : ''}.csv`);
    } catch {
        exportError.value = true;
    } finally {
        exporting.value = false;
    }
}
</script>

<template>
    <UiRegion as="section">
        <AdminPageHeader class="[&_[data-test=page-actions]]:max-w-full" :title="text('title')" :description="text('description')">
            <template #actions>
                <UiButton size="sm" variant="secondary" @click="refresh">
                    <template #leading><UiIcon name="refresh" /></template>{{ text('refresh') }}
                </UiButton>
                <UiButton size="sm" variant="secondary" :loading="exporting" :loading-label="text('loading')" @click="exportRows">
                    <template #leading><UiIcon name="download" /></template>{{ text('export') }}
                </UiButton>
                <UiButton size="sm" @click="add('countries')">
                    <template #leading><UiIcon name="add" /></template>{{ text('add', { kind: text('country') }) }}
                </UiButton>
            </template>
        </AdminPageHeader>
        <UiAlert v-if="exportError" variant="danger" announce :title="text('exportError')" />
        <UiRegion class="mb-4 space-y-3">
            <UiBreadcrumbs :items="crumbs" :label="text('breadcrumb')" />
            <FormField icon="search" id="admin-geography-search" name="q" :label="text('search')" class="location-search-panel">
                <FormCombobox :model-value="picked?.value" :selected-label="picked?.label ?? query" :clearable-selection="Boolean(query)"
                    :options="matches.options" :options-loading="matches.pending" :filter="false" aria-autocomplete="list"
                    :placeholder="text('searchPlaceholder')" maxlength="100" @search="search" @select="choose">
                    <template #prefix><UiCountryFlag :code="picked?.code" /></template>
                    <template #option="{ option }">
                        <UiFlagLabel :code="option.code">
                            <UiText as="span" inherit class="block">{{ option.label }}</UiText>
                            <UiText as="span" inherit class="block text-xs text-muted">{{ option.description }}</UiText>
                        </UiFlagLabel>
                    </template>
                    <template #empty>{{ text(matches.pending ? 'loading' : matches.failed ? 'fetchError' : 'empty') }}</template>
                </FormCombobox>
            </FormField>
        </UiRegion>
        <UiCard>
            <GeographyBranch :kind="term ? 'search' : 'countries'" :query="term" :revision="revision"
                :selected-key="picked?.value" @results="updateMatches" @inspect="selected = $event" @edit="edit" @add="add" />
        </UiCard>
        <GeographyEditor v-if="editor" v-bind="editor" @close="editor = null" @saved="saved" />
    </UiRegion>
</template>

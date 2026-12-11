<script setup>
import { computed, ref, watch } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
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
const editor = ref(null);
const revision = ref(0);
const exporting = ref(false);
const exportError = ref(false);
const crumbs = computed(() => [{ label: text('title') }, ...selected.value.map((row) => ({
    label: geographicName(row), country: 'phone_code' in row ? row.code : undefined,
}))]);

watch(term, () => { selected.value = []; });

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
    <section>
        <PageHeader class="[&_[data-test=page-actions]]:max-w-full" :title="text('title')" :description="text('description')">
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
        </PageHeader>
        <UiAlert v-if="exportError" variant="danger" announce :title="text('exportError')" />
        <div class="mb-4 space-y-3">
            <UiBreadcrumbs :items="crumbs" :label="text('breadcrumb')" />
            <FormField icon="search" :label="text('search')" class="max-w-md">
                <FormSearchInput v-model="query" :placeholder="text('searchPlaceholder')" maxlength="100">
                    <template #prefix><UiIcon name="search" /></template>
                </FormSearchInput>
            </FormField>
        </div>
        <UiCard>
            <GeographyBranch :kind="term ? 'search' : 'countries'" :query="term" :revision="revision"
                @inspect="selected = $event" @edit="edit" @add="add" />
        </UiCard>
        <GeographyEditor v-if="editor" v-bind="editor" @close="editor = null" @saved="saved" />
    </section>
</template>

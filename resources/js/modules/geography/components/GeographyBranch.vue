<script setup>
import { computed, reactive, useId, useTemplateRef, watch } from 'vue';
import UiEmptyState from '@/components/feedback/UiEmptyState.vue';
import UiErrorState from '@/components/feedback/UiErrorState.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { geographyPath } from '../api';
import { useGeographyLabels } from '../labels';
import { directoryEntry } from '../directory';
import { useGeographyPage } from '../composables/useGeographyPage';
import GeographyEntry from './GeographyEntry.vue';

const props = defineProps({
    kind: { type: String, default: 'countries' },
    trail: { type: Array, default: () => [] },
    query: { type: String, default: '' },
    filters: Object,
    revision: Number,
    resetVersion: Number,
    selectedKey: String,
});
const emit = defineEmits(['inspect', 'editor', 'results', 'reset', 'reconcile']);
const { locale, text } = useGeographyLabels();
const id = useId();
const branch = useTemplateRef('branch');
const opened = reactive(new Set());
const path = computed(() => geographyPath(props.kind, {
    country: props.trail[0]?.code, region: props.trail[1]?.id,
}, 'admin'));
const { records, loading, error, page, lastPage, total, reload } = useGeographyPage({
    path, scope: () => 'admin', locale, query: () => props.query, filters: () => props.filters,
    perPage: computed(() => props.trail.length ? 25 : 50),
});
const entries = computed(() => records.value.map(row => directoryEntry(row, props.kind, props.trail, text)));
const visible = computed(() => props.selectedKey ? entries.value.filter(entry => entry.value === props.selectedKey) : entries.value);

watch([entries, loading, error], ([rows, pending, failed]) => {
    if (!props.trail.length) {
        emit('results', { options: rows.map(entry => entry.option), pending, failed, total: total.value });
    }
    if (pending || failed) return;
    for (const key of opened) {
        if (!rows.some(entry => entry.value === key && entry.expandable)) opened.delete(key);
    }
    emit('reconcile', { trail: props.trail, entries: rows });
}, { immediate: true });

function inspect(entry) {
    if (entry.expandable && opened.delete(entry.value)) {
        emit('inspect', props.trail);
        return;
    }
    if (entry.expandable) opened.add(entry.value);
    emit('inspect', entry.trail);
}

function showPage(number) {
    opened.clear();
    emit('inspect', props.trail);
    page.value = number;
    branch.value?.focus({ preventScroll: true });
    branch.value?.scrollIntoView?.({ block: 'start' });
}

watch(() => props.revision, reload);
watch([path, () => props.query, () => props.filters, () => props.resetVersion], () => {
    opened.clear();
    page.value = 1;
});
</script>

<template>
    <div ref="branch" class="geo-branch" tabindex="-1" :aria-busy="loading || undefined">
        <UiLoadingState v-if="loading && !records.length" :label="text('loading')" layout="list" :count="3" />
        <UiErrorState v-else-if="error" :title="text('fetchError')" :action-label="text('retry')" @retry="reload" />
        <UiEmptyState v-else-if="!entries.length" :title="text('empty')"
            :action-label="kind === 'search' ? text('reset') : undefined" @action="emit('reset')" />
        <ul v-else class="geo-list">
            <li v-for="entry in visible" :key="entry.value">
                <GeographyEntry :entry="entry" :expanded="opened.has(entry.value)" :controls="id + entry.value"
                    :show-context="kind === 'search'" @inspect="inspect(entry)" @editor="emit('editor', $event)" />
                <div v-if="entry.expandable && opened.has(entry.value)" :id="id + entry.value" class="geo-children">
                    <GeographyBranch :kind="entry.child" :trail="entry.trail" :revision="revision"
                        @reconcile="emit('reconcile', $event)" @inspect="emit('inspect', $event)" @editor="emit('editor', $event)" />
                </div>
            </li>
        </ul>
        <UiPagination v-if="!selectedKey && !error" :page="page" :last-page="lastPage" :loading="loading"
            :label="text('pagination')" :previous-label="text('previous')" :next-label="text('next')"
            :page-label="number => text('page', { page: number })" @update:page="showPage" />
    </div>
</template>

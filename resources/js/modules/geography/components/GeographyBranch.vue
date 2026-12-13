<script setup>
import { computed, reactive, useId, watch } from 'vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiEmptyState from '@/components/feedback/UiEmptyState.vue';
import UiErrorState from '@/components/feedback/UiErrorState.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { geographyPath } from '../api';
import { geographicName, useGeographyLabels } from '../labels';
import { useGeographyPage } from '../composables/useGeographyPage';

const props = defineProps({
    kind: { type: String, default: 'countries' },
    trail: { type: Array, default: () => [] },
    query: { type: String, default: '' },
    revision: { type: Number, default: 0 },
    selectedKey: String,
});
const emit = defineEmits(['inspect', 'edit', 'add', 'results']);
const { locale, text } = useGeographyLabels();
const id = useId();
const opened = reactive(new Set());
const country = computed(() => props.trail[0]);
const region = computed(() => props.trail[1]);
const activeParents = computed(() => props.trail.every((ancestor) => ancestor.is_active));
const path = computed(() => geographyPath(props.kind, { country: country.value?.code, region: region.value?.id }, 'admin'));
const { records, loading, error, page, lastPage, reload } = useGeographyPage({
    path, scope: () => 'admin', locale, query: () => props.query, perPage: props.kind === 'countries' ? 50 : 25,
});
const kinds = { countries: 'country', regions: 'region', cities: 'city' };
const icons = { region: 'map', city: 'location' };

function kindOf(row) {
    return kinds[row.kind] ?? row.kind ?? kinds[props.kind];
}

function trailFor(row) {
    if (props.kind === 'search') return [row.country, row.region, row].filter(Boolean);
    return [...props.trail, row];
}

function keyOf(row) {
    return `${kindOf(row)}-${row.id}`;
}

const visibleRows = computed(() => props.selectedKey
    ? records.value.filter((row) => keyOf(row) === props.selectedKey)
    : records.value);

// The combobox and the editable list share the current administrative page, including inactive records.
watch([records, loading, error], ([rows, pending, failed]) => {
    if (props.trail.length) return;
    const options = rows.map((row) => {
        const trail = trailFor(row);
        const description = [
            text(kindOf(row)), ...trail.slice(0, -1).reverse().map(geographicName),
            row.code, !row.is_active && text('inactive'),
        ].filter(Boolean).join(' · ');
        return { value: keyOf(row), label: geographicName(row), code: trail[0]?.code, description, trail };
    });
    emit('results', { options, pending, failed });
}, { immediate: true });

function hasBranches(row) {
    return props.kind !== 'search' && (kindOf(row) === 'country' || kindOf(row) === 'region') && row.has_children;
}

function inspect(row) {
    if (hasBranches(row)) {
        if (opened.has(row.id)) {
            opened.delete(row.id);
            emit('inspect', props.trail);
            return;
        }
        opened.add(row.id);
    }
    emit('inspect', trailFor(row));
}

function childKind(row) {
    return props.kind === 'countries' && !row.allows_direct_cities ? 'regions' : 'cities';
}

function showPage(number) {
    opened.clear();
    page.value = number;
}

watch(() => props.revision, reload);
watch(() => props.query, () => opened.clear());
</script>

<template>
    <div class="space-y-2" :aria-busy="loading || undefined">
        <UiLoadingState v-if="loading" :label="text('loading')" layout="list" :count="2" />
        <UiErrorState v-else-if="error" :title="text('fetchError')" :action-label="text('retry')" @retry="reload" />
        <UiEmptyState v-else-if="records.length === 0" :title="text('empty')" />
        <ul v-else class="divide-y divide-subtle">
            <li v-for="row in visibleRows" :key="keyOf(row)" class="py-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <UiButton variant="ghost" size="sm" class="min-w-0 justify-start text-start whitespace-normal"
                        :aria-expanded="hasBranches(row) ? opened.has(row.id) : undefined"
                        :aria-controls="hasBranches(row) && opened.has(row.id) ? `${id}-${row.id}` : undefined"
                        @click="inspect(row)">
                        <template #leading>
                            <UiIcon v-if="hasBranches(row)" :name="opened.has(row.id) ? 'expand' : 'chevron-right'" />
                            <UiCountryFlag v-if="kindOf(row) === 'country'" :code="row.code" />
                            <UiIcon v-else :name="icons[kindOf(row)]" :size="16" />
                        </template>
                        <span class="wrap-anywhere">{{ geographicName(row) }}<span v-if="row.code" class="text-muted">{{ ' ' + row.code }}</span><span
                            v-else-if="row.type" class="text-muted">{{ ' ' + (text('locationType.' + row.type) ?? row.type) }}</span></span>
                    </UiButton>
                    <div class="flex flex-wrap items-center gap-2 ps-2">
                        <span v-if="kindOf(row) === 'country'" class="text-xs text-muted">{{ text('regionsCount', { count: row.regions_count }) }}</span>
                        <span v-if="kindOf(row) !== 'city'" class="text-xs text-muted">{{ text('citiesCount', { count: row.cities_count }) }}</span>
                        <UiBadge size="sm" :variant="row.is_active ? 'success' : 'neutral'">{{ text(row.is_active ? 'active' : 'inactive') }}</UiBadge>
                        <UiIconButton v-if="props.kind !== 'search' && kindOf(row) !== 'city' && row.is_active && activeParents" variant="ghost" size="sm"
                            :label="text('add', { kind: text(childKind(row) === 'regions' ? 'region' : 'city') })"
                            @click="emit('add', childKind(row), trailFor(row))">
                            <UiIcon name="add" />
                        </UiIconButton>
                        <UiIconButton variant="ghost" size="sm" :label="text('edit', { name: geographicName(row) })"
                            @click="emit('edit', kindOf(row), row, trailFor(row))">
                            <UiIcon name="edit" />
                        </UiIconButton>
                    </div>
                </div>
                <p v-if="props.kind === 'search' && (row.country || row.region)" class="ps-3 text-xs text-muted">
                    <template v-for="(ancestor, index) in [row.country, row.region].filter(Boolean)" :key="index">
                        <UiIcon v-if="index" name="chevron-right" />
                        <UiCountryFlag v-if="ancestor === row.country" :code="ancestor.code" />
                        {{ geographicName(ancestor) }}
                    </template>
                </p>
                <div v-if="hasBranches(row) && opened.has(row.id)" :id="`${id}-${row.id}`"
                    class="ms-3 mt-2 border-s border-subtle ps-2 sm:ms-5 sm:ps-4">
                    <GeographyBranch :kind="childKind(row)" :trail="trailFor(row)" :revision="revision"
                        @inspect="emit('inspect', $event)" @edit="(...args) => emit('edit', ...args)"
                        @add="(...args) => emit('add', ...args)" />
                </div>
            </li>
        </ul>
        <UiPagination v-if="!selectedKey" :page="page" :last-page="lastPage" :loading="loading" :label="text('pagination')"
            :previous-label="text('previous')" :next-label="text('next')"
            :page-label="(number) => text('page', { page: number })" @update:page="showPage" />
    </div>
</template>

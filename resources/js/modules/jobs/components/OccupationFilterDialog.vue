<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, useId, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import InputSelections from '@/components/forms/InputSelections.vue';
import type { IconName } from '@/components/icons/registry';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { useLanguageStore } from '@/stores/language';
import type { PublicReferenceEntry as Entry } from '@/types/openapi.generated';
import type { SearchSelection } from '../utils/searchFilters';

type Selection = { category_ids: string[]; subcategory_ids: string[] };
type Kind = 'categories' | 'subcategories';
const props = defineProps<{ filters: SearchSelection }>();
const emit = defineEmits<{ apply: [selection: Selection]; close: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const id = useId();
const limit = 20;
const kinds = ['categories', 'subcategories'] as const;
const headings = { categories: 'jobs.discovery.categories', subcategories: 'jobs.discovery.subcategories' };
const selected = reactive({
    categories: new Set([...(props.filters.category_ids ?? []), ...(props.filters.category_id ? [props.filters.category_id] : [])]),
    subcategories: new Set([...(props.filters.subcategory_ids ?? []), ...(props.filters.subcategory_id ? [props.filters.subcategory_id] : [])]),
});
const known = reactive({ categories: new Map<string, Entry>(), subcategories: new Map<string, Entry>() });
const query = ref('');
const term = computed(() => query.value.trim());
const retry = ref(0);
const resolving = ref(false);
const failed = ref(false);
const selectedItems = computed(() => kinds.flatMap(kind => [...selected[kind]].map(key => ({
    kind, key, value: kind + key, label: known[kind].get(key)?.name ?? key,
}))));

// A category is submitted by its native ID. Its children are queried by registry ID.
function page(kind: Kind, parent?: Entry) {
    return reactive({ kind, parent, rows: [] as Entry[], next: 1, total: 0, pending: false, error: false });
}
type Page = ReturnType<typeof page>;
const roots = ref(page('categories'));
const matches = ref(page('subcategories'));
const expanded = reactive(new Map<number, Page>());
let requests = new AbortController();
onBeforeUnmount(() => requests.abort());

function remember(kind: Kind, entries: Entry[]) {
    for (const entry of entries) known[kind].set(String(entry.id), entry);
}

async function more(list: Page) {
    if (list.pending || !list.next) return;
    list.pending = true;
    list.error = false;
    const { signal } = requests;
    try {
        const { data } = await loadReferencePage(list.kind, {
            params: {
                locale: language.current, page: list.next, per_page: 20,
                parent_id: list.parent?.registry_id, q: list.parent ? undefined : term.value || undefined,
                catalog: !list.parent && !term.value ? 1 : undefined,
            }, signal,
        });
        if (signal.aborted) return;
        remember(list.kind, data.data);
        list.rows.push(...data.data);
        list.total = data.meta.total;
        list.next = data.meta.current_page < data.meta.last_page ? data.meta.current_page + 1 : 0;
    } catch {
        if (!signal.aborted) list.error = true;
    } finally {
        list.pending = false;
    }
}

watch([term, () => language.current], ([q], _, cleanup) => {
    requests.abort();
    requests = new AbortController();
    expanded.clear();
    roots.value = page('categories');
    matches.value = page('subcategories');
    const timer = setTimeout(() => {
        void more(roots.value);
        if (q) void more(matches.value);
    }, q ? searchDebounceMs : 0);
    cleanup(() => clearTimeout(timer));
}, { immediate: true });

watch(() => language.current, () => {
    for (const kind of kinds) known[kind].clear();
});

watch([() => language.current, retry, () => [...selected.categories], () => [...selected.subcategories]], async ([locale], _, cleanup) => {
    const controller = new AbortController();
    cleanup(() => controller.abort());
    resolving.value = false;
    failed.value = false;
    await Promise.all(kinds.map(async kind => {
        const ids = [...selected[kind]].filter(key => !known[kind].has(key));
        if (!ids.length) return;
        resolving.value = true;
        try {
            const { data } = await loadReferencePage(kind, {
                params: { ids, per_page: limit, locale }, signal: controller.signal,
            });
            if (!controller.signal.aborted) remember(kind, data.data);
        } catch {
            if (!controller.signal.aborted) failed.value = true;
        }
    }));
    if (!controller.signal.aborted) resolving.value = false;
}, { immediate: true });

function toggleBranch(root: Entry) {
    if (expanded.delete(root.id)) return;
    const children = page('subcategories', root);
    expanded.set(root.id, children);
    void more(children);
}

const lists = computed(() => (term.value ? [roots.value, matches.value] : [roots.value]).map(list => ({
    list, rows: list.rows.map(entry => ({ entry, children: list.kind === 'categories' ? expanded.get(entry.id) : undefined })),
})));
const checked = (kind: Kind, entry: Entry) => selected[kind].has(String(entry.id));
const parentOf = (key: string) => known.subcategories.get(key)?.category_id;
const parents = computed(() => new Set([...selected.subcategories].map(parentOf).filter(Boolean).map(String)));

function disabled(kind: Kind, entry: Entry) {
    if (resolving.value || failed.value) return true;
    if (checked(kind, entry)) return false;
    if (selected[kind].size >= limit) return true;
    if (kind === 'categories') return !selected.categories.size && parents.value.size >= limit && !parents.value.has(String(entry.id));
    return selected.categories.size >= limit && !selected.categories.has(String(entry.category_id));
}

function remove(kind: Kind, key: string) {
    selected[kind].delete(key);
    if (kind === 'categories') {
        for (const child of selected.subcategories) {
            if (String(parentOf(child)) === key) selected.subcategories.delete(child);
        }
    }
}

function toggle(kind: Kind, entry: Entry) {
    if (disabled(kind, entry)) return;
    const key = String(entry.id);
    if (selected[kind].has(key)) return remove(kind, key);
    selected[kind].add(key);
    // Standalone subcategory filters are valid. In a mixed selection every child needs a selected parent.
    if (selected.categories.size) for (const parent of parents.value) selected.categories.add(parent);
}

function clear() {
    for (const kind of kinds) selected[kind].clear();
    failed.value = false;
}

function apply() {
    emit('apply', { category_ids: [...selected.categories], subcategory_ids: [...selected.subcategories] });
}

const icon = (entry: Entry, parent?: Entry) => (entry.icon || parent?.icon || 'category') as IconName;
const moreLabel = (list: Page) => t('components.selection.more', undefined, { count: Math.min(20, list.total - list.rows.length) });
</script>

<template>
    <UiModal open size="lg" :title="t('jobs.discovery.categories')" @close="emit('close')">
        <div class="occupation-filter" data-test="occupation-filter-dialog">
            <FormSearchInput v-model="query" icon="search" maxlength="100" data-autofocus autocomplete="off"
                :aria-label="t('common.ui.search')" :placeholder="t('common.ui.search')" />
            <div class="flex items-center gap-2 text-sm text-secondary">
                <div class="flex min-w-0 flex-wrap gap-x-4 gap-y-1" role="status">
                    <span v-for="kind in kinds" :key="kind" class="min-w-0 wrap-anywhere">
                        {{ t(headings[kind]) }} <strong class="tabular-nums">{{ selected[kind].size }}/{{ limit }}</strong>
                    </span>
                </div>
                <UiIconButton :label="t('components.selection.clearAll')" variant="ghost" size="sm" class="ms-auto" icon="reset"
                    :disabled="!selectedItems.length" @click="clear" />
            </div>
            <div class="occupation-filter-results">
                <UiButton v-if="failed" icon="refresh" variant="secondary" @click="retry++">{{ t('common.retry') }}</UiButton>
                <InputSelections v-if="!resolving" :items="selectedItems" @remove="remove($event.kind, $event.key)" />
                <section v-for="{ list, rows } in lists" :key="list.kind" :aria-label="t(headings[list.kind])" class="grid min-w-0 gap-2">
                    <UiHeading as="h3" size="sm" v-if="term" class="text-sm font-semibold text-secondary">{{ t(headings[list.kind]) }}</UiHeading>
                    <ul v-if="list.rows.length" class="divide-y divide-subtle">
                        <li v-for="{ entry, children } in rows" :key="entry.id">
                            <div class="occupation-choice" :data-selected="checked(list.kind, entry)" :data-occupation-kind="list.kind">
                                <FormCheckbox :model-value="checked(list.kind, entry)" :data-occupation-id="entry.id" :disabled="disabled(list.kind, entry)"
                                    :icon="icon(entry)" :label="entry.name" @update:model-value="toggle(list.kind, entry)" />
                                <UiIconButton v-if="list.kind === 'categories' && entry.registry_id" variant="ghost"
                                    :label="t('jobs.discovery.subcategories') + ' · ' + entry.name" :aria-expanded="Boolean(children)"
                                    :aria-controls="children ? id + '-' + entry.id : undefined"
                                    :icon="children ? 'collapse' : 'expand'" @click="toggleBranch(entry)" />
                            </div>
                            <div v-if="children"
                                :id="id + '-' + entry.id" class="occupation-children">
                                <ul :aria-label="entry.name">
                                    <li v-for="child in children.rows" :key="child.id" data-occupation-kind="subcategories"
                                        class="occupation-choice" :data-selected="checked('subcategories', child)">
                                        <FormCheckbox :model-value="checked('subcategories', child)" :data-occupation-id="child.id"
                                            :disabled="disabled('subcategories', child)" :icon="icon(child, entry)" :label="child.name"
                                            @update:model-value="toggle('subcategories', child)" />
                                    </li>
                                </ul>
                                <p v-if="children.pending || !children.rows.length && !children.error" role="status" class="text-sm text-secondary">
                                    {{ t(children.pending ? 'common.ui.loading' : 'components.ui.no-matching-options') }}
                                </p>
                                <UiButton v-else-if="children.next" :icon="children.error ? 'refresh' : 'expand'" variant="ghost"
                                    @click="more(children)">{{ children.error ? t('common.retry') : moreLabel(children) }}</UiButton>
                            </div>
                        </li>
                    </ul>
                    <p v-if="list.pending || !list.rows.length && !list.error" role="status" class="text-sm text-secondary">
                        {{ t(list.next ? 'common.ui.loading' : 'components.ui.no-matching-options') }}
                    </p>
                    <UiButton v-else-if="list.next" :icon="list.error ? 'refresh' : 'expand'" variant="secondary"
                        @click="more(list)">{{ list.error ? t('common.retry') : moreLabel(list) }}</UiButton>
                </section>
            </div>
        </div>
        <template #footer>
            <div class="flex w-full min-w-0 justify-end gap-2">
                <UiButton icon="close" variant="secondary" data-test="occupation-filter-cancel" @click="emit('close')">
                    <span class="sr-only sm:not-sr-only">{{ t('editor.cancel') }}</span>
                </UiButton>
                <UiButton icon="confirm" data-test="occupation-filter-apply" :disabled="failed || resolving || kinds.some(kind => selected[kind].size > limit)"
                    @click="apply">{{ t('common.ui.apply-filters') }}</UiButton>
            </div>
        </template>
    </UiModal>
</template>

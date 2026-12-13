<script setup lang="ts">
import { computed, onBeforeUnmount, provide, reactive, ref, useId, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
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
import UiHeading from '@/components/ui/UiHeading.vue';
import { useOccupationTree } from './useOccupationTree';
import { formFieldKey } from './formContext';
import { liveFormKey } from './liveValidation';
import { entryKey, levels, useOccupationLabels, type Level as Kind, type OccupationKeys, type OccupationProps, type OccupationSelection } from './occupationSelection';

const props = defineProps<{ initial: OccupationKeys; config: OccupationProps; filter?: boolean }>();
const emit = defineEmits<{ apply: [selection: OccupationSelection]; close: [] }>();
// Teleport preserves Vue's injection chain. The search and checkboxes have their own IDs.
provide(formFieldKey, null);
provide(liveFormKey, null);
const config = props.config;
const language = useLanguageStore();
const { text: t } = language;
const id = useId();
const limit = config.multiple ? config.limit ?? 20 : 1;
const kinds = config.categoryOnly ? ['categories'] as const : levels;
const headings = { categories: 'jobs.discovery.categories', subcategories: 'jobs.discovery.subcategories' };
const selected = reactive({
    categories: new Set(props.initial.categories),
    subcategories: new Set(props.initial.subcategories),
});
const values = () => ({ categories: [...selected.categories], subcategories: [...selected.subcategories] });
const jobSearch = props.filter && config.multiple && !config.categoryOnly && !config.registry;
const { parentOf, known, remember, result, label, retry, resolving, failed } = useOccupationLabels(config, values);
type Row = { id: string | number; key: string; name: string; registry_id?: number | null; icon?: string | null };
function row(kind: Kind, entry: Entry): Row {
    const key = entryKey(config, kind, entry);
    return { ...entry, key, name: label(kind, key) };
}
const query = ref('');
const term = computed(() => query.value.trim());
const selectedItems = computed(() => kinds.flatMap(kind => [...selected[kind]].map(key => ({
    kind, key, value: kind + key, label: label(kind, key),
}))));

// A category is submitted by its native ID. Its children are queried by registry ID.
function page(kind: Kind, parent?: number) {
    return reactive({ kind, parent, rows: [] as Row[], next: 1, total: 0, pending: false, error: false });
}
type Page = ReturnType<typeof page>;
const roots = ref(page('categories'));
const matches = ref(page('subcategories'));
const expanded = reactive(new Map<Row['id'], Page>());
let requests = new AbortController();
let branches = new AbortController();
const branchPages = new Map<number, Page>();
const loading = new WeakMap<Page, Promise<void>>();

function branch(registryId: number) {
    const list = branchPages.get(registryId) ?? page('subcategories', registryId);
    branchPages.set(registryId, list);
    return list;
}

const tree = useOccupationTree(selected, parentOf, async (child, all) => {
    const parent = parentOf(child);
    const registry = known.subcategories.get(child)?.parent_id ?? known.categories.get(parent ?? '')?.registry_id;
    if (!registry || !parent) throw new Error();
    const list = branch(registry);
    const { signal } = branches;
    while (list.next && (all || !list.rows.length)) {
        await more(list);
        if (signal.aborted || list.error) throw new Error();
    }
    const keys = list.rows.map(entry => entry.key);
    if (!list.total || keys.some(id => parentOf(id) !== parent) || new Set(keys).size !== keys.length
        || (!list.next && (keys.length !== list.total || !keys.includes(child)))) {
        Object.assign(list, { next: 1, total: 0, rows: [], error: true });
        throw new Error();
    }
    return { keys, total: list.total };
});
const { pending: changingBranch, retry: retryBranch } = tree;
const unresolved = computed(() => jobSearch && [...selected.subcategories].some(id => !parentOf(id)));

function resetBranches() {
    tree.reset();
    branches.abort();
    branchPages.clear();
}

onBeforeUnmount(() => {
    requests.abort();
    resetBranches();
});

watch(() => language.current, () => {
    resetBranches();
    branches = new AbortController();
});

watch([resolving, failed, unresolved], () => {
    if (jobSearch && !resolving.value && !failed.value && !unresolved.value && selected.subcategories.size) {
        void tree.reconcile();
    }
}, { immediate: true });

function more(list: Page) {
    const existing = loading.get(list);
    if (existing) return existing;
    const pending = loadPage(list).finally(() => loading.delete(list));
    loading.set(list, pending);
    return pending;
}

async function loadPage(list: Page) {
    if (list.pending || !list.next) return;
    list.pending = true;
    list.error = false;
    const { signal } = jobSearch && list.parent ? branches : requests;
    try {
        if (config.options) {
            const search = term.value.toLocaleLowerCase(language.current);
            list.rows = config.options.filter(item => item.label.toLocaleLowerCase(language.current).includes(search))
                .map(item => ({ name: label(list.kind, String(item.value)), id: item.value, key: String(item.value) }));
            list.next = 0;
            return;
        }
        const { data } = await loadReferencePage(list.kind, {
            params: {
                locale: language.current, page: list.next, per_page: 20,
                parent_id: list.parent, q: list.parent ? undefined : term.value || undefined,
                catalog: !config.registry && !list.parent && !term.value ? 1 : undefined,
            }, signal,
        });
        if (signal.aborted) return;
        if (jobSearch && list.parent && data.meta && (data.meta.current_page !== list.next
            || (list.next > 1 && data.meta.total !== list.total)
            || (data.meta.current_page < data.meta.last_page && !data.data.length))) {
            Object.assign(list, { next: 1, total: 0, rows: [] });
            throw new Error();
        }
        remember(list.kind, data.data);
        list.rows.push(...data.data.filter(entry => !config.registry || entry.registry_id).map(entry => row(list.kind, entry)));
        list.total = data.meta?.total ?? list.rows.length;
        list.next = data.meta && data.meta.current_page < data.meta.last_page ? data.meta.current_page + 1 : 0;
    } catch {
        if (!signal.aborted) list.error = true;
    } finally {
        list.pending = false;
    }
}

watch([term, () => language.current, () => config.options], ([q], _, cleanup) => {
    requests.abort();
    requests = new AbortController();
    expanded.clear();
    roots.value = page('categories');
    matches.value = page('subcategories');
    roots.value.pending = true;
    matches.value.pending = true;
    const timer = setTimeout(() => {
        roots.value.pending = matches.value.pending = false;
        void more(roots.value);
        if (q && !config.categoryOnly) void more(matches.value);
    }, q ? searchDebounceMs : 0);
    cleanup(() => clearTimeout(timer));
}, { immediate: true });

function toggleBranch(root: Row) {
    if (expanded.delete(root.id) || !root.registry_id) return;
    const children = jobSearch ? branch(root.registry_id) : page('subcategories', root.registry_id);
    expanded.set(root.id, children);
    if (!children.rows.length) void more(children);
}

const lists = computed(() => (term.value && !config.categoryOnly ? [roots.value, matches.value] : [roots.value]).map(list => ({
    list, rows: list.rows.map(entry => ({ entry, children: list.kind === 'categories' ? expanded.get(entry.id) : undefined })),
})));
const checked = (kind: Kind, entry: Row) => jobSearch ? tree.checked(kind, entry.key) : selected[kind].has(entry.key);
const parents = computed(() => new Set([...selected.subcategories].map(parentOf).filter((key): key is string => key !== undefined)));
const total = computed(() => selected.categories.size + selected.subcategories.size);

function disabled(kind: Kind, entry: Row) {
    if (resolving.value || failed.value || changingBranch.value || unresolved.value) return true;
    if (jobSearch) return kind === 'subcategories' && !parentOf(entry.key);
    if (checked(kind, entry)) return false;
    if (config.registry && entry.registry_id === config.excludeRegistryId) return true;
    if (!config.multiple) return false;
    if (config.registry) return total.value >= limit;
    if (selected[kind].size >= limit) return true;
    if (kind === 'categories') return !selected.categories.size && parents.value.size >= limit && !parents.value.has(entry.key);
    return selected.categories.size >= limit && !selected.categories.has(parentOf(entry.key) ?? '');
}

function remove(kind: Kind, key: string) {
    if (jobSearch) return tree.remove(kind, key);
    selected[kind].delete(key);
    if (!config.registry && kind === 'categories') {
        for (const child of selected.subcategories) {
            if (parentOf(child) === key) selected.subcategories.delete(child);
        }
    }
}

function toggle(kind: Kind, entry: Row) {
    if (disabled(kind, entry)) return;
    if (jobSearch) return tree.toggle(kind, entry.key);
    if (checked(kind, entry)) return remove(kind, entry.key);
    if (!config.multiple) clear();
    selected[kind].add(entry.key);
    // A single record has one path. Filters may select a subcategory on its own.
    if (!config.registry && (!config.multiple || selected.categories.size)) {
        for (const parent of parents.value) selected.categories.add(parent);
    }
}

function clear() {
    tree.reset();
    for (const kind of kinds) selected[kind].clear();
    failed.value = false;
}

const invalid = computed(() => failed.value || resolving.value || changingBranch.value || !!retryBranch.value || unresolved.value
    || (!jobSearch && (config.registry ? total.value > limit : kinds.some(kind => selected[kind].size > limit))));
function apply() {
    if (!invalid.value) emit('apply', result(values()));
}

const icon = (entry: Row, parent?: Row) => (entry.icon || parent?.icon || 'category') as IconName;
const moreLabel = (list: Page) => t('components.selection.more', undefined, { count: Math.min(20, list.total - list.rows.length) });
</script>

<template>
    <UiModal open size="lg" :title="jobSearch ? t('jobs.search.categoryPicker') : t('jobs.discovery.categories')" @close="emit('close')">
        <div class="occupation-filter" data-test="occupation-filter-dialog">
            <p v-if="jobSearch" :id="id + '-help'" class="text-sm text-secondary wrap-anywhere">{{ t('jobs.search.categoryPickerHint') }}</p>
            <FormSearchInput v-model="query" :aria-describedby="jobSearch ? id + '-help' : undefined" icon="search" maxlength="100" data-autofocus autocomplete="off"
                :aria-label="t('common.ui.search')" :placeholder="t('common.ui.search')" />
            <div class="flex items-center gap-2 text-sm text-secondary">
                <div class="flex min-w-0 flex-wrap gap-x-4 gap-y-1" role="status">
                    <span v-for="kind in kinds" :key="kind" class="min-w-0 wrap-anywhere">
                        {{ t(headings[kind]) }} <strong class="tabular-nums">{{ selected[kind].size }}<template v-if="!jobSearch && (!config.registry || !config.multiple)">/{{ limit }}</template></strong>
                    </span>
                    <strong v-if="config.registry && config.multiple" class="tabular-nums">{{ total }}/{{ limit }}</strong>
                </div>
                <UiIconButton :label="t('components.selection.clearAll')" variant="ghost" size="sm" class="ms-auto" icon="reset" data-test="occupation-filter-clear"
                    :disabled="!selectedItems.length" @click="clear" />
            </div>
            <div class="occupation-filter-results">
                <p v-if="retryBranch || (!resolving && (failed || unresolved))" role="alert">{{ t('common.reference.unavailable') }}</p>
                <UiButton v-if="retryBranch" icon="refresh" variant="secondary" @click="retryBranch()">{{ t('common.retry') }}</UiButton>
                <UiButton v-else-if="failed || (!resolving && unresolved)" icon="refresh" variant="secondary" @click="retry++">{{ t('common.retry') }}</UiButton>
                <InputSelections v-if="!resolving" :items="selectedItems" :locked="changingBranch" @remove="remove($event.kind, $event.key)" />
                <section v-for="{ list, rows } in lists" :key="list.kind" :aria-label="t(headings[list.kind])" class="grid min-w-0 gap-2">
                    <UiHeading as="h3" size="sm" v-if="term" class="text-sm font-semibold text-secondary">{{ t(headings[list.kind]) }}</UiHeading>
                    <ul v-if="list.rows.length" class="divide-y divide-subtle">
                        <li v-for="{ entry, children } in rows" :key="entry.id">
                            <div class="occupation-choice" :data-selected="checked(list.kind, entry)" :data-occupation-kind="list.kind">
                                <FormCheckbox :model-value="checked(list.kind, entry)" :data-occupation-id="entry.id" :disabled="disabled(list.kind, entry)"
                                    :indeterminate="jobSearch && list.kind === 'categories' && tree.mixed(entry.key)"
                                    :icon="icon(entry)" :label="entry.name" @update:model-value="toggle(list.kind, entry)" />
                                <UiIconButton v-if="!config.categoryOnly && list.kind === 'categories' && entry.registry_id" variant="ghost"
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
                                <div v-if="children.pending" role="status" class="grid gap-3 p-3">
                                    <span class="sr-only">{{ t('common.ui.loading') }}</span>
                                    <UiSkeleton width="70%" /><UiSkeleton width="45%" />
                                </div>
                                <p v-else-if="!children.rows.length && !children.error" role="status" class="text-sm text-secondary">
                                    {{ t('components.ui.no-matching-options') }}
                                </p>
                                <UiButton v-else-if="children.next" :icon="children.error ? 'refresh' : 'expand'" variant="ghost"
                                    @click="more(children)">{{ children.error ? t('common.retry') : moreLabel(children) }}</UiButton>
                            </div>
                        </li>
                    </ul>
                    <div v-if="list.pending" role="status" class="grid gap-3 p-3">
                        <span class="sr-only">{{ t('common.ui.loading') }}</span>
                        <UiSkeleton width="70%" /><UiSkeleton width="45%" />
                    </div>
                    <p v-else-if="!list.rows.length && !list.error" role="status" class="text-sm text-secondary">
                        {{ t('components.ui.no-matching-options') }}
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
                <UiButton icon="confirm" data-test="occupation-filter-apply" :disabled="invalid" :loading="changingBranch"
                    @click="apply">{{ filter ? t('common.ui.apply-filters') : t('candidate.search.select') }}</UiButton>
            </div>
        </template>
    </UiModal>
</template>

<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import type { PublicReferenceEntry } from '@/types/openapi.generated';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { useLanguageStore } from '@/stores/language';
import FormCombobox from './FormCombobox.vue';
import FormMultiSelect from './FormMultiSelect.vue';
import { fieldIcon } from './fieldIcons';
import { professionCategories, professionLabel } from './professionCategories';
import { useOptionSearch } from './useOptionSearch';

defineOptions({ inheritAttrs: false });
const props = defineProps<{
    kind: string;
    parentId?: number | null;
    valueKey?: 'id' | 'code';
    multiple?: boolean;
    preserveLegacy?: boolean;
    exclude?: string[];
}>();
const model = defineModel<string | number | string[] | null>();
const emit = defineEmits<{
    label: [value?: string];
    labels: [values: Record<string, string>];
    selection: [entry?: PublicReferenceEntry];
    resolved: [entry?: PublicReferenceEntry];
}>();
type Choice = {
    value: string; label: string; entry?: PublicReferenceEntry; key?: string; description?: string; ariaLabel?: string;
    sectionTitle?: string; sectionId?: string;
};
const language = useLanguageStore();
const query = ref('');
const opened = ref(false);
const labelFailed = ref(false);
const labelRetry = ref(0);
const scope = computed(() => ({
    locale: language.current, kind: props.kind, key: props.valueKey ?? 'id', multiple: props.multiple,
    // Positions are resolved within their profession. Other stored IDs can be resolved before the parent loads.
    parent: props.kind === 'positions' ? props.parentId : undefined,
}));
const { rows, loading, failed, hasMore, loadMore, retry } = useOptionSearch<Choice>(
    [opened, query, scope, () => props.parentId],
    () => {
        if (!opened.value) return;
        const term = query.value || undefined;
        return {
            delay: query.value ? searchDebounceMs : 0,
            fetch: (signal, page) => fetchPage(signal, undefined, term, page),
        };
    },
);
const catalog = computed(() => ['categories', 'subcategories', 'professions'].includes(props.kind));
const icon = computed(() => fieldIcon(props.kind, 'search'));
const choices = computed(() => {
    const excluded = new Set(props.exclude);
    const seen = new Set<string>();
    const available = rows.value.filter(({ key, value }) => {
        if (excluded.has(key ?? value) || seen.has(value)) return false;
        seen.add(value);
        return true;
    });
    if (props.kind !== 'professions') return available;

    const entries = available.map(option => {
        const path = option.entry?.paths?.find(item => item.category_id === option.entry?.category_id) ?? option.entry?.paths?.[0];
        return { option, name: option.label, categoryId: path?.category_id.toString(), categoryName: path?.category_name };
    });
    return professionCategories(entries, language.current, language.text('components.professions.other'))
        .flatMap(group => group.items.map(({ option, name }) => ({
            ...option, label: name, sectionId: group.id, sectionTitle: group.name,
        })));
});
// The list closes before the parent applies v-model. Keep the chosen rows for that update only.
let pendingChoices: Choice[] = [];
function applySelection(value: string | string[], choices: Choice[]) {
    pendingChoices = choices;
    model.value = value;
    nextTick(() => { pendingChoices = []; });
}
const many = computed({
    get: () => Array.isArray(model.value) ? [...new Set(model.value.map(String))] : [],
    set: (value: string[]) => applySelection(value, rows.value),
});
// Skip pages fully covered by selected or excluded values, even when there is no scrollbar.
watch([loading, choices, many], () => {
    if (!opened.value || loading.value || failed.value || !hasMore.value) return;
    const chosen = new Set(many.value);
    if (!choices.value.some(({ value }) => !chosen.has(value))) loadMore();
});
const single = computed(() => typeof model.value === 'number' ? String(model.value)
    : typeof model.value === 'string' && model.value ? model.value : undefined);

function updateSingle(value: unknown) {
    if (value == null) {
        model.value = '';
        return;
    }
    // A branch key identifies an option in the list, but only its canonical ID or code belongs in the form.
    const choice = choices.value.find(item => item.value === value);
    if (!choice) return;
    const key = choice.key ?? choice.value;
    applySelection(key, [{ ...choice, value: key }]);
}

type Page = { items: Choice[]; last: number };

function options(entry: PublicReferenceEntry, key: 'id' | 'code'): Choice[] {
    const value = String(entry[key]);
    const label = props.kind === 'professions' ? professionLabel(entry.name, language.current) : entry.name;
    if (props.multiple || !entry.paths?.length) return [{ value, label, entry }];
    return entry.paths.map((path, index) => {
        const description = [path.category_name, path.subcategory_name].filter(Boolean).join(' / ');
        return {
            value: index ? value + ':' + path.category_id + ':' + (path.subcategory_id ?? '') : value,
            key: value, label, description,
            ariaLabel: entry.paths!.length === 1 ? label : description + ' / ' + label,
            entry: { ...entry, category_id: path.category_id, category_key: path.category_key,
                subcategory_id: path.subcategory_id ?? undefined, subcategory_code: path.subcategory_code ?? undefined },
        };
    });
}

async function fetchPage(signal: AbortSignal, keys?: string[], term?: string, page = 1): Promise<Page> {
    if (props.kind === 'companies') {
        const { listPublicCompanies } = await import('@/modules/companies/api');
        if (signal.aborted) return { items: [], last: 1 };
        const result = await listPublicCompanies({ params: { q: term, id: keys?.[0], page }, signal });
        return { items: result.data.data.map((row) => ({ value: String(row.id), label: row.name })), last: result.data.meta.last_page };
    }
    const key = scope.value.key;
    const result = await loadReferencePage(props.kind, {
        params: {
            [key === 'code' ? 'codes' : 'ids']: keys, q: term, page,
            parent_id: keys && props.kind !== 'positions' ? undefined : props.parentId,
            include_paths: props.kind === 'professions' ? 1 : undefined,
            per_page: keys ? keys.length : props.kind === 'categories' ? 50 : 15, locale: language.current,
            catalog: catalog.value && !keys && !term && !props.parentId ? 1 : undefined,
            include_narrower: props.kind === 'positions' && props.parentId ? 1 : undefined,
        },
        signal,
    });
    return { items: result.data.data.flatMap((entry) => options(entry, key)), last: result.data.meta.last_page };
}

function stableKeys(previous: string[] | undefined, values: string[]) {
    return previous?.length === values.length && values.every((key, index) => previous[index] === key) ? previous : values;
}

const keys = computed<string[]>(previous => stableKeys(previous, single.value ? [single.value] : many.value));
// A successful lookup may omit a retired ID. Keep that result distinct from a request still to be made.
const resolved = shallowRef(new Map<string, Choice | undefined>());
const batch = computed<string[]>(previous => {
    const limit = scope.value.kind === 'companies' ? 1 : 20;
    return stableKeys(previous, keys.value.filter(key => !resolved.value.has(key)).slice(0, limit));
});
const labelsLoading = computed(() => batch.value.length > 0 && !labelFailed.value);
const selected = computed(() => keys.value.map(value => resolved.value.get(value) ?? {
    value, label: language.text(labelsLoading.value && !resolved.value.has(value) ? 'common.ui.loading' : 'common.reference.unavailable'),
}));
const multipleOptions = computed(() => {
    const chosen = new Set(many.value);
    return [...selected.value, ...choices.value.filter(({ value }) => !chosen.has(value))];
});

watch([keys, scope, rows], ([values, current, items], previous) => {
    const wanted = new Set(values);
    const known = new Map<string, Choice | undefined>();
    if (previous?.[1] === current) {
        // A later search page can restore a missing label without another request by ID.
        if (previous[0] === values && !items.some(item => wanted.has(item.value) && !resolved.value.get(item.value))) return;
        for (const value of values) {
            if (resolved.value.has(value)) known.set(value, resolved.value.get(value));
        }
        for (const item of [...items, ...pendingChoices]) {
            if (wanted.has(item.value)) known.set(item.value, item);
        }
    }
    resolved.value = known;
}, { immediate: true });

// Only a change to the unresolved batch or its context should supersede an in-flight lookup.
watch([batch, scope, labelRetry], async ([values], _, onCleanup) => {
    labelFailed.value = false;
    if (!values.length) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const result = await fetchPage(controller.signal, values);
        if (controller.signal.aborted) return;
        const matches = new Map(result.items.map(item => [item.value, item]));
        const known = new Map(resolved.value);
        for (const value of values) known.set(value, matches.get(value));
        resolved.value = known;
    } catch {
        if (!controller.signal.aborted) labelFailed.value = true;
    }
}, { immediate: true });

watch(selected, items => {
    if (batch.value.length) return;
    emit('label', items[0]?.label);
    if (props.multiple) emit('labels', Object.fromEntries(items.map(({ value, label }) => [value, label])));
    emit('resolved', resolved.value.get(keys.value[0])?.entry);
}, { immediate: true });

const search = computed(() => ({
    icon: icon.value, filter: false, 'aria-autocomplete': 'list',
    optionsLoading: opened.value ? loading.value : labelsLoading.value,
    optionsFailed: opened.value ? failed.value : labelFailed.value,
    hasMore: hasMore.value, onMore: loadMore,
    maxlength: props.multiple ? 100 : Math.max(100, selected.value[0]?.label.length ?? 0),
    placeholder: language.text('common.fields.search'),
    onRetry: () => {
        if (opened.value) retry();
        else if (labelFailed.value) labelRetry.value++;
    },
    onOpen: () => { opened.value = true; },
    onClose: () => { opened.value = false; query.value = ''; },
    onSearch: (term: string) => { query.value = Array.from(term.trim()).slice(0, 100).join(''); },
}));
</script>

<template>
    <FormMultiSelect v-if="multiple" v-model="many" v-bind="{ ...$attrs, ...search }" :options="multipleOptions">
        <template #option="{ option }"><bdi class="wrap-anywhere">{{ option.label }}</bdi></template>
    </FormMultiSelect>
    <FormCombobox v-else :model-value="single" v-bind="{ ...$attrs, ...search }" :options="choices" :selected-label="selected[0]?.label"
        clearable @update:model-value="updateSingle" @select="emit('selection', $event.entry)" @clear="emit('selection', undefined)">
        <template #option="{ option }">
            <span class="wrap-anywhere"><bdi>{{ option.label }}</bdi>
                <bdi v-if="option.description" class="block text-xs text-secondary">{{ option.description }}</bdi>
            </span>
        </template>
    </FormCombobox>
</template>

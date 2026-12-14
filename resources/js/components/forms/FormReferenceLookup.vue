<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import type { PublicReferenceEntry } from '@/types/openapi.generated';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { useLanguageStore } from '@/stores/language';
import FormCombobox from './FormCombobox.vue';
import FormMultiSelect from './FormMultiSelect.vue';
import InputActionButton from './lazyInputActionButton';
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
const retry = ref(0);
const { rows, loading, failed, loadMore } = useOptionSearch<Choice>(
    [opened, query, () => language.current, () => props.parentId, () => props.kind, retry],
    () => {
        if (!opened.value) return;
        const term = Array.from(query.value.trim()).slice(0, 100).join('') || undefined;
        return {
            delay: query.value ? searchDebounceMs : 0,
            fetch: (signal, page) => fetchPage(signal, undefined, term, page),
        };
    },
);
const selected = shallowRef<Choice[]>([]);
const catalog = computed(() => ['categories', 'subcategories', 'professions'].includes(props.kind));
const icon = computed(() => fieldIcon(props.kind, 'search'));
const choices = computed(() => {
    const excluded = new Set(props.exclude);
    const available = rows.value.filter(({ value }) => !excluded.has(value));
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
const multipleOptions = computed(() => {
    const chosen = new Set(selected.value.map(({ value }) => value));
    return [...selected.value, ...choices.value.filter(({ value }) => !chosen.has(value))];
});
// The combobox closes before it emits select. Keep its choices until the parent applies v-model.
let pendingChoices: Choice[] = [];
function applySelection(value: string | string[], choices: Choice[]) {
    pendingChoices = choices;
    model.value = value;
    nextTick(() => { pendingChoices = []; });
}
const many = computed({
    get: () => Array.isArray(model.value) ? model.value : [],
    set: (value: string[]) => applySelection(value, rows.value),
});
// Skip pages fully covered by selected or excluded values, even when there is no scrollbar.
watch([loading, choices, many], () => {
    if (!opened.value || loading.value || failed.value) return;
    if (!choices.value.some(({ value }) => !props.multiple || !many.value.includes(value))) loadMore();
});
const single = computed(() => typeof model.value === 'number' ? String(model.value)
    : typeof model.value === 'string' && model.value ? model.value : undefined);

function selectChoice(choice: Choice) {
    const value = choice.key ?? choice.value;
    applySelection(value, [{ ...choice, value }]);
    emit('selection', choice.entry);
}

function clearChoice() {
    model.value = '';
    emit('selection', undefined);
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
        const result = await listPublicCompanies({ params: { q: term, id: keys?.[0], page }, signal });
        return { items: result.data.data.map((row) => ({ value: String(row.id), label: row.name })), last: result.data.meta.last_page };
    }
    const key = props.valueKey ?? 'id';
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

const keys = computed(() => single.value ? [single.value] : many.value);
const positionParent = computed(() => props.kind === 'positions' ? props.parentId : undefined);
watch([keys, () => language.current, () => props.kind, positionParent, retry], async ([values, locale, kind], previous, onCleanup) => {
    labelFailed.value = false;
    const sameSet = previous?.[2] === kind && previous?.[3] === positionParent.value;
    const retained = new Map((sameSet ? selected.value : []).map((item) => [item.value, item]));
    const known = new Map<string, Choice>();
    function remember(items: Choice[]) {
        for (const item of items) {
            if (!known.has(item.value)) known.set(item.value, item);
        }
    }
    if (sameSet && previous?.[1] === locale && previous?.[4] === retry.value) {
        remember(pendingChoices);
        remember(selected.value);
        remember(rows.value);
    }
    const unavailable = (value: string) => ({ value, label: language.text('common.reference.unavailable') });
    selected.value = values.map((value) => retained.get(value) ?? known.get(value)
        ?? { value, label: language.text('common.ui.loading') });
    const missing = values.filter((value) => !known.has(value));
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        for (let offset = 0; offset < missing.length; offset += 20) {
            const result = await fetchPage(controller.signal, missing.slice(offset, offset + 20));
            if (controller.signal.aborted) return;
            remember(result.items);
        }
        if (controller.signal.aborted) return;
        selected.value = values.map((value) => known.get(value) ?? unavailable(value));
        emit('label', selected.value[0]?.label);
        if (props.multiple) emit('labels', Object.fromEntries(selected.value.map(({ value, label }) => [value, label])));
        emit('resolved', selected.value[0]?.entry);
    } catch {
        if (controller.signal.aborted) return;
        labelFailed.value = true;
        selected.value = values.map((value) => retained.get(value) ?? known.get(value) ?? unavailable(value));
    }
}, { immediate: true });

const search = computed(() => ({
    icon: icon.value, filter: false, optionsLoading: loading.value, maxlength: props.multiple ? 100 : Math.max(100, selected.value[0]?.label.length ?? 0), 'aria-autocomplete': 'list',
    placeholder: language.text('common.fields.search'),
    emptyMessage: language.text(failed.value ? 'common.reference.unavailable' : loading.value ? 'common.ui.loading' : 'components.ui.no-matching-options'),
    onMore: loadMore,
    onOpen: () => { opened.value = true; },
    onClose: () => { opened.value = false; query.value = ''; },
    onSearch: (term: string) => { query.value = term; },
}));
</script>

<template>
    <FormMultiSelect v-if="multiple" v-model="many" v-bind="{ ...$attrs, ...search }" :options="multipleOptions">
        <template #option="{ option }"><bdi class="wrap-anywhere">{{ option.label }}</bdi></template>
        <template #actions="{ locked }">
            <InputActionButton v-if="!loading && (labelFailed || (opened && failed))"
                action="refresh" :disabled="locked" @click="retry++" />
        </template>
    </FormMultiSelect>
    <FormCombobox v-else :model-value="single" v-bind="{ ...$attrs, ...search }" :options="choices" :selected-label="selected[0]?.label"
        clearable @select="selectChoice" @clear="clearChoice">
        <template #option="{ option }">
            <span class="wrap-anywhere"><bdi>{{ option.label }}</bdi>
                <bdi v-if="option.description" class="block text-xs text-secondary">{{ option.description }}</bdi>
            </span>
        </template>
        <template #actions="{ locked }">
            <InputActionButton v-if="!loading && (labelFailed || (opened && failed))"
                action="refresh" :disabled="locked" @click="retry++" />
        </template>
    </FormCombobox>
</template>

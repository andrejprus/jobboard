<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import type { PublicReferenceEntry } from '@/types/openapi.generated';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { useLanguageStore } from '@/stores/language';
import FormCombobox from './FormCombobox.vue';
import FormMultiSelect from './FormMultiSelect.vue';
import InputActionButton from './lazyInputActionButton';
import { fieldIcon } from './fieldIcons';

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
type Choice = { value: string; label: string; entry?: PublicReferenceEntry; key?: string; description?: string; ariaLabel?: string };
const language = useLanguageStore();
const query = ref('');
const opened = ref(false);
const loading = ref(false);
const failed = ref(false);
const labelFailed = ref(false);
const retry = ref(0);
const rows = shallowRef<Choice[]>([]);
const selected = shallowRef<Choice[]>([]);
const catalog = computed(() => ['categories', 'subcategories', 'professions'].includes(props.kind));
const icon = computed(() => fieldIcon(props.kind, 'search'));
const choices = computed(() => rows.value.filter(({ value }) => !props.exclude?.includes(value)));
const multipleOptions = computed(() => [...selected.value, ...choices.value.filter((row) => !selected.value.some((item) => item.value === row.value))]);
const many = computed({
    get: () => Array.isArray(model.value) ? model.value : [],
    set: (value: string[]) => { model.value = value; },
});
const single = computed(() => typeof model.value === 'number' ? String(model.value)
    : typeof model.value === 'string' && model.value ? model.value : undefined);

function selectChoice(choice: Choice) {
    model.value = choice.key ?? choice.value;
    emit('selection', choice.entry);
}

function clearChoice() {
    model.value = '';
    emit('selection', undefined);
}

type Page = { items: Choice[]; last: number };

function options(entry: PublicReferenceEntry, key: 'id' | 'code'): Choice[] {
    const value = String(entry[key]);
    if (props.multiple || !entry.paths?.length) return [{ value, label: entry.name, entry }];
    return entry.paths.map((path, index) => {
        const description = [path.category_name, path.subcategory_name].filter(Boolean).join(' / ');
        return {
            value: index ? value + ':' + path.category_id + ':' + (path.subcategory_id ?? '') : value,
            key: value, label: entry.name, description,
            ariaLabel: entry.paths!.length === 1 ? entry.name : description + ' / ' + entry.name,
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
            include_paths: !props.multiple && props.kind === 'professions' ? 1 : undefined,
            per_page: keys ? keys.length : props.kind === 'categories' ? 50 : 15, locale: language.current,
            catalog: catalog.value && !keys && !term && !props.parentId ? 1 : undefined,
            include_narrower: props.kind === 'positions' && props.parentId ? 1 : undefined,
        },
        signal,
    });
    return { items: result.data.data.flatMap((entry) => options(entry, key)), last: result.data.meta.last_page };
}

let loadMore: (() => Promise<void>) | undefined;

watch([opened, query, () => language.current, () => props.parentId, () => props.kind, retry], ([active, term], _, onCleanup) => {
    loadMore = undefined;
    rows.value = [];
    loading.value = Boolean(active);
    failed.value = false;
    if (!active) return;
    const controller = new AbortController();
    const normalized = Array.from(term.trim()).slice(0, 100).join('') || undefined;
    let page = 1;
    const fetchNext = async () => {
        if (controller.signal.aborted) return;
        loading.value = true;
        try {
            const result = await fetchPage(controller.signal, undefined, normalized, page);
            if (controller.signal.aborted) return;
            rows.value = [...rows.value, ...result.items];
            page++;
            loadMore = page <= result.last ? fetchNext : undefined;
        } catch {
            if (!controller.signal.aborted) failed.value = true;
        } finally {
            if (!controller.signal.aborted) loading.value = false;
        }
    };
    const timer = setTimeout(fetchNext, term ? searchDebounceMs : 0);
    onCleanup(() => { clearTimeout(timer); controller.abort(); });
});

const keys = computed(() => single.value ? [single.value] : many.value);
const positionParent = computed(() => props.kind === 'positions' ? props.parentId : undefined);
watch([keys, () => language.current, () => props.kind, positionParent, retry], async ([values, locale, kind], previous, onCleanup) => {
    labelFailed.value = false;
    const sameSet = previous?.[2] === kind && previous?.[3] === positionParent.value;
    const known = sameSet && previous?.[1] === locale && previous?.[4] === retry.value ? [...selected.value, ...rows.value] : [];
    const retained = sameSet ? selected.value : [];
    selected.value = values.map((value) => retained.find((item) => item.value === value)
        ?? known.find((item) => item.value === value)
        ?? { value, label: props.preserveLegacy ? value : language.text('common.ui.loading') });
    const missing = values.filter((value) => !known.some((row) => row.value === value));
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        for (let offset = 0; offset < missing.length; offset += 20) {
            known.push(...(await fetchPage(controller.signal, missing.slice(offset, offset + 20))).items);
        }
        if (controller.signal.aborted) return;
        selected.value = values.map((value) => known.find((row) => row.value === value)
            ?? { value, label: props.preserveLegacy ? value : language.text('common.reference.unavailable') });
        emit('label', selected.value[0]?.label);
        if (props.multiple) emit('labels', Object.fromEntries(selected.value.map(({ value, label }) => [value, label])));
        emit('resolved', selected.value[0]?.entry);
    } catch {
        if (controller.signal.aborted) return;
        labelFailed.value = true;
        selected.value = values.map((value) => retained.find((item) => item.value === value)
            ?? known.find((item) => item.value === value)
            ?? { value, label: props.preserveLegacy ? value : language.text('common.reference.unavailable') });
    }
}, { immediate: true });

const search = computed(() => ({
    icon: icon.value, filter: false, optionsLoading: loading.value, maxlength: props.multiple ? 100 : Math.max(100, selected.value[0]?.label.length ?? 0), 'aria-autocomplete': 'list',
    placeholder: language.text('common.fields.search'),
    emptyMessage: language.text(failed.value ? 'common.reference.unavailable' : loading.value ? 'common.ui.loading' : 'components.ui.no-matching-options'),
    onMore: () => { if (!loading.value && !failed.value) void loadMore?.(); },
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
            <span class="wrap-anywhere"><bdi v-if="option.entry?.lpk" class="me-2 text-secondary tabular-nums">{{ option.entry.code }}</bdi><bdi>{{ option.label }}</bdi>
                <bdi v-if="option.description" class="block text-xs text-secondary">{{ option.description }}</bdi>
            </span>
        </template>
        <template #actions="{ locked }">
            <InputActionButton v-if="!loading && (labelFailed || (opened && failed))"
                action="refresh" :disabled="locked" @click="retry++" />
        </template>
    </FormCombobox>
</template>

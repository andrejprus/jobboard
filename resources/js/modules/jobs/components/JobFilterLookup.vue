<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import { loadReferencePage } from '@/api/references';
import { listPublicCompanies } from '@/modules/companies/api';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ id: string; label: string; kind: 'companies' | 'professions' | 'subcategories'; parentId?: number | null }>();
const value = defineModel<string>({ default: '' });
const emit = defineEmits<{ label: [value: string | undefined] }>();
const language = useLanguageStore();
const query = ref('');
const opened = ref(false);
const loading = ref(false);
const failed = ref(false);
const options = shallowRef<{ value: string; label: string }[]>([]);
const optionsLocale = ref<string>();
const optionsParent = ref<number | null>();
const selectedLabel = ref<string>();
const model = computed({ get: () => value.value || undefined, set: (key) => { value.value = key ?? ''; } });
const currentOptions = computed(() => optionsLocale.value === language.current && optionsParent.value === props.parentId ? options.value : []);

async function fetchChoices(filters: { q?: string; id?: string }, signal: AbortSignal) {
    if (props.kind === 'companies') {
        return (await listPublicCompanies({ params: filters, signal })).data.data;
    }
    const { id, q } = filters;
    return (await loadReferencePage(props.kind, {
        params: { ids: id ? [id] : undefined, q, parent_id: props.parentId, per_page: 15, locale: language.current }, signal,
    })).data.data;
}

watch([opened, query, () => language.current, () => props.parentId], ([active, term, locale, parent], _, onCleanup) => {
    if (!active) {
        loading.value = false;
        return;
    }
    const controller = new AbortController();
    loading.value = true;
    failed.value = false;
    options.value = [];
    const timer = setTimeout(async () => {
        try {
            const rows = await fetchChoices({ q: term.trim() || undefined }, controller.signal);
            if (!controller.signal.aborted) {
                optionsLocale.value = locale;
                optionsParent.value = parent;
                options.value = rows.map((row) => ({ value: String(row.id), label: row.name }));
            }
        } catch {
            if (!controller.signal.aborted) failed.value = true;
        } finally {
            if (!controller.signal.aborted) loading.value = false;
        }
    }, term ? searchDebounceMs : 0);
    onCleanup(() => { clearTimeout(timer); controller.abort(); });
});

watch([value, () => language.current, () => props.parentId], async ([id], _, onCleanup) => {
    selectedLabel.value = currentOptions.value.find((item) => item.value === id)?.label;
    emit('label', selectedLabel.value);
    if (!id || selectedLabel.value) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const rows = await fetchChoices({ id }, controller.signal);
        if (!controller.signal.aborted) {
            selectedLabel.value = rows.find((row) => String(row.id) === id)?.name;
            emit('label', selectedLabel.value);
        }
    } catch {
        if (!controller.signal.aborted) failed.value = true;
    }
}, { immediate: true });
</script>

<template>
    <FormField :id="id" :label="label">
        <FormCombobox v-model="model" :options="currentOptions" :filter="false" :selected-label="selectedLabel" :aria-busy="loading || undefined"
            :placeholder="language.text('common.ui.search')" maxlength="100" clearable @open="opened = true" @close="opened = false" @search="query = $event">
            <template #empty>
                {{ language.text(failed ? 'common.reference.unavailable' : loading ? 'common.ui.loading' : 'components.ui.no-matching-options') }}
            </template>
        </FormCombobox>
    </FormField>
</template>

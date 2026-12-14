<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import { FormMultiSelect } from '@/components/forms';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { useLanguageStore } from '@/stores/language';

type Certification = { id: number; name: string };
const props = defineProps<{ suggestions: Certification[]; selected: Certification[] }>();
const model = defineModel<number[]>({ required: true });
const language = useLanguageStore();
const { text: t } = language;
const open = ref(false);
const search = ref('');
const applied = ref('');
const remembered = shallowRef<Certification[]>([]);
const source = useReferenceOptions(() => open.value ? 'certifications' : null, {
    locale: () => language.current, query: applied,
});
const searching = computed(() => search.value !== applied.value || source.loading.value);
const options = computed(() => {
    const lookup = searching.value ? [] : source.options.value.map(({ id, label }) => ({ id, name: label }));
    const visible = [...(!search.value ? props.suggestions : []), ...lookup];
    const available = new Set([...model.value, ...visible.map(({ id }) => id)]);
    const entries = [...visible, ...remembered.value, ...props.selected];
    return Array.from(new Map(entries.map(({ id, name }) => [id, { value: id, label: name }])).values())
        .filter(({ value }) => available.has(value));
});

watch(search, (text, _, onCleanup) => {
    if (!text) {
        applied.value = '';
        return;
    }
    const timer = setTimeout(() => { applied.value = text; }, searchDebounceMs);
    onCleanup(() => clearTimeout(timer));
});
watch(() => language.current, () => { remembered.value = []; });

function update(selection: unknown[]) {
    const values = selection.filter((value): value is number => typeof value === 'number');
    const chosen = new Set(values);
    remembered.value = options.value.filter(({ value }) => chosen.has(value))
        .map(({ value, label }) => ({ id: value, name: label }));
    model.value = values;
}

function close() {
    open.value = false;
    search.value = '';
}
</script>

<template>
    <FormMultiSelect icon="certificate" :model-value="model" :options="options" :filter="false" :options-loading="searching" :placeholder="t('common.fields.search')"
        maxlength="100" aria-autocomplete="list" @open="open = true" @close="close" @search="search = $event.trim()" @update:model-value="update">
        <template #option="{ option }">{{ option.label }}</template>
    </FormMultiSelect>
    <p v-if="source.error.value && !searching" class="text-sm text-secondary" role="status">{{ t('common.reference.unavailable') }}</p>
</template>

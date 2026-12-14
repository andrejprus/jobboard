<script setup>
import { ref, shallowRef } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useOptionSearch } from '@/components/forms/useOptionSearch';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { useLanguageStore } from '@/stores/language';
import { listCatalog } from '../api';
import { catalogs } from '../workbench';

const props = defineProps({ owners: Boolean });
const model = defineModel();
const language = useLanguageStore();
const open = ref(false);
const query = ref('');
const selected = shallowRef();
const { rows, loading, failed, loadMore } = useOptionSearch([open, query, () => language.current], () => {
    if (!open.value) return;
    return {
        delay: query.value ? searchDebounceMs : 0,
        async fetch(signal, page) {
            const catalog = props.owners ? catalogs.users : catalogs.companies;
            const params = { page, search: query.value.trim() || undefined };
            if (props.owners) Object.assign(params, { role: 'employer', status: 'active' });
            const { data, meta } = await listCatalog(catalog.list(), { signal, params, cache: false });
            return {
                items: data.map(row => ({
                    label: props.owners && row.email ? [row.name, row.email].join(' · ') : row.name,
                    value: row.id,
                })),
                last: meta.last_page,
            };
        },
    };
});
</script>

<template>
  <FormCombobox v-model="model" :icon="owners ? 'profile' : 'companies'" :options="rows" :options-loading="loading"
    :filter="false" :selected-label="selected && model === selected.value ? selected.label : undefined"
    :empty-message="failed ? language.text('errors.actionFailed') : undefined"
    @open="open = true" @close="open = false; query = ''" @more="loadMore" @search="query = $event"
    @select="selected = $event" @clear="selected = undefined">
    <template #option="{ option }">
      <UiIcon :name="owners ? 'profile' : 'companies'" size="inline" decorative />
      <span class="wrap-anywhere">{{ option.label }}</span>
    </template>
  </FormCombobox>
</template>

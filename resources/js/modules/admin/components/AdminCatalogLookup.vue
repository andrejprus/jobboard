<script setup>
import { computed, ref, shallowRef, watch } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useOptionSearch } from '@/components/forms/useOptionSearch';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { useLanguageStore } from '@/stores/language';
import { listCatalog, loadAdminRecord } from '../api';
import { catalogs } from '../workbench';

const props = defineProps({ owners: Boolean, moderators: Boolean, source: { type: String, default: 'companies' } });
const catalog = computed(() => catalogs[props.owners ? 'users' : props.source]);
const icon = computed(() => props.owners || ['users', 'candidates'].includes(props.source) ? 'profile' : props.source);
const model = defineModel();
const language = useLanguageStore();
const open = ref(false);
const query = ref('');
const selected = shallowRef();
function option(row) {
    return { value: row.id, label: props.owners && row.email ? [row.name, row.email].join(' · ') : row.name ?? row.title };
}

watch([model, catalog], async ([id, current], _, onCleanup) => {
    if (!id || id === selected.value?.value) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const { data } = await loadAdminRecord(current.show(id), { signal: controller.signal, cache: false });
        if (!controller.signal.aborted) selected.value = option(data);
    } catch {
        if (!controller.signal.aborted) selected.value = { value: id, label: language.text('common.reference.unavailable') };
    }
}, { immediate: true });

const { rows, loading, failed, loadMore } = useOptionSearch([open, query, () => language.current], () => {
    if (!open.value) return;
    return {
        delay: query.value ? searchDebounceMs : 0,
        async fetch(signal, page) {
            const current = catalog.value;
            const params = { page, search: query.value.trim() || undefined };
            if (props.owners) Object.assign(params, { role: 'employer', status: 'active' });
            if (props.moderators) Object.assign(params, { role: 'admin', status: 'active' });
            const { data, meta } = await listCatalog(current.list(), { signal, params, cache: false });
            return {
                items: data.filter(row => !props.moderators || ['owner', 'moderator'].includes(row.admin_level)).map(option),
                last: meta.last_page,
            };
        },
    };
});
</script>

<template>
  <FormCombobox v-model="model" :icon="icon" :options="rows" :options-loading="loading"
    :filter="false" :selected-label="selected && model === selected.value ? selected.label : undefined"
    :empty-message="failed ? language.text('errors.actionFailed') : undefined"
    @open="open = true" @close="open = false; query = ''" @more="loadMore" @search="query = $event"
    @select="selected = $event" @clear="selected = undefined">
    <template #option="{ option }">
      <UiIcon :name="icon" size="inline" decorative />
      <span class="wrap-anywhere">{{ option.label }}</span>
    </template>
  </FormCombobox>
</template>

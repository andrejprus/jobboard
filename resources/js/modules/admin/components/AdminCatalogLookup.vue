<script setup>
import { computed, ref, shallowRef, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useOptionSearch } from '@/components/forms/useOptionSearch';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { AccountStatus, AdminLevel, Cabinet } from '@/generated/enums';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { listCatalog, loadAdminRecord } from '../api';
import { catalogs } from '../workbench';

const props = defineProps({ owners: Boolean, moderators: Boolean, source: { type: String, default: 'companies' } });
const model = defineModel();
const auth = useAuthStore();
const language = useLanguageStore();
const source = computed(() => props.owners ? 'users' : props.source);
const authorized = computed(() => auth.can(`admin.${source.value}`));
const scope = computed(() => ['admin', authorized.value ? auth.user?.id : null, language.current,
    'catalog-lookup', source.value, props.owners, props.moderators]);
const icon = computed(() => ['users', 'candidates'].includes(source.value) ? 'profile' : source.value);
const open = ref(false);
const query = ref('');
const selected = shallowRef();
function option(row, owners) {
    return { value: row.id, label: owners && row.email ? [row.name, row.email].join(' · ') : row.name ?? row.title };
}

watch(scope, () => { selected.value = undefined; });
watch(model, id => {
    if (id !== selected.value?.value) selected.value = undefined;
});
const resolveId = computed(() => authorized.value && model.value && selected.value?.value !== model.value ? model.value : null);
const detail = useQuery({
    queryKey: computed(() => [...scope.value, resolveId.value]),
    enabled: computed(() => resolveId.value !== null),
    gcTime: 0, retry: false, refetchOnWindowFocus: false,
    queryFn: async ({ queryKey: [, , , , group, owners, , id], signal }) => {
        const { data } = await loadAdminRecord(catalogs[group].show(id), { signal, cache: false });
        return String(data?.id) === String(id) ? option(data, owners) : null;
    },
});
const labelFailed = computed(() => resolveId.value !== null && (detail.isError.value || detail.data.value === null));
const label = computed(() => selected.value?.label ?? detail.data.value?.label
    ?? (detail.isFetching.value ? language.text('common.ui.loading') : undefined));

const { rows, loading, failed, hasMore, loadMore, retry } = useOptionSearch([open, query, scope], () => {
    if (!open.value || !authorized.value) return;
    const { owners, moderators } = props;
    const catalog = catalogs[source.value];
    const search = query.value.trim() || undefined;
    return {
        delay: search ? searchDebounceMs : 0,
        async fetch(signal, page) {
            const params = { page, search };
            if (owners || moderators) Object.assign(params, { role: owners ? Cabinet.Employer : Cabinet.Admin, status: AccountStatus.Active });
            const { data, meta } = await listCatalog(catalog.list(), { signal, params, cache: false });
            return {
                items: data.filter(row => !moderators || [AdminLevel.Owner, AdminLevel.Moderator].includes(row.admin_level))
                    .map(row => option(row, owners)),
                last: meta.last_page,
            };
        },
    };
});
// A page of administrators can contain no eligible moderators.
watch([loading, hasMore], () => {
    if (hasMore.value && !rows.value.length) loadMore();
});

function reload() {
    if (open.value) retry();
    else if (labelFailed.value) void detail.refetch();
}
</script>

<template>
  <FormCombobox v-model="model" :icon="icon" :options="rows" :disabled="!authorized"
    :filter="false" :selected-label="label" aria-autocomplete="list" maxlength="255"
    :options-loading="open ? loading : detail.isFetching.value" :options-failed="open ? failed : labelFailed" :has-more="hasMore"
    @open="open = true" @close="open = false; query = ''" @more="loadMore" @retry="reload" @search="query = $event"
    @select="selected = $event" @clear="selected = undefined">
    <template #option="{ option }">
      <UiIcon :name="icon" size="inline" decorative />
      <bdi class="wrap-anywhere">{{ option.label }}</bdi>
    </template>
  </FormCombobox>
</template>

<script setup lang="ts">
import { computed, provide, ref, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import InputSelections from '@/components/forms/InputSelections.vue';
import { useOptionSearch } from '@/components/forms/useOptionSearch';
import { formFieldKey } from '@/components/forms/formContext';
import { liveFormKey } from '@/components/forms/liveValidation';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { useLanguageStore } from '@/stores/language';
import { professionGroups } from '../utils/professionGroups';

const props = defineProps<{
    initial: string[]; names: Record<string, string>; resolving: boolean; categoryIds: string[]; subcategoryIds: string[];
}>();
const emit = defineEmits<{ apply: [ids: string[], names: Record<string, string>]; close: [] }>();
provide(formFieldKey, null);
provide(liveFormKey, null);
const language = useLanguageStore();
const { text: t } = language;
const query = ref('');
const term = computed(() => query.value.trim());
const selected = ref(new Set(props.initial));
const labels = ref<Record<string, string>>({});
const items = computed(() => professionGroups(selected.value, id => labels.value[id] ?? props.names[id])
    .map(group => ({ ...group, label: group.label ?? t(props.resolving ? 'common.ui.loading' : 'common.reference.unavailable') })));
const pageSize = 20;
const total = ref(0);
const { rows, loading: pending, failed, hasMore, loadMore, retry } = useOptionSearch(
    [term, () => language.current, () => props.categoryIds.join(','), () => props.subcategoryIds.join(',')],
    () => ({
        delay: term.value ? searchDebounceMs : 0,
        async fetch(signal, page) {
            const { data } = await loadReferencePage('professions', {
                signal,
                params: {
                    locale: language.current, group_names: 1, page, per_page: pageSize, q: term.value || undefined,
                    category_ids: props.categoryIds.length ? props.categoryIds : undefined,
                    subcategory_ids: props.subcategoryIds.length ? props.subcategoryIds : undefined,
                },
            });
            if (!signal.aborted) total.value = data.meta?.total ?? data.data.length;
            return {
                items: data.data.map(entry => ({ id: String(entry.id), name: entry.name, ids: (entry.profession_ids ?? [entry.id]).map(String) })),
                last: data.meta?.last_page,
            };
        },
    }),
    { immediate: true },
);

watch(() => language.current, () => { labels.value = {}; });
watch(rows, results => {
    for (const { ids, name } of results) {
        for (const id of ids) if (selected.value.has(id)) labels.value[id] = name;
    }
});

function toggle(ids: string[], name: string, checked: boolean) {
    for (const id of ids) {
        if (checked) {
            selected.value.add(id);
            labels.value[id] = name;
        } else selected.value.delete(id);
    }
}

function apply() {
    const ids = [...selected.value];
    const names = { ...props.names, ...labels.value };
    emit('apply', ids, Object.fromEntries(ids.filter(id => names[id]).map(id => [id, names[id]])));
}
</script>

<template>
    <UiModal open size="lg" :title="t('jobs.discovery.professions')" @close="emit('close')">
        <div class="occupation-filter profession-filter" data-test="profession-picker">
            <FormSearchInput v-model="query" icon="search" maxlength="100" data-autofocus autocomplete="off"
                :aria-label="t('common.ui.search')" :placeholder="t('common.ui.search')" @keydown.enter.prevent />
            <div class="profession-selection flex items-center justify-between gap-2 text-sm text-secondary">
                <span class="min-w-0 wrap-anywhere tabular-nums" role="status">
                    {{ t('candidate.search.selected', undefined, { count: items.length }) }}
                </span>
                <UiIconButton icon="reset" :label="t('components.selection.clearAll')" variant="ghost" size="sm"
                    data-test="profession-clear" :disabled="!selected.size" @click="selected.clear()" />
            </div>
            <div :key="term" class="occupation-filter-results">
                <InputSelections :items="items" @remove="toggle($event.ids, $event.label, false)" />
                <ul v-if="rows.length" class="profession-options" :aria-label="t('jobs.discovery.professions')">
                    <li v-for="{ id, name, ids } in rows" :key="id" class="occupation-choice" :data-selected="ids.some(value => selected.has(value))">
                        <FormCheckbox icon="briefcase" :model-value="ids.every(value => selected.has(value))"
                            :indeterminate="ids.some(value => selected.has(value)) && !ids.every(value => selected.has(value))"
                            :label="name" :data-profession-id="id" @update:model-value="toggle(ids, name, $event)" />
                    </li>
                </ul>
                <div v-if="pending && !rows.length" role="status" class="grid gap-4 p-3">
                    <span class="sr-only">{{ t('common.ui.loading') }}</span>
                    <UiSkeleton v-for="width in ['75%', '45%', '85%', '62%']" :key="width" :width="width" />
                </div>
                <template v-else-if="failed">
                    <p role="alert">{{ t('common.reference.unavailable') }}</p>
                    <UiButton icon="refresh" variant="secondary" @click="retry">{{ t('common.retry') }}</UiButton>
                </template>
                <p v-else-if="!rows.length" role="status" class="text-sm text-secondary">{{ t('components.ui.no-matching-options') }}</p>
                <UiButton v-else-if="hasMore" icon="expand" variant="secondary" data-test="profession-more" :loading="pending" @click="loadMore">
                    {{ t('components.selection.more', undefined, { count: Math.min(pageSize, total - rows.length) }) }}
                </UiButton>
            </div>
        </div>
        <template #footer>
            <div class="flex w-full min-w-0 justify-end gap-2">
                <UiButton icon="close" variant="secondary" data-test="profession-cancel" @click="emit('close')">
                    <span class="sr-only sm:not-sr-only">{{ t('editor.cancel') }}</span>
                </UiButton>
                <UiButton icon="confirm" data-test="profession-apply" @click="apply">{{ t('common.ui.apply-filters') }}</UiButton>
            </div>
        </template>
    </UiModal>
</template>

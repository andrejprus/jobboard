<script setup>
import { computed, ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '../ui/UiButton.vue';
import UiForm from '../forms/UiForm.vue';
import FormField from '../forms/FormField.vue';
import FormSearchActions from '../forms/FormSearchActions.vue';
import FormSearchInput from '../forms/FormSearchInput.vue';

const props = defineProps({
    query: { type: Object, required: true },
    searchLimit: Number,
    refreshing: Boolean,
    locked: Boolean,
});
const emit = defineEmits(['apply']);
const { text: t } = useLanguageStore();
const hasSearch = computed(() => typeof props.query.search === 'string');
const search = ref('');
const filters = ref({});
watch(() => props.query.search, (value) => { search.value = value ?? ''; }, { immediate: true });
watch(() => props.query.filters, (value) => { filters.value = { ...value }; }, { immediate: true });

function setFilter(key, value) {
    if (!props.locked) filters.value[key] = value;
}

function applyQuery() {
    if (!props.locked) emit('apply', {
        search: hasSearch.value ? search.value.trim() : undefined,
        filters: { ...filters.value },
    });
}
</script>

<template>
  <UiForm class="flex flex-wrap items-start gap-3 border-b border-subtle p-4" :aria-label="t('components.table.filterRecords')" @submit="applyQuery">
    <FormField icon="search" name="search" v-if="hasSearch" :label="t('common.fields.search')" class="w-full min-w-0 sm:flex-1">
      <FormSearchActions>
        <FormSearchInput v-model="search" :maxlength="searchLimit" :pending="refreshing" :disabled="locked" @clear="applyQuery" />
        <template #actions><UiButton type="submit" icon="filters" :disabled="locked">{{ t('common.ui.apply-filters') }}</UiButton></template>
      </FormSearchActions>
    </FormField>
    <slot name="primary-filter" :filters="filters" :set-filter="setFilter" :disabled="locked" />
    <slot name="filters" :filters="filters" :set-filter="setFilter" :disabled="locked" />
    <UiButton icon="filters" v-if="!hasSearch && !$slots['primary-filter']" type="submit" :disabled="locked">{{ t('common.ui.apply-filters') }}</UiButton>
  </UiForm>
</template>

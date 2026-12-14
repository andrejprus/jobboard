<script setup>
import { computed, ref } from 'vue';
import { FormAutocomplete, FormField, FormSearchInput, FormSelect } from '@/components/forms';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { IndexingStatus, SeoSection } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { auditChecks, translatedSections } from './fields';

const { section, applied } = defineProps({
    section: { type: String, required: true },
    applied: { type: Object, required: true },
    loading: Boolean,
    suggestions: Array,
});
const emit = defineEmits(['apply']);
const language = useLanguageStore();
const { text: t } = language;
const search = ref('');
const searchable = section !== 'indexing';
const filter = computed(() => {
    if (translatedSections.includes(section)) {
        return {
            name: 'locale', icon: 'languages', placeholder: 'seo_admin.all_languages',
            options: language.languages.map((item) => ({ value: item.code, label: item.native_name || item.name || item.code })),
        };
    }
    const choices = {
        indexing: ['status', 'tasks', 'common.ui.all-statuses', 'indexing_status', Object.values(IndexingStatus)],
        revisions: ['section', 'history', 'seo_admin.all_sections', 'sections', Object.values(SeoSection)],
        audit: ['check', 'verification', 'seo_admin.all_checks', 'checks', auditChecks],
    }[section];
    if (!choices) return null;
    const [name, icon, placeholder, labels, values] = choices;
    return { name, icon, placeholder, options: values.map(value => ({ value, label: t(`seo_admin.${labels}.${value}`) })) };
});

function apply(value = filter.value && applied[filter.value.name]) {
    const query = search.value.trim();
    emit('apply', {
        ...(searchable && query ? { q: query } : {}),
        ...(filter.value && value ? { [filter.value.name]: value } : {}),
    });
}

function clear() {
    search.value = '';
    emit('apply', {});
}
</script>

<template>
    <UiForm :validation-route="searchable ? 'audience.admin.seo.index' : 'audience.admin.seo.indexing.index'"
        :validation-route-params="searchable ? { section } : undefined" class="seo-filters flex flex-wrap items-end gap-3" @submit="apply()">
        <FormField v-if="searchable" name="q" icon="search" class="min-w-0 flex-1 basis-64" :label="t('common.fields.search')">
            <FormSearchActions>
                <FormAutocomplete v-if="suggestions" v-model="search" type="search" icon="search" dir="auto"
                    :suggestions="suggestions" :pending="loading" :context-key="section" maxlength="120" />
                <FormSearchInput v-else v-model="search" maxlength="120" />
                <template #actions>
                    <UiButton icon="search" type="submit" variant="secondary" :disabled="loading">{{ t('common.ui.search') }}</UiButton>
                </template>
            </FormSearchActions>
        </FormField>
        <FormField v-if="filter" :name="filter.name" :icon="filter.icon" class="min-w-0 grow basis-52"
            :label="t(`seo_admin.fields.${filter.name}`)">
            <FormSelect :model-value="applied[filter.name] ?? ''" :icon="filter.icon" :flag-kind="filter.name === 'locale' ? 'language' : undefined"
                :options="filter.options" :placeholder="t(filter.placeholder)" @update:model-value="apply" />
        </FormField>
        <UiButton v-if="search || Object.keys(applied).length" icon="restore" variant="ghost" @click="clear">
            {{ t('admin.translations.clearFilters') }}
        </UiButton>
    </UiForm>
</template>

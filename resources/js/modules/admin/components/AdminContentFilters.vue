<script setup>
import { computed, ref } from 'vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({ loading: Boolean, rows: { type: Array, required: true } });
const emit = defineEmits(['apply']);
const language = useLanguageStore();
const { text: t } = language;
const defaults = () => ({ q: '', locale: '', status: '', slug: '', title: '', body: '', id: null, created_at: '', updated_at: '', published_at: '' });
const form = ref(defaults());
const locales = computed(() => language.languages.map(item => ({ value: item.code, label: item.native_name ?? item.name })));
const titles = computed(() => {
    if (props.loading) return [];
    const { locale, status } = form.value;
    return props.rows
        .filter(row => (!locale || row.locale === locale) && (!status || Boolean(row.published_at) === (status === 'published')))
        .map(row => ({
            value: row.title, icon: 'document',
            group: locales.value.find(option => option.value === row.locale)?.label,
        }));
});
const statuses = computed(() => [
    { value: 'published', label: t('common.ui.published'), icon: 'verification' },
    { value: 'draft', label: t('offers.status.draft'), icon: 'edit' },
]);
const texts = [
    { key: 'slug', label: 'admin.ui.slug', icon: 'link', max: 80 },
    { key: 'body', label: 'navigation.admin.content', icon: 'document', max: 255 },
];
const dates = [
    { key: 'created_at', label: 'admin.record.fields.created' },
    { key: 'updated_at', label: 'admin.record.fields.updated' },
    { key: 'published_at', label: 'common.ui.published' },
];
function apply() {
    const values = Object.entries(form.value).map(([key, value]) => [key, typeof value === 'string' ? value.trim() : value]);
    emit('apply', Object.fromEntries(values.filter(([, value]) => value !== '' && value != null)));
}
function reset() {
    form.value = defaults();
    apply();
}
</script>

<template>
    <UiForm validation-route="audience.admin.content.index" :validation-values="form" class="grid gap-3 rounded-lg border border-subtle bg-surface p-4" @submit="apply">
        <FormSearchActions>
            <FormField icon="search" name="q" :label="t('common.fields.search')">
                <FormAutocomplete v-model="form.q" type="search" icon="search" dir="auto" :suggestions="titles"
                    :pending="loading" maxlength="255" @clear="apply" />
            </FormField>
            <template #actions>
                <UiButton icon="filters" type="submit" :loading="loading">{{ t('common.ui.apply-filters') }}</UiButton>
                <UiButton icon="restore" variant="secondary" @click="reset">{{ t('admin.translations.clearFilters') }}</UiButton>
            </template>
        </FormSearchActions>
        <div class="grid gap-3 md:grid-cols-2">
            <FormField name="locale" icon="languages" :label="t('admin.ui.locale')">
                <FormSelect v-model="form.locale" flag-kind="language" :options="locales" :placeholder="t('seo_admin.all_languages')" />
            </FormField>
            <FormField name="status" icon="verification" :label="t('common.ui.status')">
                <FormSelect v-model="form.status" :options="statuses" :placeholder="t('common.ui.all-statuses')" />
            </FormField>
        </div>
        <UiDisclosure :summary="t('admin.ui.catalog-filters')">
            <div class="mt-3 grid gap-3 md:grid-cols-3">
                <FormField name="title" icon="document" :label="t('common.ui.title')">
                    <FormAutocomplete v-model="form.title" icon="document" dir="auto" :suggestions="titles" :pending="loading" maxlength="150" />
                </FormField>
                <FormField v-for="field in texts" :key="field.key" :name="field.key" :icon="field.icon" :label="t(field.label)">
                    <FormInput v-model="form[field.key]" :maxlength="field.max" />
                </FormField>
                <FormField v-for="field in dates" :key="field.key" :name="field.key" icon="calendar" :label="t(field.label)">
                    <FormDatePicker v-model="form[field.key]" />
                </FormField>
                <FormField name="id" icon="search" :label="t('admin.ui.id')">
                    <FormNumberInput v-model="form.id" :min="1" />
                </FormField>
            </div>
        </UiDisclosure>
    </UiForm>
</template>

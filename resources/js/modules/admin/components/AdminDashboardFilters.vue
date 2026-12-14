<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormField from '@/components/forms/FormField.vue';
import FormLanguageSelect from '@/components/forms/FormLanguageSelect.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiText from '@/components/ui/UiText.vue';
import { DashboardPeriod } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { loadDashboardFilters } from '../api';
import type { DashboardSelection } from '../composables/useAdminDashboard';
import { useAdminQuery } from '../composables/useAdminQuery';

const { selection, loading, apply } = defineProps<{
    selection: DashboardSelection;
    loading: boolean;
    apply: (next: DashboardSelection) => Promise<void>;
}>();
const language = useLanguageStore();
const { text: t } = language;

const { data, loading: fetching, error, load } = useAdminQuery(signal => loadDashboardFilters({ signal }));
watch(() => language.current, load, { immediate: true });

const periods = computed(() => [
    { value: DashboardPeriod.All, label: t('admin.ui.all-time') },
    { value: DashboardPeriod.Today, label: t('admin.ui.today') },
    { value: DashboardPeriod.Week, label: t('admin.ui.this-week') },
    { value: DashboardPeriod.Month, label: t('admin.ui.this-month') },
    { value: DashboardPeriod.Year, label: t('admin.ui.this-year') },
]);
const locales = computed(() => language.languages.map(({ code, native_name, name, direction }) => ({
    value: code, label: native_name || name, lang: code, dir: direction,
})));
const categories = computed(() => (data.value?.categories ?? []).map(({ id, name }) => ({ value: id, label: name })));
const periodId = useId();
const placeholders = computed(() => ({
    country: t('admin.dashboard.allCountries'), region: t('admin.dashboard.allRegions'), city: t('admin.dashboard.allCities'),
}));
const fieldNames = { country: 'country_code', region: 'region_id', city: 'city_id' };

function draftFor(values: DashboardSelection) {
    return {
        period: values.period, locale: values.locale ?? '', category: values.category, company: values.company ?? '',
        location: { country: values.country_code ?? null, region: values.region_id ?? null, city: values.city_id ?? null },
    };
}

const draft = ref(draftFor(selection));
watch(() => selection, next => { draft.value = draftFor(next); });
const params = computed<DashboardSelection>(() => {
    const { period, locale, category, company, location } = draft.value;
    return {
        period,
        ...(locale && { locale }),
        ...(category && { category }),
        ...(company && { company: Number(company) }),
        ...(location.country && { country_code: location.country }),
        ...(location.region && { region_id: location.region }),
        ...(location.city && { city_id: location.city }),
    };
});
const changed = computed(() => Object.keys({ ...params.value, ...selection })
    .some(field => params.value[field as keyof DashboardSelection] !== selection[field as keyof DashboardSelection]));
const canReset = computed(() => changed.value || selection.period !== DashboardPeriod.All || Object.keys(selection).length > 1);

function submit() {
    if (!loading) return apply(params.value);
}

function reset() {
    if (loading) return;
    document.getElementById(periodId)?.focus({ preventScroll: true });
    return apply({ period: DashboardPeriod.All });
}
</script>

<template>
    <UiForm validation-route="audience.admin.dashboard" :validation-values="params" class="ui-surface dashboard-filters"
        :aria-label="t('admin.ui.statistics-filters')" data-test="dashboard-filters" @submit="submit">
        <UiRegion class="dashboard-filters-grid">
            <FormField :id="periodId" name="period" icon="calendar" :label="t('admin.ui.period')">
                <FormSelect v-model="draft.period" :options="periods" :empty-value="DashboardPeriod.All" />
            </FormField>
            <FormField name="locale" icon="languages" :label="t('candidate.settings.language')">
                <FormLanguageSelect v-model="draft.locale" :options="locales" :placeholder="t('admin.dashboard.allLanguages')" />
            </FormField>
            <FormField name="category" icon="category" :label="t('common.ui.category')" :loading="fetching" :disabled="!!error">
                <OccupationPicker category-only :category="draft.category" :options="categories"
                    :placeholder="t('admin.ui.all-categories-2')" @apply="draft.category = Number($event.categories[0]) || undefined" />
            </FormField>
            <FormField name="company" icon="companies" :label="t('navigation.employer.section.company')" :loading="fetching" :disabled="!!error">
                <FormSelect v-model="draft.company" :placeholder="t('admin.ui.all-companies')" :options="data?.companies ?? []" />
            </FormField>
            <FormLocationSelect v-model="draft.location" :aria-label="t('geography.location')" :field-names="fieldNames" :placeholders="placeholders" />
            <UiRegion class="dashboard-filter-actions">
                <UiIconButton data-test="dashboard-reset" icon="lucide:rotate-ccw" variant="secondary"
                    :label="t('admin.translations.clearFilters')" :disabled="loading || !canReset" @click="reset" />
                <UiButton data-test="dashboard-apply" icon="filters" type="submit" :loading="loading"
                    :loading-label="t('components.loading')">{{ t('common.ui.apply-filters') }}</UiButton>
            </UiRegion>
        </UiRegion>
        <UiText v-if="changed" class="dashboard-filter-status" role="status" inherit>
            <UiIcon name="info" size="inline" /> {{ t('admin.dashboard.pendingFilters') }}
        </UiText>
        <UiAlert v-if="error" variant="danger" :message="error" announce>
            <template #actions><UiButton icon="refresh" variant="secondary" size="sm" @click="load">{{ t('common.retry') }}</UiButton></template>
        </UiAlert>
    </UiForm>
</template>

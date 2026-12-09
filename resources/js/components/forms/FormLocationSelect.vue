<script setup>
import { computed, provide, reactive, watch } from 'vue';
import { errorMessage } from '@/services/api';
import { fieldProps, formFieldKey, optionList, useFormControl } from './formContext';
import { fetchReferenceOptions } from './formCatalog';
import FormSelect from './FormSelect.vue';
import FormError from './FormError.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    label: String,
    countryLabel: { type: String, default: 'Country' },
    regionLabel: { type: String, default: 'Region' },
    cityLabel: { type: String, default: 'City' },
    countries: Array,
    regions: Array,
    cities: Array,
    locale: String,
    requiredLevel: { type: String, default: 'city', validator: (value) => ['country', 'region', 'city'].includes(value) },
});
const model = defineModel({ type: Object, default: () => ({ country: null, region: null, city: null }) });
const control = useFormControl(props);
const { id, name, readonly, unavailable, loading, required } = control;
provide(formFieldKey, null);

const choices = reactive({ countries: [], regions: [], cities: [] });
const pending = reactive({ countries: false, regions: false, cities: false });
const errors = reactive({ countries: '', regions: '', cities: '' });
const catalog = (key) => props[key] ? optionList(props[key]) : choices[key];

const countries = computed(() => catalog('countries'));
const countryId = computed(() => countries.value.find((item) => Object.is(item.value, model.value?.country))?.id ?? model.value?.country);
const regions = computed(() => catalog('regions').filter((item) => item.parent_id == null || String(item.parent_id) === String(countryId.value)));
const regionId = computed(() => regions.value.find((item) => Object.is(item.value, model.value?.region))?.id ?? model.value?.region);
const cityParent = computed(() => regionId.value ?? countryId.value);
const cities = computed(() => catalog('cities').filter((item) => item.parent_id == null || String(item.parent_id) === String(cityParent.value)));
const selectedError = computed(() => errors.countries || errors.regions || errors.cities);
const levels = computed(() => [
    { field: 'country', label: props.countryLabel, options: countries.value, loading: pending.countries, required: required.value },
    { field: 'region', label: props.regionLabel, options: regions.value, loading: pending.regions,
        disabled: countryId.value == null, required: required.value && props.requiredLevel === 'region' },
    { field: 'city', label: props.cityLabel, options: cities.value, loading: pending.cities, disabled: cityParent.value == null,
        required: required.value && props.requiredLevel === 'city' },
]);

function watchCatalog(key, parent) {
    watch(() => [props[key], props.locale, parent?.value], async ([provided, locale, parentId], _, onCleanup) => {
        errors[key] = '';
        if (provided || (parent && parentId == null)) {
            choices[key] = [];
            pending[key] = false;
            return;
        }

        const controller = new AbortController();
        onCleanup(() => controller.abort());
        choices[key] = [];
        pending[key] = true;
        try {
            const result = await fetchReferenceOptions(key, { locale, parentId, signal: controller.signal });
            if (!controller.signal.aborted) choices[key] = result;
        } catch (reason) {
            if (!controller.signal.aborted) errors[key] = errorMessage(reason, 'Location options could not be loaded.');
        } finally {
            if (!controller.signal.aborted) pending[key] = false;
        }
    }, { immediate: true });
}

watchCatalog('countries');
watchCatalog('regions', countryId);
watchCatalog('cities', cityParent);

function choose(field, value) {
    const selected = { ...model.value, [field]: value };
    if (field === 'country') selected.region = null;
    if (field === 'country' || field === 'region') selected.city = null;
    model.value = selected;
}
</script>

<template>
    <fieldset class="form-stack" :aria-labelledby="label ? undefined : control.labelId?.value">
        <legend v-if="label" class="form-legend">{{ label }}</legend>
        <div class="form-grid">
            <label v-for="level in levels" :key="level.field" class="form-stack form-label"
                :for="level.field === 'country' ? id : `${id}-${level.field}`">
                {{ level.label }}
                <FormSelect v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: selectedError ? `${id}-location-error` : undefined }) }"
                    :id="level.field === 'country' ? id : `${id}-${level.field}`" :model-value="model?.[level.field]"
                    :name="name ? `${name}[${level.field}]` : undefined" :options="level.options" :empty-value="null"
                    :placeholder="`Select ${level.label.toLocaleLowerCase()}`" :disabled="unavailable || Boolean(level.disabled)"
                    :loading="loading || level.loading" :readonly="readonly" :required="level.required" @update:model-value="choose(level.field, $event)" />
            </label>
        </div>
        <FormError v-if="selectedError" :id="`${id}-location-error`" :messages="selectedError" />
    </fieldset>
</template>

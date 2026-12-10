<script setup>
import { computed, provide, reactive, ref, shallowRef, watch } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormError from '@/components/forms/FormError.vue';
import { fieldProps, formFieldKey, useFormControl } from '@/components/forms/formContext';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { fetchGeography, geographyDetail, geographyPath } from '@/modules/geography/api';
import { geographicName, useGeographyLabels } from '@/modules/geography/labels';
import { useGeographyPage } from '@/modules/geography/composables/useGeographyPage';

defineOptions({ inheritAttrs: false });
const names = { country: 'countries', region: 'regions', city: 'cities' };
const fields = Object.keys(names);
const props = defineProps({
    ...fieldProps,
    label: String,
    regionId: String,
    cityId: String,
    countryLabel: String,
    regionLabel: String,
    cityLabel: String,
    locale: String,
    scope: { type: String, default: 'public', validator: (value) => ['public', 'admin'].includes(value) },
    requiredLevel: { type: String, default: 'city', validator: (value) => ['country', 'region', 'city'].includes(value) },
    maxLevel: { type: String, default: 'city', validator: (value) => ['country', 'region', 'city'].includes(value) },
});
const model = defineModel({ type: Object, default: () => ({ country: null, region: null, city: null }) });
const emit = defineEmits(['selection-change']);
const control = useFormControl(props);
const { id, name, readonly, unavailable, required, loading } = control;
provide(formFieldKey, null);

const { locale, text } = useGeographyLabels(() => props.locale);
const scope = computed(() => props.scope);
const visible = computed(() => fields.slice(0, fields.indexOf(props.maxLevel) + 1));
const values = computed(() => ({
    country: model.value?.country ? String(model.value.country).toUpperCase() : null,
    region: model.value?.region ? Number(model.value.region) : null,
    city: model.value?.city ? Number(model.value.city) : null,
}));
const selected = reactive({ country: null, region: null, city: null });
const selectedLocale = reactive({});
const query = reactive({ country: '', region: '', city: '' });
const detailError = reactive({});
const detailPending = reactive({});
const revision = ref(0);
const cityResolved = shallowRef(null);
const knownCountry = computed(() => selected.country?.code === values.value.country ? selected.country : null);
const direct = computed(() => knownCountry.value?.allows_direct_cities === true);
const parents = {
    country: () => ({}),
    region: () => direct.value && !knownCountry.value.regions_count ? {} : { country: values.value.country },
    city: () => ({
        country: direct.value ? values.value.country : null,
        region: values.value.country ? values.value.region : null,
    }),
};
const keyOf = (field, record) => field === 'country' ? record?.code?.toUpperCase() : record?.id;
const matches = (field, record) => keyOf(field, record) === values.value[field];
const pathOf = (field) => visible.value.includes(field) ? geographyPath(names[field], parents[field]()) : null;

const sources = Object.fromEntries(fields.map((field) => {
    const path = computed(() => pathOf(field));
    const page = useGeographyPage({ path, scope, locale, query: () => query[field] });
    const detailsPath = computed(() => {
        if (!path.value || values.value[field] === null) return null;
        return field === 'country' ? geographyDetail(names[field], values.value.country) : path.value;
    });
    const options = computed(() => {
        const rows = page.records.value;
        const matchingNames = new Map();
        for (const row of rows) {
            const key = geographicName(row) + '|' + row.type;
            matchingNames.set(key, (matchingNames.get(key) ?? 0) + 1);
        }

        return rows.map((row) => {
            const label = geographicName(row);
            const sameNameAndType = matchingNames.get(label + '|' + row.type) > 1;
            const secondary = [
                row.code,
                field === 'city' && row.type ? (text('locationType.' + row.type) ?? row.type) : null,
                sameNameAndType ? (row.external_id ?? row.id) : null,
            ].filter(Boolean).join(' · ');
            return { ...row, value: keyOf(field, row), label, secondary };
        });
    });
    const selectedLabel = computed(() => matches(field, selected[field]) ? geographicName(selected[field]) : undefined);

    watch(path, () => { query[field] = ''; }, { flush: 'sync' });
    watch([detailsPath, () => values.value[field], locale, scope, revision], async ([url, key, language, audience], _, onCleanup) => {
        detailError[field] = false;
        if (!url) {
            selected[field] = null;
            detailPending[field] = false;
            return;
        }

        if (matches(field, selected[field]) && selectedLocale[field] === language) {
            detailPending[field] = false;
            return;
        }

        if (!matches(field, selected[field])) selected[field] = null;
        const controller = new AbortController();
        const { signal } = controller;
        onCleanup(() => controller.abort());
        detailPending[field] = true;
        try {
            const params = { locale: language, ...(field !== 'country' ? { id: key } : {}) };
            const { data } = await fetchGeography(audience, url, { params, signal });
            if (signal.aborted) return;
            const record = field === 'country' ? data : data.find((row) => row.id === key);
            if (!record || (field === 'city' && (record.region_id ?? null) !== values.value.region)) {
                detailError[field] = true;
                return;
            }
            selected[field] = record;
            selectedLocale[field] = language;
        } catch {
            if (!signal.aborted) detailError[field] = true;
        } finally {
            if (!signal.aborted) detailPending[field] = false;
        }
    }, { immediate: true });

    return [field, { ...page, path, options, selectedLabel }];
}));

watch(() => [values.value.country, values.value.region, values.value.city, locale.value, props.scope, revision.value],
    async ([country, region, city, language, audience], _, onCleanup) => {
        if (props.maxLevel !== 'city' || !city || (country && (region || direct.value))) return;
        if (cityResolved.value === city || sources.city.path.value) return;
        const controller = new AbortController();
        const { signal } = controller;
        onCleanup(() => controller.abort());
        try {
            const { data } = await fetchGeography(audience, geographyDetail('cities', city), { params: { locale: language }, signal });
            if (signal.aborted || (country && data.country?.code !== country)) return;
            if (!data.country?.code) return;
            cityResolved.value = city;
            selected.city = data;
            selectedLocale.city = language;
            if (data.country) {
                selected.country = data.country;
                selectedLocale.country = language;
            }
            if (data.region) {
                selected.region = data.region;
                selectedLocale.region = language;
            }
            model.value = { country: data.country.code, region: data.region_id, city };
        } catch {
            if (!signal.aborted) detailError.city = true;
        }
    }, { immediate: true });

watch(() => fields.map((field) => matches(field, selected[field]) ? selected[field] : null), (records) => {
    emit('selection-change', Object.fromEntries(fields.map((field, index) => [field, records[index]])));
});

function choose(field, value) {
    if (value === values.value[field]) return;
    const next = { ...values.value, [field]: value };
    const position = fields.indexOf(field);
    selected[field] = sources[field].options.value.find((option) => option.value === value) ?? null;
    selectedLocale[field] = locale.value;
    for (const child of fields.slice(position + 1)) {
        next[child] = null;
        selected[child] = null;
        query[child] = '';
    }
    model.value = next;
}

function isRequired(field) {
    if (!required.value) return false;
    if (field === 'region' && direct.value) return false;
    return fields.indexOf(field) <= Math.min(fields.indexOf(props.requiredLevel), fields.indexOf(props.maxLevel));
}

function inputId(field) {
    if (field === 'country') return id.value;
    return props[field + 'Id'] || `${id.value}-${field}`;
}

function retry(field) {
    sources[field].reload();
    revision.value += 1;
}
</script>

<template>
    <fieldset class="form-stack" :disabled="unavailable" :aria-busy="loading || undefined"
        :aria-label="$attrs['aria-label']" :aria-labelledby="$attrs['aria-labelledby'] ?? (label ? undefined : control.labelId?.value)">
        <legend v-if="label" class="form-legend">{{ label }}</legend>
        <div class="form-grid">
            <div v-for="field in visible" :key="field" class="form-stack">
                <label class="form-label" :for="inputId(field)">
                    {{ props[`${field}Label`] || text(field) }}
                </label>
                <FormCombobox
                    v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: detailError[field] || sources[field].error.value ? `${id}-${field}-error` : undefined }) }"
                    :id="inputId(field)"
                    :name="name ? `${name}[${field}]` : undefined"
                    :aria-label="props[`${field}Label`] || text(field)"
                    :aria-autocomplete="'list'"
                    :aria-busy="sources[field].loading.value || detailPending[field] || undefined"
                    :model-value="values[field]" :options="sources[field].options.value" :selected-label="sources[field].selectedLabel.value"
                    :disabled="unavailable || !sources[field].path.value"
                    :readonly="readonly" :required="isRequired(field)"
                    :filter="false" :clearable="!isRequired(field)"
                    :required-message="text('choose')" :clear-label="text('clear')"
                    :empty-message="text(sources[field].loading.value ? 'loading' : 'empty')"
                    @search="query[field] = $event" @open="query[field] = ''" @update:model-value="choose(field, $event)">
                    <template v-if="field === 'country'" #prefix><UiCountryFlag :code="values.country" /></template>
                    <template #option="{ option }">
                        <span class="flex items-center gap-2">
                            <UiCountryFlag v-if="field === 'country'" :code="option.code" />
                            <span>{{ option.label }}<span v-if="option.secondary" class="ms-2 text-muted">{{ ' ' + option.secondary }}</span></span>
                        </span>
                    </template>
                </FormCombobox>
                <template v-if="detailError[field] || sources[field].error.value">
                    <FormError :id="`${id}-${field}-error`" :messages="text('fetchError')" />
                    <UiButton variant="ghost" size="sm" :disabled="unavailable" :aria-describedby="`${id}-${field}-error`" @click="retry(field)">
                        {{ text('retry') }}
                    </UiButton>
                </template>
            </div>
        </div>
    </fieldset>
</template>

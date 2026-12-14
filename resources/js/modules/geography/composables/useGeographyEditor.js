import { computed, ref, watch } from 'vue';
import { validationErrors } from '@/components/forms/validationErrors';
import { saveGeography } from '../api';
import { geographicName, useGeographyLabels } from '../labels';

const routes = { country: 'countries', region: 'regions', city: 'cities' };
const defaults = {
    country: { code: '', code_alpha3: '', currency_code: '', phone_code: '', allows_direct_cities: false },
    region: { code: '', type: '' },
    city: { type: '', timezone: '', latitude: null, longitude: null, population: null, is_capital: false, is_regional_capital: false },
};

function fieldsFor(kind, record) {
    const fields = {
        name: record.canonical_name ?? record.name ?? '',
        native_name: record.native_name ?? '',
        description: record.canonical_description ?? '',
        sort_order: record.sort_order ?? 0,
        is_active: record.is_active ?? true,
    };
    for (const [field, fallback] of Object.entries(defaults[kind])) {
        fields[field] = record[field] ?? fallback;
    }
    return fields;
}

function cleanValue(key, value) {
    if (typeof value !== 'string') return value;
    const trimmed = value.trim();
    if (!trimmed) return null;
    return ['code', 'code_alpha3', 'currency_code'].includes(key) ? trimmed.toUpperCase() : trimmed;
}

export function useGeographyEditor(props, emit) {
    const { text } = useGeographyLabels();
    const editing = computed(() => Boolean(props.record.id));
    const route = computed(() => routes[props.kind]);
    const context = computed(() => [props.kind, props.record.id ?? 'new', ...props.trail.map(({ id }) => id)].join('/'));
    const form = ref({});
    const labels = ref({});
    const aliases = ref('');
    const position = ref({});
    const selection = ref({});
    const busy = ref(false);
    const errors = ref({});
    const failed = ref(false);

    watch(position, (next, previous) => {
        if (next.country !== previous.country) delete errors.value.country_id;
        if (next.country !== previous.country || next.region !== previous.region) delete errors.value.region_id;
    });

    const chooseParents = computed(() => !editing.value && props.kind !== 'country');
    const country = computed(() => {
        const { country } = selection.value;
        return country?.id && country.code === position.value.country && country.is_active !== false ? country : null;
    });
    const needsRegion = computed(() => props.kind === 'city' && !country.value?.allows_direct_cities);
    const region = computed(() => {
        const { region } = selection.value;
        return needsRegion.value && region?.id && region.id === position.value.region
            && region.country_id === country.value?.id && region.is_active !== false ? region : null;
    });
    const parentIssues = computed(() => {
        if (!chooseParents.value) return {};
        if (props.kind === 'region' && country.value?.allows_direct_cities) {
            return { country_id: text('directRegionConflict') };
        }
        if (!country.value) return { country_id: text('parentRequired') };
        if (needsRegion.value && !region.value) return { region_id: text('parentRequired') };
        return {};
    });
    const crumbs = computed(() => {
        const path = editing.value ? props.trail : [country.value, region.value].filter(Boolean);
        return [{ label: text('title'), icon: 'map' }, ...path.map((row, index) => ({
            label: geographicName(row), icon: 'location', country: index === 0 ? row.code : undefined,
        }))];
    });

    const values = computed(() => {
        const fields = Object.fromEntries(Object.entries(form.value).map(([field, value]) => [field, cleanValue(field, value)]));
        fields.labels = Object.fromEntries(Object.entries(labels.value)
            .filter(([, label]) => label?.trim()).map(([code, label]) => [code, label.trim()]));
        fields.alternate_names = aliases.value.split('\n').map((line) => line.trim()).filter(Boolean);
        if (chooseParents.value) {
            fields.country_id = country.value?.id ?? null;
            if (props.kind === 'city') fields.region_id = region.value?.id ?? null;
        }
        return fields;
    });

    const initial = ref({});
    const initialPosition = ref({});
    watch(context, () => {
        const { record, kind, trail } = props;
        form.value = fieldsFor(kind, record);
        labels.value = { ...record.labels };
        aliases.value = (record.alternate_names ?? []).join('\n');
        position.value = { country: trail[0]?.code ?? null, region: trail[1]?.id ?? null, city: null };
        selection.value = {};
        errors.value = {};
        failed.value = false;
        initial.value = values.value;
        initialPosition.value = { ...position.value };
    }, { immediate: true });

    const payload = computed(() => {
        const fields = { ...values.value };
        if (editing.value) {
            delete fields.code;
            for (const [field, value] of Object.entries(fields)) {
                if (JSON.stringify(value) === JSON.stringify(initial.value[field])) delete fields[field];
            }
        }
        if (fields.native_name === null) fields.native_name = values.value.name;
        return fields;
    });
    const changed = computed(() => Object.keys(payload.value).length > 0);
    // A new record always has a nonempty payload. Ignore automatic parent resolution on open.
    const dirty = computed(() => {
        if (editing.value) return changed.value;
        return Object.keys(initial.value).some(key => !['country_id', 'region_id'].includes(key)
            && JSON.stringify(values.value[key]) !== JSON.stringify(initial.value[key]))
            || position.value.country !== initialPosition.value.country
            || position.value.region !== initialPosition.value.region;
    });

    async function submit() {
        if (busy.value || !changed.value) return;
        errors.value = {};
        failed.value = false;
        if (Object.keys(parentIssues.value).length) {
            errors.value = { ...parentIssues.value };
            return;
        }
        busy.value = true;
        const submitted = context.value;
        try {
            const response = await saveGeography(route.value, props.record.id, payload.value);
            if (submitted !== context.value) return;
            const saved = response?.data?.data;
            if (!saved?.id || (editing.value && saved.id !== props.record.id)) {
                failed.value = true;
                return;
            }
            emit('saved', saved);
        } catch (failure) {
            if (submitted !== context.value) return;
            errors.value = validationErrors(failure);
            failed.value = !Object.keys(errors.value).length;
        } finally {
            busy.value = false;
        }
    }

    return {
        editing, route, context, form, labels, aliases, initial, values, changed, dirty,
        position, selection, chooseParents, needsRegion, crumbs, parentIssues,
        busy, errors, failed, submit,
    };
}

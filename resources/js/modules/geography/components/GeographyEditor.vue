<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { computed, reactive, ref } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormError from '@/components/forms/FormError.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import UiBreadcrumbs from '@/components/navigation/UiBreadcrumbs.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import { saveGeography } from '../api';
import { geographicName, geographyLocales, useGeographyLabels } from '../labels';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    kind: { type: String, required: true },
    record: { type: Object, default: () => ({}) },
    trail: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'saved']);
const { locale, text } = useGeographyLabels();
const languageStore = useLanguageStore();
const { code = '', name = '', canonical_name = name, native_name = '', type = '', sort_order = 0, is_active = true, ...metadata } = props.record;
const form = reactive({
    name: canonical_name, code, native_name, type, sort_order, is_active,
    code_alpha3: metadata.code_alpha3 ?? '', currency_code: metadata.currency_code ?? '',
    phone_code: metadata.phone_code ?? '', allows_direct_cities: metadata.allows_direct_cities ?? false,
    population: metadata.population ?? null, latitude: metadata.latitude ?? null, longitude: metadata.longitude ?? null,
    is_capital: metadata.is_capital ?? false,
    is_regional_capital: metadata.is_regional_capital ?? false,
});
const initial = { ...form };
const labels = reactive({ ...metadata.labels });
const aliases = ref((metadata.alternate_names ?? []).join('\n'));
const position = ref({ country: props.trail[0]?.code ?? null, region: props.trail[1]?.id ?? null, city: null });
const selectedCountry = ref(props.trail[0] ?? null);
const busy = ref(false);
const errors = ref({});
const validation = useFieldValidation(errors);
const notice = ref('');
const edit = computed(() => Boolean(props.record.id));
const kindDefinition = {
    country: {
        route: 'countries',
        fields: ['code', 'code_alpha3', 'currency_code', 'phone_code'],
        flags: ['allows_direct_cities'],
    },
    region: { route: 'regions', fields: ['code', 'type'], flags: [] },
    city: {
        route: 'cities',
        fields: ['type', 'latitude', 'longitude', 'population'],
        flags: ['is_capital', 'is_regional_capital'],
    },
};
const descriptors = {
    name: { labelKey: 'name', required: true, maxlength: 255 },
    native_name: { labelKey: 'nativeName', maxlength: 255 },
    code: { labelKey: 'code', required: true, maxlength: props.kind === 'country' ? 2 : 80,
        pattern: props.kind === 'country' ? '[A-Za-z]{2}' : '[A-Za-z0-9][A-Za-z0-9_.\\-]{0,79}' },
    code_alpha3: { labelKey: 'alpha3', maxlength: 3, pattern: '[A-Za-z]{3}' },
    currency_code: { labelKey: 'currency', maxlength: 3, pattern: '[A-Za-z]{3}' },
    phone_code: { labelKey: 'phone', maxlength: 22, pattern: '\\+?[0-9][0-9 \\-]{0,20}' },
    type: { labelKey: 'type', required: true, maxlength: 40, pattern: '[a-z][a-z_]{0,39}' },
    sort_order: { labelKey: 'order', type: 'number', min: 0, max: 100000 },
    population: { labelKey: 'population', type: 'number', min: 0 },
    latitude: { labelKey: 'latitude', type: 'number', min: -90, max: 90, step: 'any' },
    longitude: { labelKey: 'longitude', type: 'number', min: -180, max: 180, step: 'any' },
};
const flagLabels = { is_active: 'active', allows_direct_cities: 'direct', is_capital: 'capital', is_regional_capital: 'regionalCapital' };
const fields = ['name', 'native_name', ...kindDefinition[props.kind].fields, 'sort_order'];
const flags = ['is_active', ...kindDefinition[props.kind].flags];
const crumbs = computed(() => [{ label: text('title'), icon: 'map' }, ...props.trail.map((row) => ({
    label: geographicName(row), icon: 'location', country: 'phone_code' in row ? row.code : undefined,
}))]);
const languages = computed(() => new Intl.DisplayNames([locale.value], { type: 'language' }));
const translationLocales = computed(() => {
    const configured = languageStore.languages.map(({ code }) => code);
    return [...new Set([...(configured.length ? configured : geographyLocales), ...Object.keys(metadata.labels ?? {})])];
});

function languageName(code) {
    try {
        return languages.value.of(code);
    } catch (error) {
        if (!(error instanceof RangeError)) throw error;
        return code;
    }
}

function onSelection({ country }) {
    if (country) selectedCountry.value = country;
    else if (!position.value.country) selectedCountry.value = null;
}

const values = computed(() => ({
    ...Object.fromEntries([...fields, ...flags].map((key) => [key, form[key] === '' ? null : form[key]])),
    labels: Object.fromEntries(Object.entries(labels).filter(([, value]) => value?.trim()).map(([key, value]) => [key, value.trim()])),
    alternate_names: aliases.value.split('\n').map((value) => value.trim()).filter(Boolean),
}));

async function submit() {
    errors.value = {};
    notice.value = '';
    if (!edit.value && props.kind !== 'country' && (!selectedCountry.value || selectedCountry.value.code !== position.value.country)) {
        notice.value = text('parentRequired');
        return;
    }
    const payload = { ...values.value };
    if (edit.value) {
        delete payload.code;
        for (const key of [...fields, ...flags]) {
            if (form[key] === initial[key]) delete payload[key];
        }
        if (JSON.stringify(payload.labels) === JSON.stringify(metadata.labels ?? {})) delete payload.labels;
        if (JSON.stringify(payload.alternate_names) === JSON.stringify(metadata.alternate_names ?? [])) delete payload.alternate_names;
    }
    if (!edit.value && props.kind !== 'country') {
        payload.country_id = selectedCountry.value.id;
        if (props.kind === 'city') payload.region_id = position.value.region;
    }
    if (!edit.value && !payload.native_name) payload.native_name = payload.name;

    busy.value = true;
    try {
        await saveGeography(kindDefinition[props.kind].route, props.record.id, payload);
        emit('saved');
    } catch (failure) {
        errors.value = validationErrors(failure);
        notice.value = text('saveError');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiDrawer open :title="edit ? text('editTitle') : text('add', { kind: text(kind) })"
        :close-label="text('close')" :busy="busy" @close="emit('close')">
        <UiForm :validation-route="edit ? 'audience.admin.geography.update' : 'audience.admin.geography.store'"
            :validation-route-params="{ kind: kindDefinition[kind].route }" :validation-values="values" class="space-y-4" @submit="submit">
            <UiBreadcrumbs context :items="crumbs" :label="text('breadcrumb')" />
            <FormErrorSummary :errors="errors" :field-ids="{ country_id: 'geography-editor-country', region_id: 'geography-editor-region' }" focus-on-error />
            <FormField icon="location" v-if="!edit && kind !== 'country'" id="geography-editor-country" :label="text('location')" :loading="busy"
                :error="[...(errors.country_id ?? []), ...(errors.region_id ?? [])]">
                <FormLocationSelect v-model="position" region-id="geography-editor-region"
                    :max-level="kind === 'region' ? 'country' : 'region'" :required-level="kind === 'region' ? 'country' : 'region'"
                    required @selection-change="onSelection" />
            </FormField>
            <div class="grid gap-3 sm:grid-cols-2">
                <FormField v-for="key in fields" :key="key" :name="key" :loading="busy" :label="text(descriptors[key].labelKey)"
                    :error="errors[key]" :required="descriptors[key].required && (!edit || form[key] !== initial[key])" :readonly="edit && key === 'code'">
                    <FormInput v-model.trim="form[key]" :type="descriptors[key].type" :maxlength="descriptors[key].maxlength"
                        :pattern="descriptors[key].pattern" :min="descriptors[key].min" :max="descriptors[key].max" :step="descriptors[key].step" />
                </FormField>
            </div>
            <div class="flex flex-col gap-2">
                <FormField v-for="key in flags" :key="key" :name="key" :error="errors[key]" :loading="busy">
                    <FormCheckbox :icon="fieldIcon(key)" v-model="form[key]" :label="text(flagLabels[key])" />
                </FormField>
            </div>
            <details :open="Object.keys(errors).some((key) => key.startsWith('labels.')) || undefined">
                <summary class="cursor-pointer rounded text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">{{ text('labels') }}</summary>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <FormField v-for="language in translationLocales" :key="language"
                        :name="`labels.${language}`" :loading="busy" :label="languageName(language)" :error="errors[`labels.${language}`]">
                        <template #label><UiFlagLabel :locale="language" :label="languageName(language)" /></template>
                        <FormInput v-model.trim="labels[language]" maxlength="255" />
                    </FormField>
                </div>
            </details>
            <FormField icon="document" name="alternate_names" :label="text('aliases')" :loading="busy" :error="validation.messages('alternate_names')">
                <FormTextarea v-model="aliases" rows="3" />
            </FormField>
            <FormError v-if="notice && !Object.keys(errors).length" :messages="notice" />
            <div class="flex flex-wrap justify-end gap-2">
                <UiButton icon="close" variant="secondary" :disabled="busy" @click="emit('close')">{{ text('cancel') }}</UiButton>
                <UiButton icon="save" type="submit" :loading="busy" :loading-label="text('loading')">{{ text('save') }}</UiButton>
            </div>
        </UiForm>
    </UiDrawer>
</template>

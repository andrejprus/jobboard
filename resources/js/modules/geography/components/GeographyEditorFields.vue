<script setup>
import { computed, useId } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { useGeographyLabels } from '../labels';

const form = defineModel({ type: Object, required: true });
const props = defineProps({
    kind: { type: String, required: true },
    initial: { type: Object, required: true },
    editing: Boolean,
    busy: Boolean,
    errors: { type: Object, required: true },
});
const { text } = useGeographyLabels();
const timezonesId = useId();
const timezones = computed(() => ['UTC', ...(Intl.supportedValuesOf?.('timeZone') ?? [])]);
const names = [
    { field: 'name', labelKey: 'name', icon: 'location', required: true, input: { maxlength: 255 } },
    { field: 'native_name', labelKey: 'nativeName', icon: 'languages', input: { maxlength: 255 } },
];
const type = { field: 'type', labelKey: 'type', icon: 'category', required: true, input: { maxlength: 40, pattern: '[a-z][a-z_]{0,39}' } };
const code = { field: 'code', labelKey: 'code', icon: 'flag', required: true };
const details = {
    country: [
        { ...code, input: { maxlength: 2, pattern: '[A-Za-z]{2}' } },
        { field: 'code_alpha3', labelKey: 'alpha3', icon: 'website', input: { maxlength: 3, pattern: '[A-Za-z]{3}' } },
        { field: 'currency_code', labelKey: 'currency', icon: 'currency', input: { maxlength: 3, pattern: '[A-Za-z]{3}' } },
        { field: 'phone_code', labelKey: 'phone', icon: 'phone', input: { type: 'tel', maxlength: 22, pattern: '\\+?[0-9][0-9 \\-]{0,20}' } },
    ],
    region: [
        { ...code, input: { maxlength: 80, pattern: '[A-Za-z0-9][A-Za-z0-9_.\\-]{0,79}' } },
        type,
    ],
    city: [
        type,
        { field: 'timezone', labelKey: 'timezone', icon: 'time', input: { list: timezonesId } },
        { field: 'latitude', labelKey: 'latitude', icon: 'map', input: { type: 'number', min: -90, max: 90, step: 'any' } },
        { field: 'longitude', labelKey: 'longitude', icon: 'map', input: { type: 'number', min: -180, max: 180, step: 'any' } },
        { field: 'population', labelKey: 'population', icon: 'candidates', input: { type: 'number', min: 0 } },
    ],
};
const order = { field: 'sort_order', labelKey: 'order', icon: 'sort', required: true, input: { type: 'number', min: 0, max: 100000 } };
const fields = computed(() => [...names, ...details[props.kind], order]);
const flags = [
    { field: 'is_active', labelKey: 'active', icon: 'verification' },
    { field: 'allows_direct_cities', labelKey: 'direct', icon: 'map' },
    { field: 'is_capital', labelKey: 'capital', icon: 'flag' },
    { field: 'is_regional_capital', labelKey: 'regionalCapital', icon: 'location' },
];
const applicableFlags = computed(() => flags.filter(({ field }) => Object.hasOwn(form.value, field)));
</script>

<template>
    <div class="geography-editor-grid">
        <FormField v-for="{ field, labelKey, icon, required, input } in fields" :key="field"
            :name="field" :label="text(labelKey)" :icon="icon" :loading="busy" :error="errors[field]"
            :required="required && (!editing || (field !== 'code' && initial[field] != null))"
            :readonly="editing && field === 'code'">
            <FormInput v-model="form[field]" :icon="icon" v-bind="input" />
        </FormField>
        <datalist v-if="kind === 'city'" :id="timezonesId">
            <option v-for="timezone in timezones" :key="timezone" :value="timezone" />
        </datalist>
    </div>
    <div class="geography-editor-flags">
        <FormField v-for="{ field, labelKey, icon } in applicableFlags" :key="field" :name="field" :error="errors[field]" :loading="busy">
            <FormCheckbox v-model="form[field]" :icon="icon" :label="text(labelKey)" />
        </FormField>
    </div>
</template>

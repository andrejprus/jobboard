<script setup>
import { computed, ref, watch } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import FormFileUpload from '@/components/forms/FormFileUpload.vue';
import FormImageUpload from '@/components/forms/FormImageUpload.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLanguageSelect from '@/components/forms/FormLanguageSelect.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import FormPhoneInput from '@/components/forms/FormPhoneInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import FormTagInput from '@/components/forms/FormTagInput.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { fetchReferenceOptions } from '@/components/forms/formCatalog';
import { useLanguageStore } from '@/stores/language';
import candidateApi from '../../api';

const props = defineProps({
    fields: { type: Array, required: true },
    errors: { type: Object, default: () => ({}) },
    skills: { type: Array, default: () => [] },
    busy: Boolean,
    identity: Boolean,
});
const model = defineModel({ type: Object, default: () => ({}) });
const languageStore = useLanguageStore();
const lookups = ref({});
const fetching = ref(new Set());
const lookupErrors = ref({});
const skillCache = ref({});
const timezones = Intl.supportedValuesOf('timeZone').map((zone) => ({ value: zone, label: zone.replaceAll('_', ' ') }));
timezones.unshift({ value: 'UTC', label: 'UTC' });

const shown = computed(() => props.fields.filter((field) => !field.hiddenWhen || !model.value[field.hiddenWhen]));
const countries = computed(() => lookups.value.countries);
const interfaceLanguages = computed(() => (languageStore.languages ?? []).map(({ code, name }) => ({ value: code, label: name })));
const location = computed(() => ({ country: model.value.country_code ?? null, region: model.value.region_id ?? null, city: model.value.city_id ?? null }));
const entryKinds = computed(() => props.fields.map(({ entryType }) => entryType).filter(Boolean).join(','));

function set(key, value) {
    const field = props.fields.find((item) => item.key === key);
    const next = { ...model.value, [key]: value };
    if (field?.type === 'checkbox' && value) {
        const dependent = props.fields.find((item) => item.hiddenWhen === key);
        if (dependent) next[dependent.key] = null;
    }
    model.value = next;
}

function setLocation(value) {
    model.value = { ...model.value, country_code: value.country, region_id: value.region, city_id: value.city };
}

function referenced(field) {
    if (field.type === 'timezone') return timezones;
    if (field.type === 'managed-language') return interfaceLanguages.value;
    if (field.type === 'reference') return lookups.value[field.catalog];
    return lookups.value[field.entryType] ?? field.options;
}

function choices(field) {
    const options = referenced(field) ?? [];
    const current = model.value[field.key];
    if ((field.allowLegacy || field.type === 'timezone' || field.type === 'managed-language') && current && !options.some((item) => item.value === current)) {
        return [...options, { value: current, label: current }];
    }

    return options;
}

function selectedSkills(field) {
    const ids = field.type === 'skill' ? [model.value[field.key]].filter(Boolean) : model.value[field.key] ?? [];
    return ids.map((id) => skillCache.value[id] ?? props.skills.find((skill) => skill.id === id) ?? { id, name: String(id) });
}

function setSkills(field, value) {
    for (const skill of value) skillCache.value[skill.id] = skill;
    set(field.key, field.type === 'skill' ? (value[0]?.id ?? null) : value.map((skill) => skill.id));
}

async function getOptions(key, load) {
    if (lookups.value[key] || fetching.value.has(key)) return;
    fetching.value.add(key);
    delete lookupErrors.value[key];
    try {
        lookups.value[key] = await load();
    } catch {
        lookupErrors.value[key] = 'Options could not be loaded.';
    } finally {
        fetching.value.delete(key);
    }
}

async function entries(type) {
    const choices = [];
    let page = 1;
    let lastPage;
    do {
        const response = await candidateApi.get('/profile/entries', { params: { type, page } });
        choices.push(...response.data.map((entry) => ({ value: entry.id, label: entry.details.name || entry.details.title })));
        lastPage = response.meta?.last_page ?? 1;
        page += 1;
    } while (page <= lastPage);
    return choices;
}

function load() {
    const sources = props.fields.filter((field) => field.catalog || field.entryType || field.type === 'location');
    return Promise.all(sources.map((field) => {
        if (field.entryType) return getOptions(field.entryType, () => entries(field.entryType));
        const key = field.type === 'location' ? 'countries' : field.catalog;
        return getOptions(key, () => fetchReferenceOptions(key, { valueKey: field.valueKey ?? (key === 'countries' ? 'code' : 'id') }));
    }));
}
watch(() => [props.fields, entryKinds.value], load, { immediate: true });

function issue(field) {
    if (field.type === 'location') return ['country_code', 'region_id', 'city_id'].flatMap((key) => props.errors[key] ?? []);
    return props.errors[field.key] ?? lookupErrors.value[field.catalog ?? field.entryType];
}
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <FormField v-for="field in shown" :key="field.key" :id="`candidate-${identity ? 'profile' : 'entry'}-${field.key}`"
            :label="field.type === 'checkbox' ? undefined : field.label" :name="field.key" :description="field.description"
            :error="issue(field)" :required="field.required && !(field.type === 'language' && model.language && !model.language_code)" :disabled="busy"
            :class="{ 'md:col-span-2': ['textarea', 'skills', 'location', 'image', 'file', 'tags'].includes(field.type) }">
            <FormInput v-if="['text', 'url'].includes(field.type)" :model-value="model[field.key]"
                :type="field.type" :maxlength="field.maxlength" @update:model-value="set(field.key, $event)" />
            <FormTextarea v-else-if="field.type === 'textarea'" :model-value="model[field.key]" :maxlength="field.maxlength"
                @update:model-value="set(field.key, $event)" />
            <FormEmailInput v-else-if="field.type === 'email'" :model-value="model[field.key]" :maxlength="field.maxlength"
                @update:model-value="set(field.key, $event)" />
            <FormPhoneInput v-else-if="field.type === 'phone'" :model-value="model[field.key]"
                maxlength="30" @update:model-value="set(field.key, $event)" />
            <FormNumberInput v-else-if="field.type === 'number'" :model-value="model[field.key]" :min="field.min" :max="field.max"
                @update:model-value="set(field.key, $event)" />
            <FormDatePicker v-else-if="field.type === 'date'" :model-value="model[field.key]" :min="field.minFrom ? model[field.minFrom] : undefined"
                @update:model-value="set(field.key, $event)" />
            <FormCheckbox v-else-if="field.type === 'checkbox'" :model-value="Boolean(model[field.key])" :label="field.label"
                @update:model-value="set(field.key, $event)" />
            <FormSelect v-else-if="['choices', 'reference', 'entry', 'timezone', 'managed-language'].includes(field.type)"
                :model-value="model[field.key] ?? ''" :options="choices(field)" :loading="fetching.has(field.catalog ?? field.entryType)"
                :placeholder="`Select ${field.label.toLocaleLowerCase()}`" @update:model-value="set(field.key, $event)" />
            <FormLanguageSelect v-else-if="field.type === 'language'" :model-value="model[field.key] ?? ''"
                @update:model-value="set(field.key, $event)" />
            <FormLocationSelect v-else-if="field.type === 'location'" :model-value="location" :countries="countries ?? []"
                :loading="fetching.has('countries')" @update:model-value="setLocation" />
            <FormSkillsSelect v-else-if="['skill', 'skills'].includes(field.type)" :model-value="selectedSkills(field)"
                :max-skills="field.type === 'skill' ? 1 : 50" @update:model-value="setSkills(field, $event)" />
            <FormTagInput v-else-if="field.type === 'tags'" :model-value="model[field.key] ?? []"
                :max-tags="field.maxTags ?? 30" :max-length="field.maxlength ?? 150" @update:model-value="set(field.key, $event)" />
            <FormImageUpload v-else-if="field.type === 'image'" :model-value="model[field.key] ?? null" accept=".jpg,.jpeg,.png,.webp"
                :max-size="5242880" @update:model-value="set(field.key, $event)" />
            <FormFileUpload v-else-if="field.type === 'file'" :model-value="model[field.key] ?? null" :accept="field.accept"
                :multiple="field.multiple" :max-size="5242880" :max-files="field.multiple ? 8 : undefined" @update:model-value="set(field.key, $event)" />
        </FormField>
    </div>
</template>
